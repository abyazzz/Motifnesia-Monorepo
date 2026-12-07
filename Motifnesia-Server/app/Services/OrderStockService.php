<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductReturn;
use App\Models\Produk;
use App\Models\ProductSizeStock;
use App\Models\StockMovement;
use App\Models\WarehouseStock;
use App\Support\ProductVariant;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class OrderStockService
{
    public function reserve(Order $order): void
    {
        $this->move($order, null, Order::INVENTORY_RESERVED);
    }

    public function dispatch(Order $order): void
    {
        $this->move($order, Order::INVENTORY_RESERVED, Order::INVENTORY_DISPATCHED);
    }

    public function release(Order $order): void
    {
        $this->move($order, Order::INVENTORY_RESERVED, Order::INVENTORY_RELEASED);
    }

    private function move(Order $order, ?string $from, string $to): void
    {
        DB::transaction(function () use ($order, $from, $to) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->inventory_status !== $from) {
                return;
            }

            $items = $lockedOrder->orderItems()
                ->selectRaw('produk_id, jenis_lengan, UPPER(TRIM(ukuran)) AS ukuran, SUM(qty) AS qty')
                ->groupBy('produk_id', 'jenis_lengan')->groupByRaw('UPPER(TRIM(ukuran))')
                ->orderBy('produk_id')->orderBy('jenis_lengan')->orderBy('ukuran')
                ->get();

            foreach ($items as $item) {
                $this->moveVariant($lockedOrder, (int) $item->produk_id, $item->jenis_lengan, (string) $item->ukuran, (int) $item->qty, $to);
            }
            $lockedOrder->forceFill(['inventory_status' => $to])->save();
        });
    }

    public function moveReturnVariant(ProductReturn $return, int $productId, string $sleeve, string $size, string $movement): void
    {
        $this->moveVariant($return, $productId, $sleeve, $size, (int) $return->orderItem->qty, $movement);
    }

    private function moveVariant(Order|ProductReturn $reference, int $productId, string $sleeve, string $size, int $qty, string $to): void
    {
        $product = Produk::without(['coverPhoto', 'sizeStocks'])->lockForUpdate()->findOrFail($productId);
        $key = ['produk_id' => $productId, 'ukuran' => $size, 'jenis_lengan' => $sleeve];
        $variant = (ProductVariant::SLEEVES[$sleeve] ?? $sleeve).' ukuran '.$size;
        $system = ProductSizeStock::where($key)->lockForUpdate()->first();
        $warehouse = WarehouseStock::where($key)->lockForUpdate()->first();
        if (! $system || ! $warehouse || $qty <= 0) {
            throw new DomainException('Stok '.$variant.' untuk '.$product->nama_produk.' belum tersedia.');
        }

        $available = $system->stok;
        $physical = $warehouse->stok;
        $reserved = $system->reserved_qty;
        $systemAfter = $available;
        $warehouseAfter = $physical;

        if ($to === 'restocked') {
            $warehouseAfter += $qty;
            $systemAfter += $qty;
        } elseif ($to === Order::INVENTORY_RESERVED) {
            if (! $product->is_active || $qty > $available || $qty > $physical - $reserved) {
                throw new DomainException('Stok '.$variant.' untuk '.$product->nama_produk.' tidak mencukupi.');
            }
            $systemAfter -= $qty;
            $reserved += $qty;
        } else {
            if ($qty > $reserved) {
                throw new DomainException('Jumlah reservasi stok pesanan ini tidak sesuai.');
            }
            $reserved -= $qty;
            if ($to === Order::INVENTORY_DISPATCHED) {
                $warehouseAfter -= $qty;
                if ($warehouseAfter < $available + $reserved) {
                    throw new DomainException('Stok gudang '.$variant.' untuk '.$product->nama_produk.' tidak mencukupi.');
                }
            } else {
                $systemAfter = min($available + $qty, max(0, $physical - $reserved));
            }
        }

        if ($warehouseAfter !== $physical) {
            $warehouse->update(['stok' => $warehouseAfter, 'updated_by' => Auth::id()]);
        }

        $isOrder = $reference instanceof Order;
        $system->update(['stok' => $systemAfter, 'reserved_qty' => $reserved]);
        StockMovement::create($key + [
            'movement_type' => ($isOrder ? 'order_' : 'return_').$to,
            'reference_type' => $reference::class,
            'reference_id' => $reference->id,
            'qty_change' => $to === Order::INVENTORY_DISPATCHED ? $warehouseAfter - $physical : $systemAfter - $available,
            'system_stock_before' => $available,
            'system_stock_after' => $systemAfter,
            'warehouse_stock_before' => $physical,
            'warehouse_stock_after' => $warehouseAfter,
            'user_id' => Auth::id(),
            'note' => $isOrder ? 'Pesanan '.$reference->order_number : 'Retur #'.$reference->id,
        ]);
    }
}
