<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatBroadcast;
use App\Models\MembershipReward;
use App\Models\Notification;
use App\Models\PointTransaction;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\LiveChat;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

use Illuminate\Support\Facades\Gate;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class MembershipController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:is-kasir'),
        ];
    }

    public function index()
    {
        $members = User::where('is_member', true)
            ->withCount(['pointTransactions', 'rewardRedemptions'])
            ->orderByDesc('membership_joined_at')
            ->paginate(20);

        return $this->page('admin.pages.memberships.index', [
            'members' => $members,
            'activePage' => 'memberships',
        ]);
    }

    public function updateMemberStatus(Request $request, $id)
    {
        $validated = $request->validate([
            'membership_status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $member = User::findOrFail($id);
        Gate::authorize('manage-customer-account', $member);
        $member->update([
            'is_member' => true,
            'membership_status' => $validated['membership_status'],
            'membership_joined_at' => $member->membership_joined_at ?: now(),
        ]);

        Notification::create([
            'user_id' => $member->id,
            'type' => 'membership_status_updated',
            'title' => 'Status Membership Diperbarui',
            'message' => 'Status membership Anda sekarang: ' . ucfirst($validated['membership_status']) . '.',
            'link' => FrontendUrl::to('customer.membership.index'),
            'priority' => 'important',
            'is_read' => false,
            'data' => [
                'membership_status' => $validated['membership_status'],
            ],
        ]);

        AuditLogService::log('update_member_status', $member, null, [
            'new_status' => $validated['membership_status'],
        ]);

        return redirect(FrontendUrl::path('admin.memberships.index'))
            ->with('success', 'Status member berhasil diperbarui.');
    }

    public function pointsHistory(int $id)
    {
        $member = User::where('is_member', true)->findOrFail($id);
        Gate::authorize('manage-customer-account', $member);
        $transactions = $member->pointTransactions()->latest('id')->paginate(25);

        return $this->page('admin.pages.memberships.points', compact('member', 'transactions'));
    }

    public function adjustPoints(Request $request, $id)
    {
        $validated = $request->validate([
            'points' => ['required', 'integer', 'not_in:0'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $member = User::findOrFail($id);
        Gate::authorize('manage-customer-account', $member);
        $delta = (int) $validated['points'];
        $description = $validated['description'] ?? 'Penyesuaian poin oleh admin';

        DB::transaction(function () use ($member, $delta, $description) {
            $lockedMember = User::whereKey($member->id)->lockForUpdate()->firstOrFail();
            $balance = (int) $lockedMember->reward_points + $delta;
            if (! $lockedMember->is_member || $balance < 0 || $balance > 2147483647) {
                throw ValidationException::withMessages(['points' => 'Penyesuaian poin di luar saldo yang dapat disimpan.']);
            }
            $lockedMember->reward_points = $balance;
            $lockedMember->save();

            PointTransaction::create([
                'user_id' => $lockedMember->id,
                'order_id' => null,
                'type' => 'adjust',
                'points' => $delta,
                'description' => $description,
            ]);

            Notification::create([
                'user_id' => $lockedMember->id,
                'type' => 'membership_points_adjusted',
                'title' => 'Poin Membership Disesuaikan',
                'message' => 'Admin menyesuaikan poin Anda sebesar ' . ($delta > 0 ? '+' : '') . $delta . ' poin.',
                'link' => FrontendUrl::to('customer.membership.history'),
                'priority' => 'info',
                'is_read' => false,
                'data' => [
                    'points' => $delta,
                    'description' => $description,
                ],
            ]);
        });

        AuditLogService::log('adjust_member_points', $member, null, [
            'delta' => $delta,
            'description' => $description,
        ]);

        return redirect(FrontendUrl::path('admin.memberships.index'))
            ->with('success', 'Poin member berhasil disesuaikan.');
    }

    public function rewards()
    {
        $rewards = MembershipReward::withCount('redemptions')
            ->orderByDesc('created_at')
            ->paginate(20);

        return $this->page('admin.pages.memberships.rewards', [
            'rewards' => $rewards,
            'activePage' => 'membership-rewards',
        ]);
    }

    public function createReward()
    {
        return $this->page('admin.pages.memberships.rewardForm', [
            'reward' => new MembershipReward(),
            'formTitle' => 'Tambah Reward Membership',
            'activePage' => 'membership-rewards',
        ]);
    }

    public function storeReward(Request $request)
    {
        $data = $this->validatedRewardData($request);

        $reward = MembershipReward::create($data);

        AuditLogService::log('create_reward', $reward);

        return redirect(FrontendUrl::path('admin.membership-rewards.index'))
            ->with('success', 'Reward membership berhasil ditambahkan.');
    }

    public function editReward($id)
    {
        $reward = MembershipReward::findOrFail($id);

        return $this->page('admin.pages.memberships.rewardForm', [
            'reward' => $reward,
            'formTitle' => 'Edit Reward Membership',
            'activePage' => 'membership-rewards',
        ]);
    }

    public function updateReward(Request $request, $id)
    {
        $reward = MembershipReward::findOrFail($id);
        $reward->update($this->validatedRewardData($request));

        AuditLogService::log('update_reward', $reward);

        return redirect(FrontendUrl::path('admin.membership-rewards.index'))
            ->with('success', 'Reward membership berhasil diperbarui.');
    }

    public function destroyReward($id)
    {
        $reward = MembershipReward::findOrFail($id);
        $reward->update(['is_active' => false]);

        AuditLogService::log('deactivate_reward', $reward);

        return redirect(FrontendUrl::path('admin.membership-rewards.index'))
            ->with('success', 'Reward membership berhasil dinonaktifkan.');
    }

    public function broadcastForm()
    {
        return $this->page('admin.pages.memberships.broadcast', [
            'recipientCount' => LiveChat::customers()->count(),
            'requestId' => (string) Str::uuid(),
            'broadcasts' => ChatBroadcast::latest('id')->paginate(15),
            'activePage' => 'membership-broadcast',
        ]);
    }

    public function broadcast(Request $request, LiveChat $chat)
    {
        $validated = $request->validate([
            'request_id' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
            'caption' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['request_id'] ??= (string) Str::uuid();
        $broadcast = $chat->broadcast($request->user()->id, $validated);

        return redirect(FrontendUrl::path('admin.membership-broadcast.index'))
            ->with('success', 'Promo tersimpan di live chat '.$broadcast->recipient_count.' pelanggan.');
    }

    private function validatedRewardData(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'points_required' => ['required', 'integer', 'min:1'],
            'validity_days' => ['sometimes', 'required', 'integer', 'between:1,3650'],
            'discount_type' => ['required', Rule::in(['fixed', 'percent', 'free_shipping'])],
            'discount_value' => ['required', 'integer', 'min:0'],
            'max_discount_value' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        if ($data['discount_type'] === 'free_shipping') {
            $data['discount_value'] = 0;
            $data['max_discount_value'] = null;
        }

        if ($data['discount_type'] === 'fixed') {
            $data['max_discount_value'] = null;
        }

        if ($data['discount_type'] === 'percent') {
            if ($data['discount_value'] > 100) {
                throw ValidationException::withMessages([
                    'discount_value' => 'Nilai diskon persen maksimal 100.',
                ]);
            }
        }

        return $data;
    }

}
