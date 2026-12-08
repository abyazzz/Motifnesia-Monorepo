<?php

namespace App\Observers;

use App\Models\StockMovement;
use App\Services\AdminNotification;
use App\Services\StockInventoryService;
use App\Support\ProductVariant;
use App\Support\WebApi\FrontendUrl;

class StockMovementObserver
{
    public function created(StockMovement $movement): void
    {
        $before = $movement->system_stock_before;
        $after = $movement->system_stock_after;
        $out = $before > 0 && $after === 0;
        $low = $before >= StockInventoryService::LOW_STOCK && $after < StockInventoryService::LOW_STOCK;
        if (! $out && ! $low) {
            return;
        }

        $sleeve = ProductVariant::SLEEVES[$movement->jenis_lengan] ?? $movement->jenis_lengan;
        AdminNotification::send('stock', $out ? 'Stok jual habis' : 'Stok jual menipis',
            $movement->produk->nama_produk.' · '.$sleeve.' · '.$movement->ukuran.' tersisa '.$after.' unit.',
            FrontendUrl::path('admin.warehouse.index'), ['gudang', 'owner'], $out ? 'urgent' : 'important');
    }
}
