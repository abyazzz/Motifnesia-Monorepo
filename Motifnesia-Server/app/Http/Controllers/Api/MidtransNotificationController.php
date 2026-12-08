<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\MidtransUnavailable;
use App\Models\MembershipPurchase;
use App\Models\Order;
use App\Services\MidtransPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MidtransNotificationController
{
    public function __invoke(Request $request, MidtransPaymentService $midtrans): JsonResponse
    {
        $notification = $request->validate([
            'order_id' => ['required', 'string', 'regex:/\A[A-Za-z0-9_.~-]{1,50}\z/'],
            'status_code' => ['required', 'digits:3'],
            'gross_amount' => ['required', 'regex:/\A[0-9]{1,13}(?:\.[0-9]{1,2})?\z/'],
            'signature_key' => ['required', 'string', 'regex:/\A[0-9a-f]{128}\z/'],
        ]);

        try {
            abort_unless($midtrans->hasValidSignature($notification), 403, 'Tanda tangan Midtrans tidak valid.');

            $type = str_starts_with($notification['order_id'], 'MEM-') ? MembershipPurchase::class : Order::class;
            $order = $type::where('order_number', $notification['order_id'])
                ->whereNotNull('midtrans_channel')->whereNotNull('midtrans_snap_token')->first();
            if ($order) {
                if (MidtransPaymentService::amountInRupiah($notification['gross_amount']) !== MidtransPaymentService::amountInRupiah($order->total_bayar)) {
                    throw ValidationException::withMessages(['gross_amount' => 'Nominal notifikasi tidak sesuai dengan pesanan.']);
                }

                $midtrans->reconcile($order, fromNotification: true);
            }
        } catch (MidtransUnavailable $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json(['received' => true]);
    }
}
