<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\Notification;
use App\Models\Produk;
use App\Services\AdminNotification;
use App\Support\WebApi\FrontendUrl;

class OrderObserver
{
    /**
     * Handle the Order "created" event.
     */
    public function created(Order $order)
    {
        // Notifikasi untuk customer
        Notification::create([
            'user_id' => $order->user_id,
            'type' => 'order',
            'title' => 'Status Pesanan Anda: Pending',
            'message' => 'Pesanan #' . $order->id . ' dengan total Rp ' . number_format($order->total_bayar, 0, ',', '.') . ' menunggu konfirmasi pembayaran.',
            'link' => FrontendUrl::to('customer.profile.index'),
            'priority' => 'important',
            'is_read' => false,
        ]);
    }

    /**
     * Handle the Order "updated" event.
     */
    public function updated(Order $order)
    {
        if ($order->wasChanged('payment_status')) {
            if ($order->payment_status === 'verified') {
                AdminNotification::send('order', 'Pembayaran pesanan berhasil',
                    'Pembayaran pesanan '.$order->order_number.' sudah dikonfirmasi.',
                    FrontendUrl::path('admin.orders.status'), AdminNotification::ALL, 'important', ['order_id' => $order->id]);
            } elseif (in_array($order->payment_status, ['waiting_verification', Order::PAYMENT_REVIEW], true)) {
                AdminNotification::send('order', 'Pembayaran perlu ditinjau',
                    'Finance perlu memeriksa pembayaran pesanan '.$order->order_number.'.',
                    FrontendUrl::path('admin.orders.status'), ['finance', 'owner'], 'important', ['order_id' => $order->id]);
            }
        }

        // Jika status pengiriman berubah
        if ($order->isDirty('delivery_status_id')) {
            // Load relasi deliveryStatus jika belum di-load
            $order->load('deliveryStatus');
            $statusName = $order->deliveryStatus ? $order->deliveryStatus->nama_status : 'Unknown';
            $priority = 'normal';
            
            // Set priority berdasarkan status
            if (strtolower($statusName) === 'pending') {
                $priority = 'important';
            } elseif (in_array(strtolower($statusName), ['diproses', 'dikemas'])) {
                $priority = 'normal';
            } elseif (strtolower($statusName) === 'dalam perjalanan') {
                $priority = 'important';
            } elseif (strtolower($statusName) === 'sampai') {
                $priority = 'info';
            }

            if (in_array((int) $order->delivery_status_id, [(int) config('order.delivery_status.in_transit'), (int) config('order.delivery_status.delivered')], true)) {
                AdminNotification::send('order', 'Pengiriman pesanan diperbarui',
                    'Pesanan '.$order->order_number.' berstatus '.$statusName.'.',
                    FrontendUrl::path('admin.orders.status'), ['kasir', 'owner'], $priority, ['order_id' => $order->id]);
            }

            // Midtrans settlement sends its own payment notification for the move to processing.
            if (! ($order->midtrans_channel && (int) $order->delivery_status_id === (int) config('order.delivery_status.processing'))) {
                Notification::create([
                    'user_id' => $order->user_id,
                    'type' => 'order',
                    'title' => 'Status Pesanan Anda: ' . $statusName,
                    'message' => 'Pesanan '.$order->order_number.' berstatus '.$statusName.'.',
                    'link' => FrontendUrl::to('customer.transaction.success', $order->id),
                    'priority' => $priority,
                    'is_read' => false,
                ]);
            }

            // Jika status berubah menjadi "Sampai", update kolom terjual
            if (strtolower($statusName) === 'sampai' && ! $order->sold_counted_at) {
                $order->load('orderItems');
                foreach ($order->orderItems as $item) {
                    $produk = Produk::find($item->produk_id);
                    if ($produk) {
                        $produk->increment('terjual', $item->qty);
                    }
                }

                $order->forceFill(['sold_counted_at' => now()])->saveQuietly();
            }
        }
    }
}
