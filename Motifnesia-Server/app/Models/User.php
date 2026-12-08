<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\AssetUrl;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'full_name',
        'email',
        'password',
        'role',
        'admin_role',
        'account_status',
        'account_status_reason',
        'account_status_changed_at',
        'account_status_changed_by',
        'profile_pic',
        'phone_number',
        'birth_date',
        'gender',
        'address_line',
        'city',
        'province',
        'postal_code',
        'secret_question',
        'secret_answer',
        'is_member',
        'membership_status',
        'membership_joined_at',
        'reward_points',
        'membership_tier',
        'total_spending',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'secret_question',
        'secret_answer',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'account_status_changed_at' => 'datetime',
            'is_member' => 'boolean',
            'membership_joined_at' => 'datetime',
            'reward_points' => 'integer',
            'total_spending' => 'decimal:2',
        ];
    }

    // Relationship dengan orders
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    // Relationship dengan addresses
    public function addresses()
    {
        return $this->hasMany(UserAddress::class);
    }

    // Get primary address
    public function primaryAddress()
    {
        return $this->hasOne(UserAddress::class)->where('is_primary', true);
    }

    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function rewardRedemptions()
    {
        return $this->hasMany(UserRewardRedemption::class);
    }

    public function supplierProfile()
    {
        return $this->hasOne(Supplier::class);
    }

    public function isMemberActive(): bool
    {
        return (bool) $this->is_member && $this->membership_status === 'active';
    }

    public function addRewardPoints(int $points, string $description, ?int $orderId = null): ?PointTransaction
    {
        if ($points <= 0) {
            return null;
        }

        return DB::transaction(function () use ($points, $description, $orderId) {
            $user = self::whereKey($this->id)->lockForUpdate()->first();

            if (! $user || ! $user->isMemberActive()) {
                return null;
            }

            if ($orderId && PointTransaction::where('user_id', $user->id)
                ->where('order_id', $orderId)
                ->where('type', 'earn')
                ->exists()) {
                return null;
            }

            $user->reward_points = max(0, (int) $user->reward_points) + $points;
            $user->save();

            $transaction = PointTransaction::create([
                'user_id' => $user->id,
                'order_id' => $orderId,
                'type' => 'earn',
                'points' => $points,
                'description' => $description,
            ]);

            Notification::create([
                'user_id' => $user->id,
                'type' => 'membership_point_earned',
                'title' => 'Poin Member Bertambah',
                'message' => 'Anda mendapatkan ' . $points . ' poin dari transaksi ini.',
                'link' => FrontendUrl::to('customer.membership.index'),
                'priority' => 'info',
                'is_read' => false,
                'data' => [
                    'order_id' => $orderId,
                    'points' => $points,
                ],
            ]);

            $this->forceFill([
                'reward_points' => $user->reward_points,
                'is_member' => $user->is_member,
                'membership_status' => $user->membership_status,
                'membership_joined_at' => $user->membership_joined_at,
            ]);

            return $transaction;
        });
    }

    public function redeemReward(MembershipReward $reward, ?string $requestKey = null): UserRewardRedemption
    {
        return DB::transaction(function () use ($reward, $requestKey) {
            $user = self::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($requestKey && ($previous = $user->rewardRedemptions()->where('request_key', $requestKey)->first())) {
                if ((int) $previous->reward_id !== (int) $reward->id) {
                    throw new \DomainException('Muat ulang daftar reward dan pilih kembali.');
                }

                return $previous;
            }
            $reward = MembershipReward::lockForUpdate()->findOrFail($reward->id);

            if (! $user->isMemberActive()) {
                throw new \DomainException('Membership belum aktif.');
            }

            if (! $reward->is_active) {
                throw new \DomainException('Reward ini sedang tidak aktif.');
            }

            if ((int) $user->reward_points < (int) $reward->points_required) {
                throw new \DomainException('Poin tidak cukup untuk menukar voucher ini.');
            }

            $user->reward_points = max(0, (int) $user->reward_points - (int) $reward->points_required);
            $user->save();

            PointTransaction::create([
                'user_id' => $user->id,
                'order_id' => null,
                'type' => 'redeem',
                'points' => $reward->points_required,
                'description' => 'Penukaran poin untuk ' . $reward->title,
            ]);

            $redemption = UserRewardRedemption::create([
                'user_id' => $user->id,
                'reward_id' => $reward->id,
                'voucher_code' => $this->generateMembershipVoucherCode($user->id),
                'points_used' => $reward->points_required,
                'status' => 'active',
                'redeemed_at' => now(),
                'expires_at' => now()->addDays($reward->validity_days),
                'request_key' => $requestKey,
                'reward_terms' => $reward->only(['title', 'discount_type', 'discount_value', 'max_discount_value']),
            ]);

            Notification::create([
                'user_id' => $user->id,
                'type' => 'membership_reward_redeemed',
                'title' => 'Voucher Member Berhasil Ditukar',
                'message' => 'Voucher ' . $reward->title . ' berhasil dibuat dengan kode ' . $redemption->voucher_code . '.',
                'link' => FrontendUrl::to('customer.membership.vouchers'),
                'priority' => 'important',
                'is_read' => false,
                'data' => [
                    'reward_id' => $reward->id,
                    'voucher_code' => $redemption->voucher_code,
                    'points_used' => $reward->points_required,
                ],
            ]);

            $this->forceFill(['reward_points' => $user->reward_points]);

            return $redemption;
        });
    }

    private function generateMembershipVoucherCode(int $userId): string
    {
        do {
            $code = 'MEMBER-' . $userId . '-' . Str::upper(Str::random(8));
        } while (UserRewardRedemption::where('voucher_code', $code)->exists());

        return $code;
    }

    public function membershipPurchases()
    {
        return $this->hasMany(MembershipPurchase::class);
    }

    public function activeMembershipPurchase(): ?MembershipPurchase
    {
        if (! $this->isMemberActive()) {
            return null;
        }

        return $this->membershipPurchases()->where('payment_status', 'verified')
            ->where('starts_at', '<=', now())->where('ends_at', '>', now())->latest('ends_at')->first();
    }

    public function updateSpendingAndTier(): void
    {
        if (! $this->isMemberActive()) {
            return;
        }

        DB::transaction(function () {
            self::whereKey($this->id)->lockForUpdate()->firstOrFail();
            $refunds = ProductReturn::where('user_id', $this->id)->where('return_stage', ProductReturn::REFUNDED)
                ->sum('refund_amount');
            $this->total_spending = max(0, (float) $this->orders()->where('payment_status', 'verified')->sum('total_bayar') - (float) $refunds);
            $this->calculateMembershipTier();
            $this->save();
        }, 3);
    }

    public function calculateMembershipTier(): void
    {
        $this->membership_tier = $this->membership_tier_info['code'];
    }

    public function getTierDiscount(): float
    {
        if (! $this->isMemberActive()) {
            return 0.0;
        }

        return min(0.95, $this->membership_tier_info['discount'] + ($this->activeMembershipPurchase()?->discount_percent ?? 0) / 100);
    }

    public function getTierPointsMultiplier(): float
    {
        return $this->isMemberActive() ? $this->membership_tier_info['multiplier'] : 1.0;
    }

    public function getMembershipTierInfoAttribute(): array
    {
        $spending = $this->isMemberActive() ? (float) $this->total_spending : 0.0;
        $tiers = MembershipTier::orderBy('minimum_spending')->get();
        $tier = $tiers->last(fn (MembershipTier $level) => $spending >= $level->minimum_spending);
        $next = $tiers->first(fn (MembershipTier $level) => $spending < $level->minimum_spending);
        $progress = $next ? ($spending - $tier->minimum_spending) / ($next->minimum_spending - $tier->minimum_spending) * 100 : 100;
        $colors = ['bronze' => '#CD7F32', 'silver' => '#C0C0C0', 'gold' => '#FFD700'];

        return [
            'code' => $tier->code,
            'name' => $tier->name,
            'badge' => $tier->name,
            'color' => $colors[$tier->code],
            'discount' => $tier->discount_percent / 100,
            'multiplier' => $tier->points_multiplier,
            'rupiah_per_point' => $tier->rupiah_per_point,
            'min_spend' => $tier->minimum_spending,
            'next_tier' => $next?->name,
            'next_spend_required' => $next?->minimum_spending,
            'current_spending' => $spending,
            'needed_spending' => $next ? $next->minimum_spending - $spending : 0,
            'progress_percentage' => $progress,
        ];
    }

    public function getProfilePicUrlAttribute(): string
    {
        return AssetUrl::profile($this->profile_pic, $this->full_name ?: $this->name);
    }
}
