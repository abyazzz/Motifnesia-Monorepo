<?php

namespace App\Observers;

use App\Models\Notification;
use App\Models\ProductReturn;
use App\Support\WebApi\FrontendUrl;

class ProductReturnObserver
{
    public function created(ProductReturn $return): void
    {
        $this->notify($return, 'admin.returns.index', null, 'Pengajuan baru menunggu tinjauan Kasir.');
        $this->notify($return, 'customer.returns.index', $return->user_id, 'Pengajuan retur diterima dan menunggu tinjauan Kasir.');
    }

    public function updated(ProductReturn $return): void
    {
        if (! $return->wasChanged('return_stage')) {
            return;
        }

        $message = match ($return->return_stage) {
            ProductReturn::CHOICE => 'Varian asli tidak tersedia. Pilih produk lain dengan harga sama atau pengembalian dana.',
            ProductReturn::APPROVED => 'Retur disetujui. Kirim barang kembali dan unggah foto paket.',
            ProductReturn::INSPECTION => 'Bukti pengiriman diterima. Gudang akan memeriksa paket saat tiba.',
            ProductReturn::SHIPPING => 'Pemeriksaan selesai. Gudang menyiapkan pengiriman produk pengganti.',
            ProductReturn::REFUND => 'Pemeriksaan selesai. Finance akan mencatat pengembalian dana.',
            ProductReturn::EXCHANGED => 'Produk pengganti telah dikirim. Detail pengiriman tersedia di Retur Saya.',
            ProductReturn::REFUNDED => 'Pengembalian dana tercatat. Bukti transfer tersedia di Retur Saya.',
            default => $return->stageLabel(),
        };
        $this->notify($return, 'customer.returns.index', $return->user_id, $message);

        if ($return->return_stage === ProductReturn::INSPECTION) {
            $this->notify($return, 'admin.return-inspections.index', null, 'Bukti paket tersedia untuk pemeriksaan Gudang.');
        } elseif ($return->return_stage === ProductReturn::REFUND) {
            $this->notify($return, 'admin.refunds.index', null, 'Pemeriksaan retur selesai. Pengembalian dana menunggu Finance.');
        }
    }

    private function notify(ProductReturn $return, string $route, ?int $recipient, string $message): void
    {
        Notification::create([
            'user_id' => $recipient,
            'type' => 'return',
            'title' => 'Retur #'.$return->id,
            'message' => $message,
            'link' => FrontendUrl::to($route),
            'priority' => 'normal',
            'is_read' => false,
            'data' => [
                'return_id' => $return->id,
                'order_item_id' => $return->order_item_id,
                'status' => $return->status,
                'return_stage' => $return->return_stage,
            ],
        ]);
    }
}
