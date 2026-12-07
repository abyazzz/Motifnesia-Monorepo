<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SIZES = ['S', 'M', 'L', 'XL'];

    public function up(): void
    {
        if (! Schema::hasColumn('product_size_stocks', 'reserved_qty')) {
            Schema::table('product_size_stocks', fn (Blueprint $table) =>
                $table->unsignedInteger('reserved_qty')->default(0));
        }
        if (! Schema::hasColumn('orders', 'inventory_status')) {
            Schema::table('orders', fn (Blueprint $table) =>
                $table->string('inventory_status', 16)->nullable());
        }
        if (! Schema::hasColumn('produk', 'stok')) {
            return;
        }

        DB::transaction(function () {
            // The legacy checkout already deducted availability. Recover only identifiable open reservations.
            DB::table('orders')
                ->whereNull('inventory_status')
                ->whereIn('payment_status', ['waiting_verification', 'rejected', 'verified'])
                ->whereNotIn('delivery_status_id', [
                    config('order.delivery_status.in_transit'),
                    config('order.delivery_status.delivered'),
                ])
                ->whereExists(fn ($query) => $query->selectRaw('1')->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id'))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('order_items')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->where(fn ($query) => $query->whereNull('ukuran')
                        ->orWhereRaw('UPPER(TRIM(ukuran)) NOT IN (?, ?, ?, ?)', self::SIZES)
                        ->orWhere('qty', '<=', 0)))
                ->update(['inventory_status' => 'reserved']);

            DB::table('produk')->select('id', 'stok', 'ukuran', 'sku')->chunkById(200, function ($products) {
                $ids = $products->pluck('id');
                $system = DB::table('product_size_stocks')->whereIn('produk_id', $ids)->get()->groupBy('produk_id');
                $warehouse = DB::table('warehouse_stocks')->whereIn('produk_id', $ids)->get()->groupBy('produk_id');
                $reserved = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                    ->where('orders.inventory_status', 'reserved')->whereIn('order_items.produk_id', $ids)
                    ->selectRaw('order_items.produk_id, UPPER(TRIM(order_items.ukuran)) AS ukuran, SUM(order_items.qty) AS qty')
                    ->groupBy('order_items.produk_id')->groupByRaw('UPPER(TRIM(order_items.ukuran))')
                    ->get()->groupBy('produk_id');

                foreach ($products as $product) {
                    [$existing, $available] = $this->normalizeSizeStocks(
                        'product_size_stocks', $system->get($product->id, collect()),
                    );
                    [$existingWarehouse, $physical] = $this->normalizeSizeStocks(
                        'warehouse_stocks', $warehouse->get($product->id, collect()),
                    );
                    $held = $reserved->get($product->id, collect())->pluck('qty', 'ukuran');
                    if ($available === []) {
                        $available = $this->splitStock((int) $product->stok, $this->recordedSizes($product->ukuran) ?: ['M']);
                    }

                    foreach (array_unique([...array_keys($available), ...array_keys($physical), ...$held->keys()]) as $size) {
                        $key = ['produk_id' => $product->id, 'ukuran' => $size];
                        $sellable = (int) ($available[$size] ?? 0);
                        $reservedQty = (int) $held->get($size, 0);
                        $warehouseQty = $physical[$size] ?? $sellable + $reservedQty;

                        $warehouseRow = $existingWarehouse->get($size);
                        if (! $warehouseRow) {
                            DB::table('warehouse_stocks')->insert($key + [
                                'stok' => $warehouseQty, 'created_at' => now(), 'updated_at' => now(),
                            ]);
                        } elseif ((int) $warehouseRow->stok !== $warehouseQty) {
                            DB::table('warehouse_stocks')->where('id', $warehouseRow->id)->update(['stok' => $warehouseQty]);
                        }

                        $balance = [
                            'stok' => min($sellable, max(0, $warehouseQty - $reservedQty)),
                            'reserved_qty' => $reservedQty,
                        ];
                        if ($existing->has($size)) {
                            DB::table('product_size_stocks')->where($key)->update($balance);
                        } else {
                            DB::table('product_size_stocks')->insert($key + $balance + [
                                'sku' => $product->sku ? $product->sku.'-'.$size : null,
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                        }
                    }
                }
            });
        });

        Schema::table('produk', fn (Blueprint $table) => $table->dropColumn('stok'));
    }

    public function down(): void
    {
        Schema::table('produk', fn (Blueprint $table) => $table->integer('stok')->default(0));
        DB::table('produk')->select('id')->chunkById(200, function ($products) {
            $totals = DB::table('product_size_stocks')->whereIn('produk_id', $products->pluck('id'))
                ->selectRaw('produk_id, SUM(stok) AS total')->groupBy('produk_id')->pluck('total', 'produk_id');
            foreach ($products as $product) {
                DB::table('produk')->where('id', $product->id)->update(['stok' => $totals->get($product->id, 0)]);
            }
        });
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('inventory_status'));
        Schema::table('product_size_stocks', fn (Blueprint $table) => $table->dropColumn('reserved_qty'));
    }

    private function normalizeSizeStocks(string $table, Collection $rows): array
    {
        $existing = $rows->keyBy('ukuran');
        $totals = [];
        $legacyIds = [];
        foreach ($rows as $row) {
            $sizes = $this->recordedSizes($row->ukuran);
            $quantities = [$row->ukuran => (int) $row->stok];
            if ($sizes && $sizes !== [$row->ukuran]) {
                $quantities = $this->splitStock((int) $row->stok, $sizes);
                $existing->forget($row->ukuran);
                $legacyIds[] = $row->id;
            }
            foreach ($quantities as $size => $qty) {
                $totals[$size] = ($totals[$size] ?? 0) + $qty;
            }
        }
        if ($legacyIds) {
            DB::table($table)->whereIn('id', $legacyIds)->delete();
        }

        return [$existing, $totals];
    }

    private function recordedSizes(?string $sizes): array
    {
        return array_values(array_unique(array_intersect(
            array_map('trim', explode(',', strtoupper((string) $sizes))),
            self::SIZES,
        )));
    }

    private function splitStock(int $total, array $sizes): array
    {
        $total = max(0, $total);
        $counts = [];
        foreach ($sizes as $index => $size) {
            $counts[$size] = intdiv($total, count($sizes)) + (int) ($index < $total % count($sizes));
        }

        return $counts;
    }
};
