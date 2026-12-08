<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Support\Facades\Auth;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductReturn;
use App\Services\OrderFulfillmentService;

class PurchaseHistoryController extends Controller
{
    /**
     * Get purchase history data for authenticated user
     * Returns all checkout items for the authenticated user.
     */
    public static function getHistoryData(?int $orderId = null)
    {
        $userId = Auth::id();

        if (!$userId) {
            return [];
        }

        // Get all order items from orders that belong to this user
        // Include all orders regardless of status for history, but only enable review button if status = Sampai.
        $orderItems = OrderItem::with(['produk', 'order.deliveryStatus', 'review', 'productReturns'])
            ->whereHas('order', function ($query) use ($userId) {
                $query->where('user_id', $userId);
            })
            ->when($orderId, fn ($query) => $query->where('order_id', $orderId))
            ->orderBy('id', 'desc')
            ->get();

        $historyData = [];

        foreach ($orderItems as $item) {
            $order = $item->order;
            $produk = $item->produk;
            $status = $order->deliveryStatus;
            $review = $item->review;

            $deliveredStatusId = (int) config('order.delivery_status.delivered', 5);
            $isDelivered = (int) $order->delivery_status_id === $deliveredStatusId;
            $hasCustomerConfirmed = (bool) $order->customer_confirmed_at;

            // Customer confirm is the trigger for review/return windows on the customer side.
            $canReview = $isDelivered && $hasCustomerConfirmed && !$review;
            $hasReviewed = $review !== null;

            // Check if this item has a return request
            $returnRequest = $item->productReturns->sortByDesc('created_at')->first();
            $hasReturn = $returnRequest !== null;

            $historyData[] = [
                'order_item_id' => $item->id,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'midtrans_channel' => $order->midtrans_channel,
                'produk_id' => $item->produk_id,
                'nama' => $produk->nama_produk ?? 'Produk',
                'gambar' => $produk->gambar ?? 'placeholder.jpg',
                'gambar_url' => $produk ? $produk->image_url : \App\Support\AssetUrl::product(null),
                'ukuran' => $item->ukuran,
                'jenis_lengan' => $item->jenis_lengan,
                'qty' => $item->qty,
                'harga' => $item->harga,
                'subtotal' => $item->subtotal,
                'status_nama' => match ($order->payment_status) {
                    Order::PAYMENT_PENDING => 'Menunggu Pembayaran',
                    Order::PAYMENT_REVIEW => 'Pembayaran Sedang Ditinjau',
                    'expired' => 'Pembayaran Kedaluwarsa',
                    'rejected' => 'Pembayaran Ditolak',
                    default => $status->nama_status ?? 'Menunggu Konfirmasi',
                },
                'status_id' => $order->delivery_status_id,
                'payment_status' => $order->payment_status,
                'customer_confirmed_at' => $order->customer_confirmed_at,
                'can_confirm_arrival' => $order->canConfirmReceipt(),
                'can_review' => $canReview,
                'has_reviewed' => $hasReviewed,
                'status_ulasan' => $hasReviewed ? 'lihat' : ($canReview ? 'beri' : 'disabled'),
                'has_return' => $hasReturn,
                'can_return' => $isDelivered && $hasCustomerConfirmed && ! $hasReturn && ProductReturn::canReturnOrder($order->id),
                'return_id' => $returnRequest?->id,
                'return_status' => $returnRequest?->status,
                'return_stage' => $returnRequest?->return_stage,
                'return_deadline_at' => ProductReturn::returnDeadlineForOrder($order->id),
            ];
        }

        return $historyData;
    }

    public function confirmArrived(Order $order, OrderFulfillmentService $fulfillment)
    {
        try {
            $fulfillment->confirmReceipt($order->id, (int) Auth::id());
        } catch (\DomainException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->back()->with('success', 'Penerimaan pesanan sudah dikonfirmasi.');
    }
}
