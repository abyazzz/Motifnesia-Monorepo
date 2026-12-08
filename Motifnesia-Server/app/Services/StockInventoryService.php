<?php

namespace App\Services;

use App\Models\ProductSizeStock;
use App\Models\Produk;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockProcurement;
use App\Models\WarehouseStock;
use App\Support\ProductVariant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StockInventoryService
{
    public const SIZES = ProductVariant::SIZES;
    public const LOW_STOCK = 10;

    public function applyProcurement(StockProcurement $procurement): bool
    {
        return DB::transaction(function () use ($procurement) {
            $procurement = StockProcurement::whereKey($procurement->id)->lockForUpdate()->firstOrFail();
            if ($procurement->status === StockProcurement::STATUS_STOCK_APPLIED || $procurement->stock_applied_at) {
                return false;
            }
            if ($procurement->status !== StockProcurement::STATUS_ARRIVED) {
                throw new \DomainException('Stok hanya bisa diterapkan setelah barang diterima.');
            }

            $items = $procurement->items()->orderBy('produk_id')->orderBy('jenis_lengan')->get();
            if ($items->isEmpty()) {
                throw new \DomainException('Pengadaan ini tidak memiliki produk untuk diterapkan.');
            }

            foreach ($items as $item) {
                // The product lock also protects creation of missing balances.
                Produk::without(['coverPhoto', 'sizeStocks'])->lockForUpdate()->findOrFail($item->produk_id);
                foreach ($item->sizeQuantities() as $size => $qty) {
                    if ($qty > 0) {
                        $this->receiveIntoWarehouse($item->produk_id, $item->jenis_lengan, $size, $qty, $procurement);
                    }
                }
            }

            $procurement->update([
                'status' => StockProcurement::STATUS_STOCK_APPLIED,
                'applied_by' => Auth::id(),
                'stock_applied_at' => now(),
            ]);

            return true;
        }, 3);
    }

    private function receiveIntoWarehouse(int $productId, string $sleeve, string $size, int $qty, StockProcurement $procurement): void
    {
        $key = ['produk_id' => $productId, 'ukuran' => $size, 'jenis_lengan' => $sleeve];
        $system = (int) ProductSizeStock::where($key)->lockForUpdate()->value('stok');
        $warehouse = (int) WarehouseStock::where($key)->lockForUpdate()->value('stok');

        WarehouseStock::updateOrCreate($key, [
            'stok' => $warehouse + $qty,
            'updated_by' => Auth::id(),
        ]);

        StockMovement::create($key + [
            'movement_type' => 'procurement_applied',
            'reference_type' => StockProcurement::class,
            'reference_id' => $procurement->id,
            'qty_change' => $qty,
            'system_stock_before' => $system,
            'system_stock_after' => $system,
            'warehouse_stock_before' => $warehouse,
            'warehouse_stock_after' => $warehouse + $qty,
            'user_id' => Auth::id(),
            'note' => 'Penerimaan pengadaan '.$procurement->procurement_number,
        ]);
    }

    public function adjustSystemToWarehouse(int $productId, string $size, ?string $note = null, ?string $sleeve = null): ?StockOpname
    {
        $size = strtoupper(trim($size));

        return DB::transaction(function () use ($productId, $size, $note, $sleeve) {
            $product = Produk::without(['coverPhoto', 'sizeStocks'])->lockForUpdate()->findOrFail($productId);
            $system = $product->sizeStocks()->where('ukuran', $size)->lockForUpdate()->get()->keyBy('jenis_lengan');
            $warehouse = $product->warehouseStocks()->where('ukuran', $size)->lockForUpdate()->get()->keyBy('jenis_lengan');
            if ($sleeve === null) {
                $sleeves = $system->keys()->merge($warehouse->keys())->unique();
                if ($sleeves->count() > 1) {
                    throw ValidationException::withMessages(['jenis_lengan' => 'Pilih jenis lengan yang ingin disesuaikan.']);
                }
                $sleeve = $sleeves->first() ?? 'pendek';
            }

            return $this->adjustVariant($product, $sleeve, $size, $system->get($sleeve), $warehouse->get($sleeve), $note);
        }, 3);
    }

    public function adjustAllToWarehouse(string $note): int
    {
        return DB::transaction(function () use ($note) {
            $adjusted = 0;
            Produk::without('coverPhoto')->with([
                'sizeStocks' => fn ($query) => $query->lockForUpdate(),
                'warehouseStocks' => fn ($query) => $query->lockForUpdate(),
            ])->where('is_active', true)->lockForUpdate()->chunkById(100, function ($products) use (&$adjusted, $note) {
                foreach ($products as $product) {
                    $system = $product->sizeStocks->groupBy(['jenis_lengan', 'ukuran']);
                    $warehouse = $product->warehouseStocks->groupBy(['jenis_lengan', 'ukuran']);
                    foreach (array_keys(ProductVariant::SLEEVES) as $sleeve) {
                        foreach (self::SIZES as $size) {
                            $systemStock = $system->get($sleeve)?->get($size)?->first();
                            $warehouseStock = $warehouse->get($sleeve)?->get($size)?->first();
                            if ($this->adjustVariant($product, $sleeve, $size, $systemStock, $warehouseStock, $note)) {
                                $adjusted++;
                            }
                        }
                    }
                }
            });

            return $adjusted;
        }, 3);
    }

    private function adjustVariant(
        Produk $product,
        string $sleeve,
        string $size,
        ?ProductSizeStock $system,
        ?WarehouseStock $warehouse,
        ?string $note
    ): ?StockOpname {
        $systemBefore = (int) ($system?->stok ?? 0);
        $warehouseBefore = (int) ($warehouse?->stok ?? 0);
        $available = max(0, $warehouseBefore - (int) ($system?->reserved_qty ?? 0));
        if ($available === $systemBefore) {
            return null;
        }

        $variant = ['produk_id' => $product->id, 'ukuran' => $size, 'jenis_lengan' => $sleeve];
        $system ??= new ProductSizeStock($variant);
        $system->fill([
            'sku' => ProductVariant::sku($product->sku, $sleeve, $size),
            'stok' => $available,
        ])->save();

        $opname = StockOpname::create($variant + [
            'opname_number' => $this->generateOpnameNumber(),
            'system_stock_before' => $systemBefore,
            'warehouse_stock_before' => $warehouseBefore,
            'system_stock_after' => $available,
            'difference' => $available - $systemBefore,
            'adjusted_by' => Auth::id(),
            'note' => $note,
        ]);

        StockMovement::create($variant + [
            'movement_type' => 'stock_opname',
            'reference_type' => StockOpname::class,
            'reference_id' => $opname->id,
            'qty_change' => $available - $systemBefore,
            'system_stock_before' => $systemBefore,
            'system_stock_after' => $available,
            'warehouse_stock_before' => $warehouseBefore,
            'warehouse_stock_after' => $warehouseBefore,
            'user_id' => Auth::id(),
            'note' => $note ?: 'Stok sistem disesuaikan dengan stok gudang.',
        ]);

        return $opname;
    }

    public function stockMatrix(?int $productId = null)
    {
        return Produk::with(['sizeStocks', 'warehouseStocks'])
            ->where('is_active', true)
            ->when($productId, fn ($query) => $query->whereKey($productId))
            ->orderBy('nama_produk')
            ->get()
            ->map(function (Produk $product) {
                $variants = $sizes = [];
                $systemStocks = $product->sizeStocks->groupBy(['jenis_lengan', 'ukuran']);
                $warehouseStocks = $product->warehouseStocks->groupBy(['jenis_lengan', 'ukuran']);
                $hasAdjustments = false;
                foreach (array_keys(ProductVariant::SLEEVES) as $sleeve) {
                    foreach (self::SIZES as $size) {
                        $variant = $systemStocks->get($sleeve)?->get($size)?->first();
                        $system = (int) ($variant?->stok ?? 0);
                        $reserved = (int) ($variant?->reserved_qty ?? 0);
                        $physical = $warehouseStocks->get($sleeve)?->get($size)?->first();
                        $warehouse = (int) ($physical?->stok ?? 0);
                        $adjustment = max(0, $warehouse - $reserved) - $system;
                        $balance = [
                            'system' => $system,
                            'warehouse' => $warehouse,
                            'difference' => $warehouse - $system,
                            'reserved' => $reserved,
                            'adjustment' => $adjustment,
                        ];
                        $variants[$sleeve][$size] = $balance + ['tracked' => $variant !== null || $physical !== null];
                        foreach ($balance as $key => $qty) {
                            $sizes[$size][$key] = ($sizes[$size][$key] ?? 0) + $qty;
                        }
                        $hasAdjustments = $hasAdjustments || $adjustment !== 0;
                    }
                }

                return ['product' => $product, 'variants' => $variants, 'sizes' => collect($sizes), 'has_adjustments' => $hasAdjustments];
            });
    }

    private function generateOpnameNumber(): string
    {
        return 'OPN-'.now()->format('Ymd-His').'-'.Str::upper(Str::random(10));
    }
}
