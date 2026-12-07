<?php

namespace Tests\Feature;

use App\Models\MetodePembayaran;
use App\Models\Order;
use App\Models\Produk;
use App\Models\User;
use App\Services\OrderStockService;
use App\Services\ProductService;
use App\Services\StockInventoryService;
use Database\Seeders\DeliveryStatusSeeder;
use Database\Seeders\MetodePembayaranSeeder;
use Database\Seeders\MetodePengirimanSeeder;
use Database\Seeders\ProdukSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StockLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_opname_keeps_reservations_and_expiry_releases_only_system_stock_once(): void
    {
        $this->seed([DeliveryStatusSeeder::class, MetodePembayaranSeeder::class, MetodePengirimanSeeder::class]);
        $product = Produk::create(['nama_produk' => 'Batik Promo', 'kategori' => 'Pria']);
        app(ProductService::class)->initializeVariantStocks($product, ['pendek' => ['M' => 5]]);
        $order = $this->unpaidOrder($product);
        $order->update(['payment_status' => Order::PAYMENT_PENDING, 'payment_deadline_at' => now()]);
        app(OrderStockService::class)->reserve($order);

        $product->warehouseStocks()->where('ukuran', 'M')->update(['stok' => 8]);
        $opname = app(StockInventoryService::class)->adjustSystemToWarehouse($product->id, 'M');
        $this->assertSame(6, $opname->system_stock_after);
        $this->assertNull(app(StockInventoryService::class)->adjustSystemToWarehouse($product->id, 'M'));

        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertSame('released', $order->fresh()->inventory_status);
        $this->assertSame('expired', $order->fresh()->payment_status);
        $this->assertSame(8, $product->fresh()->stockForSize('M'));
        $this->assertDatabaseHas('product_size_stocks', ['produk_id' => $product->id, 'reserved_qty' => 0]);
        $this->assertDatabaseHas('warehouse_stocks', ['produk_id' => $product->id, 'stok' => 8]);
        $this->assertSame(1, DB::table('stock_movements')->where('movement_type', 'order_released')->count());
    }

    public function test_product_seeder_initializes_five_per_sleeve_and_size(): void
    {
        $this->seed(ProdukSeeder::class);
        $product = Produk::where('sku', 'BTK-KWG-001')->firstOrFail();

        $this->assertSame(40, $product->stok);
        $this->assertCount(8, $product->sizeStocks);
        $this->assertCount(8, $product->warehouseStocks);
        foreach (['pendek', 'panjang'] as $sleeve) {
            foreach (['S', 'M', 'L', 'XL'] as $size) {
                $this->assertSame(5, $product->stockForSize($size, $sleeve));
                $this->assertSame(5, $product->warehouseStocks()->where('ukuran', $size)->where('jenis_lengan', $sleeve)->value('stok'));
            }
        }
        $this->assertFalse(Schema::hasColumn('produk', 'stok'));
    }

    public function test_migration_moves_legacy_total_and_recovers_known_reservations(): void
    {
        $this->seed([DeliveryStatusSeeder::class, MetodePembayaranSeeder::class, MetodePengirimanSeeder::class]);
        $migration = require database_path('migrations/2026_12_01_000001_use_stock_balances_by_size.php');
        $migration->down();
        $id = DB::table('produk')->insertGetId(['nama_produk' => 'Batik Lama', 'stok' => 7, 'ukuran' => 'M,XL']);
        $groupedId = DB::table('produk')->insertGetId(['nama_produk' => 'Batik Ukuran Gabung', 'stok' => 7, 'ukuran' => 'S,L']);
        DB::table('product_size_stocks')->insert(['produk_id' => $groupedId, 'ukuran' => 'S,L', 'stok' => 7]);
        DB::table('warehouse_stocks')->insert(['produk_id' => $groupedId, 'ukuran' => 'S,L', 'stok' => 9]);
        $product = Produk::findOrFail($id);
        $order = $this->unpaidOrder($product);
        $migration->up();

        $this->assertFalse(Schema::hasColumn('produk', 'stok'));
        $this->assertSame(7, $product->fresh()->stok);
        $this->assertSame('reserved', $order->fresh()->inventory_status);
        $this->assertDatabaseHas('product_size_stocks', [
            'produk_id' => $id, 'ukuran' => 'M', 'stok' => 4, 'reserved_qty' => 2,
        ]);
        $this->assertDatabaseHas('warehouse_stocks', ['produk_id' => $id, 'ukuran' => 'M', 'stok' => 6]);
        $this->assertDatabaseHas('warehouse_stocks', ['produk_id' => $id, 'ukuran' => 'XL', 'stok' => 3]);
        $this->assertDatabaseMissing('product_size_stocks', ['produk_id' => $groupedId, 'ukuran' => 'S,L']);
        $this->assertDatabaseHas('product_size_stocks', ['produk_id' => $groupedId, 'ukuran' => 'S', 'stok' => 4]);
        $this->assertDatabaseHas('product_size_stocks', ['produk_id' => $groupedId, 'ukuran' => 'L', 'stok' => 3]);
        $this->assertDatabaseMissing('warehouse_stocks', ['produk_id' => $groupedId, 'ukuran' => 'S,L']);
        $this->assertDatabaseHas('warehouse_stocks', ['produk_id' => $groupedId, 'ukuran' => 'S', 'stok' => 5]);
        $this->assertDatabaseHas('warehouse_stocks', ['produk_id' => $groupedId, 'ukuran' => 'L', 'stok' => 4]);
    }

    public function test_variant_migration_backfills_sleeve_for_stock_and_orders(): void
    {
        $this->seed([DeliveryStatusSeeder::class, MetodePembayaranSeeder::class, MetodePengirimanSeeder::class]);
        $migration = require database_path('migrations/2026_12_01_000002_add_sleeves_to_stock_variants.php');
        $migration->down();
        $product = Produk::create(['nama_produk' => 'Batik Lama', 'jenis_lengan' => 'Lengan Panjang']);
        $product->sizeStocks()->create(['ukuran' => 'M', 'stok' => 3, 'reserved_qty' => 2]);
        $product->warehouseStocks()->create(['ukuran' => 'M', 'stok' => 5]);
        $order = $this->unpaidOrder($product);

        $migration->up();

        $this->assertSame(3, $product->fresh()->stockForSize('M', 'panjang'));
        $this->assertSame(0, $product->fresh()->stockForSize('M', 'pendek'));
        $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'jenis_lengan' => 'panjang']);
        $this->assertDatabaseHas('product_size_stocks', [
            'produk_id' => $product->id, 'ukuran' => 'M', 'jenis_lengan' => 'panjang', 'reserved_qty' => 2,
        ]);
        $this->assertDatabaseHas('warehouse_stocks', [
            'produk_id' => $product->id, 'ukuran' => 'M', 'jenis_lengan' => 'panjang', 'stok' => 5,
        ]);
    }

    private function unpaidOrder(Produk $product): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'order_number' => 'ORD-UJI-STOK',
            'alamat' => 'Alamat uji',
            'metode_pengiriman_id' => 1,
            'metode_pembayaran_id' => MetodePembayaran::forCheckout(false)->orderBy('id')->value('id'),
            'delivery_status_id' => 1,
            'total_ongkir' => 0,
            'total_bayar' => 100000,
            'payment_status' => 'waiting_verification',
            'payment_deadline_at' => now()->subMinute(),
        ]);
        $order->orderItems()->create([
            'produk_id' => $product->id, 'nama_produk' => $product->nama_produk,
            'ukuran' => 'M', 'qty' => 2, 'harga' => 50000, 'subtotal' => 100000,
        ]);

        return $order;
    }
}
