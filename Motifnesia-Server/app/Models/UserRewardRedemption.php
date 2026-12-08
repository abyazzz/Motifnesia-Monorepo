<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserRewardRedemption extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'reward_id',
        'voucher_code',
        'points_used',
        'status',
        'redeemed_at',
        'used_at',
        'expires_at',
        'reward_terms',
        'request_key',
    ];

    protected $hidden = ['request_key'];

    protected $casts = [
        'points_used' => 'integer',
        'redeemed_at' => 'datetime',
        'used_at' => 'datetime',
        'expires_at' => 'datetime',
        'reward_terms' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reward()
    {
        return $this->belongsTo(MembershipReward::class, 'reward_id');
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'active')->whereNull('used_at')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function hasExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->lessThanOrEqualTo(now());
    }

    public function terms(): MembershipReward
    {
        return $this->reward_terms ? new MembershipReward($this->reward_terms) : $this->reward;
    }

    public static function restoreForOrder(Order $order): void
    {
        if (! $order->membership_redemption_id) {
            return;
        }

        $voucher = $order->membershipRedemption()->lockForUpdate()->first();
        if (! $voucher || $voucher->status !== 'used' || (int) $voucher->user_id !== (int) $order->user_id) {
            return;
        }
        $lastUse = Order::where('membership_redemption_id', $voucher->id)->latest('id')->value('id');
        if ((int) $lastUse !== (int) $order->id) {
            return;
        }

        $voucher->update([
            'status' => 'active', 'used_at' => null,
            'expires_at' => $voucher->hasExpired() ? now()->addDays(7) : $voucher->expires_at,
        ]);
    }
}
