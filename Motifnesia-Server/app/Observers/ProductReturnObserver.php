<?php

namespace App\Observers;

use App\Models\Notification;
use App\Models\ProductReturn;
use App\Services\AdminNotification;
use App\Support\WebApi\FrontendUrl;

class ProductReturnObserver
{
    public function created(ProductReturn $return): void
    {
        $this->notifyAdmin($return, 'admin.returns.index', ['kasir', 'owner'], 'Pengajuan baru menunggu tinjauan Kasir.');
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
            $this->notifyAdmin($return, 'admin.return-inspections.index', ['gudang', 'owner'], 'Bukti paket tersedia untuk pemeriksaan Gudang.');
        } elseif ($return->return_stage === ProductReturn::REFUND) {
            $this->notifyAdmin($return, 'admin.refunds.index', ['finance', 'owner'], 'Pemeriksaan retur selesai. Pengembalian dana menunggu Finance.');
        } elseif (in_array($return->return_stage, [ProductReturn::EXCHANGED, ProductReturn::REFUNDED], true)) {
            $this->notifyAdmin($return, 'admin.returns.index', ['kasir', 'owner'], $message);
        }

        if ($return->wasChanged('received_at') && $return->received_at) {
            $roles = $return->return_stage === ProductReturn::REFUND ? ['kasir'] : ['kasir', 'owner'];
            $this->notifyAdmin($return, 'admin.returns.index', $roles, 'Paket retur sudah diterima dan diperiksa Gudang. '.$message);
        }
    }

    private function notifyAdmin(ProductReturn $return, string $route, array $roles, string $message): void
    {
        AdminNotification::send('return', 'Retur #'.$return->id, $message, FrontendUrl::path($route), $roles,
            data: $this->context($return));
    }

    private function notify(ProductReturn $return, string $route, int $recipient, string $message): void
    {
        Notification::create([
            'user_id' => $recipient,
            'type' => 'return',
            'title' => 'Retur #'.$return->id,
            'message' => $message,
            'link' => FrontendUrl::to($route),
            'priority' => 'normal',
            'is_read' => false,
            'data' => $this->context($return),
        ]);
    }

    private function context(ProductReturn $return): array
    {
        return [
            'return_id' => $return->id,
            'order_item_id' => $return->order_item_id,
            'status' => $return->status,
            'return_stage' => $return->return_stage,
        ];
    }
}
