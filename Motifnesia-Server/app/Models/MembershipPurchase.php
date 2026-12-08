<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipPurchase extends Model
{
    protected $fillable = [
        'user_id', 'membership_plan_id', 'order_number', 'plan_name', 'total_bayar', 'duration_days',
        'discount_percent', 'midtrans_channel', 'midtrans_snap_token', 'midtrans_snap_url', 'midtrans_page_expires_at',
        'payment_status', 'payment_deadline_at', 'payment_number', 'paid_at', 'starts_at', 'ends_at',
    ];

    protected $hidden = ['midtrans_snap_token', 'midtrans_snap_url', 'payment_number'];

    protected $casts = [
        'midtrans_snap_token' => 'encrypted',
        'midtrans_snap_url' => 'encrypted',
        'midtrans_page_expires_at' => 'datetime',
        'payment_deadline_at' => 'datetime',
        'paid_at' => 'datetime',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'discount_percent' => 'integer',
        'duration_days' => 'integer',
    ];

    public function hasMidtransSession(): bool
    {
        return $this->midtrans_snap_token !== null;
    }
}
