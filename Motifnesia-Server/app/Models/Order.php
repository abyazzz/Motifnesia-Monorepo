<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    public const INVENTORY_RESERVED = 'reserved';
    public const INVENTORY_DISPATCHED = 'dispatched';
    public const INVENTORY_RELEASED = 'released';
    public const PAYMENT_PENDING = 'pending';
    public const PAYMENT_REVIEW = 'payment_review';
    public const PAYMENT_WINDOW_MINUTES = 23 * 60 + 59;

    protected $fillable = [
        'user_id',
        'order_number',
        'alamat',
        'delivery_recipient',
        'metode_pengiriman_id',
        'metode_pembayaran_id',
        'delivery_status_id',
        'total_ongkir',
        'total_bayar',
        'payment_number',
        'payment_status',
        'payment_proof',
        'payment_deadline_at',
        'midtrans_channel',
        'midtrans_snap_token', 'midtrans_snap_url',
        'midtrans_page_expires_at',
        'paid_at',
        'payment_verified_at',
        'payment_rejected_at',
        'payment_note',
        'customer_confirmed_at',
        'sold_counted_at',
        'membership_redemption_id',
        'voucher_code',
        'voucher_discount',
        'membership_tier',
        'membership_tier_discount',
        'membership_points_award',
    ];

    protected $hidden = ['midtrans_snap_token', 'midtrans_snap_url'];

    protected $casts = [
        'total_ongkir' => 'decimal:2',
        'total_bayar' => 'decimal:2',
        'voucher_discount' => 'decimal:2',
        'membership_tier_discount' => 'decimal:2',
        'payment_deadline_at' => 'datetime',
        'midtrans_snap_token' => 'encrypted',
        'midtrans_snap_url' => 'encrypted',
        'midtrans_page_expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'payment_verified_at' => 'datetime',
        'payment_rejected_at' => 'datetime',
        'customer_confirmed_at' => 'datetime',
        'delivery_recipient' => 'array',
        'sold_counted_at' => 'datetime',
    ];

    public function hasMidtransSession(): bool
    {
        return $this->midtrans_channel !== null && ($this->attributes['midtrans_snap_token'] ?? null) !== null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function metodePengiriman()
    {
        return $this->belongsTo(MetodePengiriman::class);
    }

    public function metodePembayaran()
    {
        return $this->belongsTo(MetodePembayaran::class);
    }

    public function deliveryStatus()
    {
        return $this->belongsTo(DeliveryStatus::class);
    }

    public function statusHistory()
    {
        return $this->hasMany(OrderStatusHistory::class);
    }

    public function shipment()
    {
        return $this->hasOne(OrderShipment::class);
    }

    public function shipmentRecipient(): array
    {
        if ($this->delivery_recipient !== null) {
            return $this->delivery_recipient;
        }

        $parts = explode(', ', $this->alamat, 3);
        if (count($parts) === 3 && preg_match(OrderShipment::PHONE_PATTERN, $parts[1])) {
            return array_combine(['recipient_name', 'recipient_phone', 'address'], $parts);
        }

        return [
            'recipient_name' => $this->user?->full_name ?? $this->user?->name,
            'recipient_phone' => $this->user?->phone_number,
            'address' => $this->alamat,
        ];
    }

    public function canSaveShipment(): bool
    {
        $status = (int) $this->delivery_status_id;
        $packed = (int) config('order.delivery_status.packed');

        return $this->payment_status === 'verified' && (
            $status === $packed || ($this->shipment !== null && in_array($status, [
                (int) config('order.delivery_status.in_transit'),
                (int) config('order.delivery_status.delivered'),
            ], true))
        );
    }

    public function nextFulfillmentStatus(): ?int
    {
        if ($this->payment_status !== 'verified') {
            return null;
        }

        $status = config('order.delivery_status');

        return match ((int) $this->delivery_status_id) {
            (int) $status['pending'] => $this->midtrans_channel ? null : (int) $status['packed'],
            (int) $status['processing'] => (int) $status['packed'],
            (int) $status['packed'] => $this->shipment ? (int) $status['in_transit'] : null,
            (int) $status['in_transit'] => (int) $status['delivered'],
            default => null,
        };
    }

    public function canConfirmReceipt(): bool
    {
        return $this->payment_status === 'verified' && $this->customer_confirmed_at === null
            && in_array((int) $this->delivery_status_id, [
                (int) config('order.delivery_status.in_transit'),
                (int) config('order.delivery_status.delivered'),
            ], true);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function membershipRedemption()
    {
        return $this->belongsTo(UserRewardRedemption::class, 'membership_redemption_id');
    }
}
