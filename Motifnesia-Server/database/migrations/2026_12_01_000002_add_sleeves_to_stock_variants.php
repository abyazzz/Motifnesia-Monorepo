<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PRODUCT_KEYS = [
        'product_size_stocks' => 'produk_id',
        'warehouse_stocks' => 'produk_id',
        'stock_procurement_items' => 'produk_id',
        'stock_opnames' => 'produk_id',
        'stock_movements' => 'produk_id',
        'order_items' => 'produk_id',
        'shopping_card' => 'product_id',
        'checkout_items' => 'product_id',
    ];

    private const UNIQUE_KEYS = [
        'product_size_stocks' => ['produk_id', 'ukuran'],
        'warehouse_stocks' => ['produk_id', 'ukuran'],
        'stock_procurement_items' => ['stock_procurement_id', 'produk_id'],
    ];

    public function up(): void
    {
        foreach (array_keys(self::PRODUCT_KEYS) as $table) {
            if (! Schema::hasColumn($table, 'jenis_lengan')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->string('jenis_lengan', 8)->default('pendek'));
            }
        }

        DB::transaction(function () {
            foreach (self::PRODUCT_KEYS as $table => $productColumn) {
                DB::table($table)->whereIn($productColumn, fn ($query) => $query->from('produk')->select('id')
                    ->whereRaw("LOWER(TRIM(jenis_lengan)) IN ('panjang', 'lengan panjang')"))
                    ->update(['jenis_lengan' => 'panjang']);
            }
        });

        foreach (self::UNIQUE_KEYS as $table => $oldColumns) {
            $name = $table.'_variant_unique';
            if (! Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->unique([...$oldColumns, 'jenis_lengan'], $name));
            }
            if (Schema::hasIndex($table, $oldColumns, 'unique')) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropUnique($oldColumns));
            }
        }
    }

    public function down(): void
    {
        foreach (self::PRODUCT_KEYS as $table => $productColumn) {
            $hasBothSleeves = DB::table($table)->select($productColumn)->groupBy($productColumn)
                ->havingRaw('COUNT(DISTINCT jenis_lengan) > 1')->exists();
            if ($hasBothSleeves) {
                throw new RuntimeException('Rollback varian akan mencampur data lengan pendek dan panjang. Gunakan snapshot sebelum migrasi.');
            }
        }

        foreach (self::UNIQUE_KEYS as $table => $columns) {
            Schema::table($table, function (Blueprint $blueprint) use ($table, $columns) {
                $blueprint->unique($columns);
                $blueprint->dropUnique($table.'_variant_unique');
            });
        }

        foreach (array_keys(self::PRODUCT_KEYS) as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn('jenis_lengan'));
        }
    }
};
