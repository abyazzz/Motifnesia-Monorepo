<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductReturn extends Model
{
    use HasFactory;

    public const SUBMITTED = 'request_submitted';
    public const LEGACY_REVIEW = 'legacy_review';
    public const CHOICE = 'awaiting_resolution_choice';
    public const APPROVED = 'approved_waiting_courier';
    public const INSPECTION = 'courier_proof_submitted';
    public const SHIPPING = 'awaiting_replacement_shipment';
    public const REFUND = 'processing_refund';
    public const EXCHANGED = 'replacement_dispatched';
    public const REFUNDED = 'refund_recorded';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled_by_customer';

    protected $table = 'returns';

    protected $fillable = [
        'user_id',
        'order_id',
        'order_item_id',
        'produk_id',
        'reason',
        'description',
        'photo_proof',
        'status',
        'admin_note',
        'action_type',
        'refund_amount',
        'refund_status',
        'return_stage',
        'courier_photo',
        'courier_note',
        'courier_submitted_at',
        'return_deadline_at',
        'approved_at',
        'rejected_at',
        'completed_at',
        'replacement_product_id',
        'replacement_sleeve',
        'replacement_size',
        'received_at',
        'received_qty',
        'inspected_by',
        'inspection_note',
        'restocked',
        'replacement_carrier',
        'replacement_tracking_number',
        'refund_proof',
        'refund_reference',
        'refunded_at',
        'refunded_by',
    ];

    protected $hidden = ['photo_proof', 'courier_photo', 'refund_proof', 'photos', 'inspected_by', 'refunded_by'];

    protected $casts = [
        'refund_amount' => 'decimal:2',
        'courier_submitted_at' => 'datetime',
        'return_deadline_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'received_at' => 'datetime',
        'restocked' => 'boolean',
        'refunded_at' => 'datetime',
    ];

    /**
     * Relasi ke User
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relasi ke Order
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Relasi ke OrderItem
     */
    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * Relasi ke Produk
     */
    public function produk()
    {
        return $this->belongsTo(Produk::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ReturnPhoto::class, 'return_id')->orderBy('id');
    }

    public function replacementProduct(): BelongsTo
    {
        return $this->belongsTo(Produk::class, 'replacement_product_id');
    }

    public function stageLabel(): string
    {
        return match ($this->return_stage) {
            self::SUBMITTED => 'Menunggu tinjauan Kasir',
            self::LEGACY_REVIEW => 'Menunggu tinjauan ulang Kasir',
            self::CHOICE => 'Menunggu pilihan pelanggan',
            self::APPROVED => 'Disetujui, menunggu bukti pengiriman',
            self::INSPECTION => 'Menunggu pemeriksaan Gudang',
            self::SHIPPING => 'Menunggu pengiriman pengganti',
            self::REFUND => 'Menunggu pengembalian dana',
            self::EXCHANGED => 'Produk pengganti dikirim',
            self::REFUNDED => 'Dana dikembalikan',
            self::CANCELLED => 'Dibatalkan pelanggan',
            self::REJECTED => 'Ditolak',
            default => $this->status,
        };
    }

    /**
     * Get status badge color
     */
    public function getStatusColorAttribute()
    {
        return match($this->status) {
            'Pending' => 'orange',
            'Disetujui' => 'green',
            'Ditolak' => 'red',
            'Diproses' => 'blue',
            'Selesai' => 'green',
            default => 'gray'
        };
    }

    /**
     * Get relative time
     */
    public function getTimeAgoAttribute()
    {
        return $this->created_at->diffForHumans();
    }

    /**
     * Check the return window from confirmed receipt.
     */
    public static function canReturnOrder($orderId)
    {
        $deadline = self::returnDeadlineForOrder($orderId);

        return $deadline !== null && now()->lte($deadline);
    }

    public static function returnDeadlineForOrder($orderId): ?Carbon
    {
        $order = Order::find($orderId);
        $deliveredStatusId = config('order.delivery_status.delivered', 5);

        if (! $order?->customer_confirmed_at || (int) $order->delivery_status_id !== (int) $deliveredStatusId) {
            return null;
        }

        return $order->customer_confirmed_at->addDays(3);
    }

    /**
     * Check if item already has return request
     */
    public static function hasReturnRequest($orderItemId)
    {
        return self::where('order_item_id', $orderItemId)->exists();
    }
}
