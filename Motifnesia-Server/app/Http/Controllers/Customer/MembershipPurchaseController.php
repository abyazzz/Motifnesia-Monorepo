<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\MidtransUnavailable;
use App\Http\Controllers\Controller;
use App\Models\MembershipPlan;
use App\Models\MembershipPurchase;
use App\Models\MetodePembayaran;
use App\Models\Order;
use App\Models\User;
use App\Services\MidtransPaymentService;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MembershipPurchaseController extends Controller
{
    public function store(Request $request, MembershipPlan $plan)
    {
        $data = $request->validate([
            'payment_channel' => ['required', Rule::in([MetodePembayaran::MIDTRANS_MANDIRI, MetodePembayaran::MIDTRANS_QRIS])],
        ]);
        $purchase = DB::transaction(function () use ($request, $plan, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->isMemberActive(), 403);
            $pending = $user->membershipPurchases()->where('payment_status', 'pending')->lockForUpdate()->first();
            if ($pending) {
                return $pending;
            }

            $plan = MembershipPlan::lockForUpdate()->findOrFail($plan->id);
            $current = $user->activeMembershipPurchase();
            if (! $plan->is_active || ($current && $current->membership_plan_id !== $plan->id)) {
                throw ValidationException::withMessages(['plan' => 'Paket ini tidak tersedia untuk keanggotaan Anda saat ini.']);
            }

            return $user->membershipPurchases()->create([
                'membership_plan_id' => $plan->id, 'order_number' => 'MEM-'.Str::ulid(),
                'plan_name' => $plan->name, 'total_bayar' => $plan->price, 'duration_days' => $plan->duration_days,
                'discount_percent' => $plan->discount_percent, 'midtrans_channel' => $data['payment_channel'],
                'payment_status' => 'pending', 'payment_deadline_at' => now()->addMinutes(Order::PAYMENT_WINDOW_MINUTES),
            ]);
        }, 3);

        return redirect(FrontendUrl::path('customer.membership.payment', ['purchase' => $purchase->id]));
    }

    public function show(Request $request, MembershipPurchase $purchase, MidtransPaymentService $midtrans)
    {
        abort_unless((int) $purchase->user_id === (int) $request->user()->id, 403);
        $gatewayReady = $midtrans->configured();
        $clientKey = $gatewayReady ? config('services.midtrans.client_key') : null;

        return $this->page('customer.pages.membership-payment', compact('purchase', 'gatewayReady', 'clientKey'));
    }

    public function start(Request $request, MembershipPurchase $purchase, MidtransPaymentService $midtrans)
    {
        abort_unless((int) $purchase->user_id === (int) $request->user()->id && $request->user()->isMemberActive(), 403);
        try {
            return response()->json($midtrans->start($purchase));
        } catch (MidtransUnavailable $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function refresh(Request $request, MembershipPurchase $purchase, MidtransPaymentService $midtrans)
    {
        abort_unless((int) $purchase->user_id === (int) $request->user()->id, 403);
        $back = redirect(FrontendUrl::path('customer.membership.payment', ['purchase' => $purchase->id]));
        try {
            if ($purchase->payment_status === 'pending') {
                if ($purchase->hasMidtransSession()) {
                    $midtrans->reconcile($purchase);
                } elseif ($purchase->payment_deadline_at->isPast()) {
                    MembershipPurchase::whereKey($purchase->id)->whereNull('midtrans_snap_token')
                        ->where('payment_status', 'pending')->update(['payment_status' => 'expired']);
                }
            }
        } catch (MidtransUnavailable $exception) {
            return $back->with('error', $exception->getMessage());
        }

        return $back;
    }
}
