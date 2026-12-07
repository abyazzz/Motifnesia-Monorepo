<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderFulfillmentService
{
    public function __construct(private OrderStockService $stock) {}

    public function advance(int $orderId, int $status): void
    {
        DB::transaction(function () use ($orderId, $status) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            if ($order->payment_status !== 'verified') {
                throw new DomainException('Tunggu pembayaran terkonfirmasi sebelum memproses pengiriman.');
            }
            if ((int) $order->delivery_status_id === $status) {
                return;
            }
            if ($order->nextFulfillmentStatus() !== $status) {
                throw new DomainException('Ikuti urutan status dan unggah bukti sebelum menandai paket dikirim.');
            }

            if ($status === (int) config('order.delivery_status.in_transit')) {
                if (! in_array($order->inventory_status, [Order::INVENTORY_RESERVED, Order::INVENTORY_DISPATCHED], true)) {
                    throw new DomainException('Reservasi stok untuk pesanan ini perlu diperiksa sebelum pengiriman.');
                }
                $this->stock->dispatch($order);
                $order->shipment->update(['dispatched_at' => now(), 'dispatched_by' => Auth::id()]);
            }

            $this->recordStatus($order, $status);
        }, 3);
    }

    public function confirmReceipt(int $orderId, int $customerId): void
    {
        DB::transaction(function () use ($orderId, $customerId) {
            $order = Order::lockForUpdate()->findOrFail($orderId);
            abort_unless((int) $order->user_id === $customerId, 403);
            if ($order->customer_confirmed_at) {
                return;
            }
            if (! $order->canConfirmReceipt()) {
                throw new DomainException('Pesanan belum berada pada tahap yang bisa dikonfirmasi diterima.');
            }

            $order->customer_confirmed_at = now();
            $delivered = (int) config('order.delivery_status.delivered');
            if ((int) $order->delivery_status_id !== $delivered) {
                $this->recordStatus($order, $delivered);
            } else {
                $order->save();
                Notification::create([
                    'user_id' => null,
                    'type' => 'order',
                    'title' => 'Pelanggan mengonfirmasi penerimaan',
                    'message' => 'Pelanggan telah menerima pesanan '.$order->order_number.'.',
                    'link' => '/admin/order-status',
                    'priority' => 'info',
                    'is_read' => false,
                ]);
            }
            AuditLogService::log('confirm_order_receipt', $order);
        }, 3);
    }

    private function recordStatus(Order $order, int $status): void
    {
        $previousStatus = $order->delivery_status_id;
        $order->update(['delivery_status_id' => $status]);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'delivery_status_id' => $status,
            'changed_at' => now(),
        ]);
        AuditLogService::log('update_delivery_status', $order, details: [
            'old_delivery_status_id' => $previousStatus,
            'new_delivery_status_id' => $status,
        ]);
    }
}
