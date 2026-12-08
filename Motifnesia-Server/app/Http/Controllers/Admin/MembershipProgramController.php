<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MembershipPlan;
use App\Models\MembershipPurchase;
use App\Models\MembershipTier;
use App\Services\AuditLogService;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class MembershipProgramController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:is-kasir')];
    }

    public function index()
    {
        return $this->page('admin.pages.memberships.program', [
            'tiers' => MembershipTier::orderBy('minimum_spending')->get(),
            'plans' => MembershipPlan::orderBy('id')->get(),
            'activePage' => 'memberships',
            'purchases' => MembershipPurchase::latest('id')->limit(15)->get(),
        ]);
    }

    public function updateTiers(Request $request)
    {
        $rules = [];
        foreach (MembershipTier::CODES as $code) {
            $rules["tiers.$code.name"] = 'required|string|max:60';
            $rules["tiers.$code.discount_percent"] = 'required|integer|between:0,95';
            $rules["tiers.$code.rupiah_per_point"] = 'required|integer|between:1,100000000';
            $rules["tiers.$code.points_multiplier"] = 'required|numeric|between:0.01,10|decimal:0,2';
        }
        $rules['tiers.silver.minimum_spending'] = 'required|integer|between:1,1000000000';
        $rules['tiers.gold.minimum_spending'] = 'required|integer|max:1000000000|gt:tiers.silver.minimum_spending';
        $data = $request->validate($rules)['tiers'];

        DB::transaction(function () use ($data) {
            foreach (MembershipTier::CODES as $code) {
                $tier = MembershipTier::lockForUpdate()->findOrFail($code);
                $tier->update($data[$code]);
            }
            AuditLogService::log('update_membership_tiers', MembershipTier::class, null, $data);
        }, 3);

        return $this->backToProgram('Aturan level membership tersimpan.');
    }

    public function storePlan(Request $request)
    {
        $plan = MembershipPlan::create($this->planData($request));
        AuditLogService::log('create_membership_plan', $plan);

        return $this->backToProgram('Paket membership ditambahkan.');
    }

    public function updatePlan(Request $request, MembershipPlan $plan)
    {
        $plan->update($this->planData($request));
        AuditLogService::log('update_membership_plan', $plan);

        return $this->backToProgram('Paket membership diperbarui.');
    }

    private function planData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:80',
            'price' => 'required|integer|between:1,100000000',
            'duration_days' => 'required|integer|between:1,3650',
            'discount_percent' => 'required|integer|between:0,95',
            'is_active' => 'required|boolean',
        ]);
    }

    private function backToProgram(string $message)
    {
        return redirect(FrontendUrl::path('admin.membership-program.index'))->with('success', $message);
    }
}
