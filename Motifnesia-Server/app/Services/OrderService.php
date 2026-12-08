<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\ShoppingCard;
use App\Models\UserRewardRedemption;
use App\Support\WebApi\FrontendUrl;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OrderService
{
    public function __construct(private OrderStockService $stock) {}

    public function createOrder(array $checkoutData): Order
    {
        return DB::transaction(function () use ($checkoutData) {
            $checkoutData['products'] = $this->lockCheckoutItems($checkoutData['products']);
            $deadline = now()->addMinutes(Order::PAYMENT_WINDOW_MINUTES);

            // Generate order number (unique untuk grouping items)
            $orderNumber = $this->generateOrderNumber();
            
            Log::info('Creating order:', ['order_number' => $orderNumber]);
            
            // 1. Create order (header)
            $order = Order::create([
                'user_id' => Auth::id(),
                'order_number' => $orderNumber,
                'alamat' => $checkoutData['alamat'],
                'delivery_recipient' => $checkoutData['delivery_recipient'] ?? null,
                'metode_pengiriman_id' => $checkoutData['metode_pengiriman']['id'],
                'metode_pembayaran_id' => $checkoutData['metode_pembayaran']['id'],
                'midtrans_channel' => $checkoutData['metode_pembayaran']['midtrans_channel'] ?? null,
                'delivery_status_id' => config('order.delivery_status.pending', 1),
                'total_ongkir' => $checkoutData['total_ongkir'],
                'total_bayar' => $checkoutData['total_bayar'],
                'payment_status' => Order::PAYMENT_PENDING,
                'payment_deadline_at' => $deadline,
                'membership_redemption_id' => $checkoutData['voucher']['redemption_id'] ?? null,
                'voucher_code' => $checkoutData['voucher']['code'] ?? null,
                'voucher_discount' => $checkoutData['voucher_discount'] ?? 0,
                'membership_tier' => $checkoutData['membership_tier'] ?? null,
                'membership_tier_discount' => $checkoutData['membership_tier_discount'] ?? 0,
                'membership_points_award' => $checkoutData['membership_points_award'] ?? null,
            ]);
            
            Log::info('Order created:', ['order_id' => $order->id]);
            
            // 2. Create order items (detail)
            $this->createOrderItems($order, $checkoutData['products']);
            
            // 3. Reserve the sellable stock until this order is dispatched or expires.
            $this->stock->reserve($order);

            // 4. Track status history
            $this->createStatusHistory($order->id, config('order.delivery_status.pending', 1));
            
            // 5. Mark membership voucher as used after order header is persisted
            $this->markMembershipVoucherUsed($order, $checkoutData['voucher'] ?? null);

            // 6. Clear shopping cart
            $this->clearCart($checkoutData['products']);
            
            return $order;
        }, 3);
    }

    public function expirePayment(int $orderId, bool $midtransClosed = false): bool
    {
        return DB::transaction(function () use ($orderId, $midtransClosed) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if (! $order || $order->paid_at
                || ! in_array($order->payment_status, [Order::PAYMENT_PENDING, 'waiting_verification', 'rejected'], true)
                || (! $midtransClosed && ! $order->payment_deadline_at?->lessThanOrEqualTo(now()))
                || ($order->hasMidtransSession() && ! $midtransClosed)
                || $order->inventory_status === Order::INVENTORY_DISPATCHED) {
                return false;
            }

            $order->update(['payment_status' => 'expired']);
            $this->stock->release($order);

            UserRewardRedemption::restoreForOrder($order);
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'delivery_status_id' => $order->delivery_status_id,
                'changed_at' => now(),
                'notes' => 'Pembayaran kedaluwarsa (otomatis dibatalkan oleh sistem)',
            ]);
            Notification::create([
                'user_id' => $order->user_id,
                'type' => 'order',
                'title' => 'Pesanan Kedaluwarsa #'.$order->id,
                'message' => 'Pesanan Anda #'.$order->id.' otomatis dibatalkan karena pembayaran melewati batas waktu.',
                'link' => FrontendUrl::to('customer.profile.index'),
                'priority' => 'important',
                'is_read' => false,
            ]);

            return true;
        }, 3);
    }
    
    private function lockCheckoutItems(array $products): array
    {
        $items = ShoppingCard::where('user_id', Auth::id())
            ->whereIn('id', array_column($products, 'cart_id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($products as $index => $product) {
            $item = $items->get($product['cart_id']);
            if (! $item || (int) $item->product_id !== (int) $product['produk_id']
                || (int) $item->qty !== (int) $product['qty'] || $item->ukuran !== $product['ukuran']
                || (isset($product['jenis_lengan']) && $item->jenis_lengan !== $product['jenis_lengan'])) {
                throw new \DomainException('Keranjang sudah berubah. Silakan checkout ulang.');
            }
            $products[$index]['jenis_lengan'] = $item->jenis_lengan;
        }

        return $products;
    }

    private function createOrderItems(Order $order, array $products): void
    {
        foreach ($products as $product) {
            OrderItem::create([
                'order_id' => $order->id,
                'produk_id' => $product['produk_id'],
                'nama_produk' => $product['nama'],
                'ukuran' => $product['ukuran'] ?? null,
                'jenis_lengan' => $product['jenis_lengan'],
                'qty' => $product['qty'],
                'harga' => $product['harga'],
                'subtotal' => $product['subtotal'],
            ]);
            
            Log::info('Order item created:', [
                'order_id' => $order->id, 
                'product' => $product['nama']
            ]);
        }
    }
    
    /**
     * Create status history
     */
    private function createStatusHistory(int $orderId, int $statusId): void
    {
        OrderStatusHistory::create([
            'order_id' => $orderId,
            'delivery_status_id' => $statusId,
            'changed_at' => now(),
        ]);
        
        Log::info('Order status history created:', [
            'order_id' => $orderId, 
            'status_id' => $statusId
        ]);
    }

    public function grantMembershipRewardPoints(Order $order): void
    {
        $order->loadMissing('user');

        if (! $order->user || ! $order->user->isMemberActive()) {
            return;
        }

        $multiplier = $order->user->getTierPointsMultiplier();
        $points = $order->membership_points_award ?? (int) floor(((float) $order->total_bayar) / 10000 * $multiplier);

        if ($points <= 0) {
            return;
        }

        $order->user->addRewardPoints(
            $points,
            'Poin dari pesanan '.$order->order_number,
            $order->id
        );
    }

    private function markMembershipVoucherUsed(Order $order, ?array $voucher): void
    {
        if (! $voucher || empty($voucher['redemption_id'])) {
            return;
        }

        $redemption = UserRewardRedemption::whereKey($voucher['redemption_id'])
            ->where('user_id', $order->user_id)
            ->lockForUpdate()
            ->first();

        if (! $redemption || $redemption->status !== 'active' || $redemption->used_at || $redemption->hasExpired()) {
            throw new \DomainException('Voucher membership sudah digunakan atau tidak valid.');
        }

        $redemption->update([
            'status' => 'used',
            'used_at' => now(),
        ]);
    }
    
    /**
     * Clear shopping cart items
     */
    private function clearCart(array $products): void
    {
        $cartIds = array_column($products, 'cart_id');
        ShoppingCard::where('user_id', Auth::id())
            ->whereIn('id', $cartIds)
            ->delete();
    }
    
    /**
     * Generate unique order number
     */
    private function generateOrderNumber(): string
    {
        $prefix = config('order.order_number_prefix', 'ORD');
        return $prefix.'-'.Str::ulid();
    }
    
    /**
     * Calculate order totals
     * 
     * @param array $products
     * @param float $shippingCost
     * @return array
     */
    public function calculateTotals(array $products, float $shippingCost): array
    {
        $subtotal = 0;
        
        foreach ($products as $product) {
            $subtotal += $product['subtotal'];
        }
        
        return [
            'subtotal' => $subtotal,
            'shipping_cost' => $shippingCost,
            'total' => $subtotal + $shippingCost,
        ];
    }
}
