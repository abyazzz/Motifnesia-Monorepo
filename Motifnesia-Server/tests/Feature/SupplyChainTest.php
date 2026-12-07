<?php

namespace Tests\Feature;

use App\Models\ProductSizeStock;
use App\Models\Produk;
use App\Models\StockProcurement;
use App\Models\User;
use App\Models\WarehouseStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SupplyChainTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected User $gudang;
    protected User $cashier;
    protected Produk $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Create user accounts for testing
        $this->owner = User::create([
            'name' => 'test_owner',
            'full_name' => 'Test Owner',
            'email' => 'owner@motifnesia.test',
            'password' => bcrypt('password123'),
            'role' => 'admin',
            'admin_role' => 'owner',
            'account_status' => 'active',
        ]);

        $this->gudang = User::create([
            'name' => 'test_gudang',
            'full_name' => 'Test Gudang',
            'email' => 'gudang@motifnesia.test',
            'password' => bcrypt('password123'),
            'role' => 'admin',
            'admin_role' => 'gudang',
            'account_status' => 'active',
        ]);

        $this->cashier = User::create([
            'name' => 'test_cashier',
            'full_name' => 'Test Cashier',
            'email' => 'cashier@motifnesia.test',
            'password' => bcrypt('password123'),
            'role' => 'admin',
            'admin_role' => 'kasir',
            'account_status' => 'active',
        ]);

        // Create a test product
        $this->product = Produk::create([
            'nama_produk' => 'Test Batik Shirt',
            'harga' => 150000,
            'kategori' => 'Pria',
            'is_active' => true,
        ]);

        // Setup size stocks
        foreach (['S', 'M', 'L', 'XL'] as $size) {
            ProductSizeStock::create([
                'produk_id' => $this->product->id,
                'ukuran' => $size,
                'stok' => 10,
            ]);
            WarehouseStock::create([
                'produk_id' => $this->product->id,
                'ukuran' => $size,
                'stok' => 10,
            ]);
        }
    }

    #[Test]
    public function guests_cannot_access_supply_chain_pages()
    {
        $this->getJson(route('v1.admin.stock-procurements.index'))->assertUnauthorized();
        $this->getJson(route('v1.admin.warehouse.index'))->assertUnauthorized();
        $this->getJson(route('v1.admin.stock-opname.index'))->assertUnauthorized();
    }

    #[Test]
    public function supplier_management_routes_are_no_longer_available()
    {
        $this->authenticate($this->owner)->getJson('/api/v1/admin/suppliers')->assertNotFound();
        $this->postJson('/api/v1/admin/suppliers', ['name' => 'Fixture'])->assertNotFound();
    }

    #[Test]
    public function owner_and_gudang_can_manage_stock_and_warehouse()
    {
        // Cashier cannot access
        $this->authenticate($this->cashier)->getJson(route('v1.admin.stock-procurements.index'))->assertStatus(403);
        $this->authenticate($this->cashier)->getJson(route('v1.admin.warehouse.index'))->assertStatus(403);
        $this->authenticate($this->cashier)->getJson(route('v1.admin.stock-opname.index'))->assertStatus(403);

        // Gudang can access
        $this->authenticate($this->gudang)->getJson(route('v1.admin.stock-procurements.index'))->assertStatus(200);
        $this->authenticate($this->gudang)->getJson(route('v1.admin.warehouse.index'))->assertStatus(200);
        $this->authenticate($this->gudang)->getJson(route('v1.admin.stock-opname.index'))->assertStatus(200);

        // Owner (who has all permissions) can access
        $this->authenticate($this->owner)->getJson(route('v1.admin.stock-procurements.index'))->assertStatus(200);
        $this->authenticate($this->owner)->getJson(route('v1.admin.warehouse.index'))->assertStatus(200);
        $this->authenticate($this->owner)->getJson(route('v1.admin.stock-opname.index'))->assertStatus(200);
    }

    #[Test]
    public function procurement_creates_a_po_and_posts_only_to_warehouse_once()
    {
        $this->authenticate($this->gudang);
        $this->getJson(route('v1.admin.stock-procurements.create'))
            ->assertOk()->assertJsonMissingPath('data.suppliers');

        $response = $this->postJson(route('v1.admin.stock-procurements.store'), [
            'note' => 'Restock batik pagi',
            'items' => [$this->product->id => ['qty_s' => 5, 'qty_m' => 10, 'qty_l' => 0, 'qty_xl' => 15]],
        ]);

        $procurement = StockProcurement::sole();
        $response->assertOk()->assertJsonPath('redirect', '/admin/stock-procurements/'.$procurement->id);
        $this->assertNull($procurement->supplier_id);
        $this->assertSame('pending', $procurement->status);
        $this->assertSame(30, $procurement->total_qty);
        $this->assertDatabaseHas('stock_procurement_items', [
            'stock_procurement_id' => $procurement->id,
            'produk_id' => $this->product->id,
            'qty_s' => 5, 'qty_m' => 10, 'qty_l' => 0, 'qty_xl' => 15, 'total_qty' => 30,
        ]);

        $poUrl = route('v1.admin.stock-procurements.po', $procurement);
        $previewUrl = route('v1.admin.stock-procurements.po', ['stockProcurement' => $procurement, 'preview' => 1]);
        $pdf = $this->get($poUrl);
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="purchase-order-'.$procurement->id.'.pdf"');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $preview = $this->get($previewUrl);
        $preview->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="purchase-order-'.$procurement->id.'.pdf"');
        $this->assertStringStartsWith('%PDF-', $preview->getContent());

        $statusUrl = route('v1.admin.stock-procurements.status', $procurement);
        $applyUrl = route('v1.admin.stock-procurements.apply-stock', $procurement);
        $this->authenticate($this->cashier)->get($poUrl)->assertForbidden();
        $this->get($previewUrl)->assertForbidden();
        $this->postJson($statusUrl, ['status' => 'arrived'])->assertForbidden();
        $this->postJson($applyUrl)->assertForbidden();
        $this->assertSame('pending', $procurement->fresh()->status);

        $this->authenticate($this->gudang)->postJson($applyUrl)->assertUnprocessable();
        foreach (['approved', 'in_delivery', 'arrived'] as $stage) {
            $this->postJson($statusUrl, ['status' => $stage])->assertOk();
            $this->assertSame($stage, $procurement->fresh()->status);
        }
        $this->postJson($statusUrl, ['status' => 'pending'])->assertUnprocessable();
        $this->postJson($statusUrl, ['status' => 'stock_applied'])->assertUnprocessable();
        $this->assertDatabaseCount('stock_movements', 0);

        $this->postJson($applyUrl)->assertOk()->assertJsonPath('redirect', '/admin/stock-procurements');
        $this->postJson($applyUrl)->assertOk();
        $this->postJson($statusUrl, ['status' => 'arrived'])->assertUnprocessable();
        $this->assertDatabaseHas('stock_procurements', [
            'id' => $procurement->id, 'status' => 'stock_applied', 'applied_by' => $this->gudang->id,
        ]);
        $this->assertSame(40, $this->product->fresh()->stok);
        $this->assertSame(15, $this->product->warehouseStocks()->where('ukuran', 'S')->value('stok'));
        $this->assertSame(25, $this->product->warehouseStocks()->where('ukuran', 'XL')->value('stok'));
        $this->assertDatabaseCount('stock_movements', 3);
        $this->assertDatabaseHas('stock_movements', [
            'produk_id' => $this->product->id, 'ukuran' => 'S', 'movement_type' => 'procurement_applied',
            'qty_change' => 5, 'system_stock_before' => 10, 'system_stock_after' => 10,
            'warehouse_stock_before' => 10, 'warehouse_stock_after' => 15,
        ]);

        $this->postJson(route('v1.admin.stock-opname.adjust'), [
            'produk_id' => $this->product->id, 'ukuran' => 'S',
        ])->assertOk();
        $this->assertSame(15, $this->product->fresh()->stockForSize('S'));
        $this->assertSame(45, $this->product->fresh()->stok);
        $this->assertSame(15, $this->product->warehouseStocks()->where('ukuran', 'S')->value('stok'));
    }

    #[Test]
    public function empty_invalid_and_inactive_procurement_items_are_rejected()
    {
        $this->authenticate($this->gudang);
        $store = route('v1.admin.stock-procurements.store');
        $this->postJson($store, ['items' => [$this->product->id => ['qty_m' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson($store, ['items' => ['123x' => ['qty_m' => 2]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->product->update(['is_active' => false]);
        $this->postJson($store, ['items' => [$this->product->id => ['qty_m' => 2]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertDatabaseCount('stock_procurements', 0);
    }

    #[Test]
    public function stock_opname_aligns_system_stock_to_warehouse_stock()
    {
        $this->authenticate($this->gudang);

        // Set discrepancy manually in database
        // Warehouse S stock is 10, but System S stock is 15
        ProductSizeStock::where('produk_id', $this->product->id)->where('ukuran', 'S')->update(['stok' => 15]);

        $response = $this->postJson(route('v1.admin.stock-opname.adjust'), [
            'produk_id' => $this->product->id,
            'ukuran' => 'S',
            'note' => 'Opname penyesuaian selisih S',
        ]);

        $response->assertOk()->assertJsonPath('redirect', '/admin/stock-opname');

        // Verify system stock has been set to warehouse stock (which was 10)
        $this->assertEquals(10, ProductSizeStock::where('produk_id', $this->product->id)->where('ukuran', 'S')->first()->stok);

        // Global stock should update
        $this->assertEquals(40, $this->product->fresh()->stok);

        // Verify opname and movement logs are recorded
        $this->assertDatabaseHas('stock_opnames', [
            'produk_id' => $this->product->id,
            'ukuran' => 'S',
            'system_stock_before' => 15,
            'warehouse_stock_before' => 10,
            'system_stock_after' => 10,
            'difference' => -5,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'produk_id' => $this->product->id,
            'ukuran' => 'S',
            'movement_type' => 'stock_opname',
            'qty_change' => -5,
        ]);
    }

    #[Test]
    public function bulk_stock_opname_adjusts_only_discrepancies_for_active_products()
    {
        $this->product->sizeStocks()->where('ukuran', 'S')->update(['stok' => 15]);
        $this->product->sizeStocks()->where('ukuran', 'M')->update(['stok' => 8, 'reserved_qty' => 2]);
        $this->product->warehouseStocks()->where('ukuran', 'M')->update(['stok' => 14]);

        $secondProduct = Produk::create(['nama_produk' => 'Test Batik Lain']);
        $secondProduct->warehouseStocks()->create(['ukuran' => 'XL', 'stok' => 6]);
        $archived = Produk::create(['nama_produk' => 'Test Batik Arsip', 'is_active' => false]);
        $archived->warehouseStocks()->create(['ukuran' => 'L', 'stok' => 5]);

        $adjustAll = route('v1.admin.stock-opname.adjust-all');
        $index = route('v1.admin.stock-opname.index');
        $this->authenticate($this->cashier)->postJson($adjustAll)->assertForbidden();
        $this->assertDatabaseCount('stock_opnames', 0);

        $this->authenticate($this->gudang)->getJson($index)->assertOk()->assertJsonPath('data.hasAdjustments', true);
        $this->postJson($adjustAll)->assertOk()
            ->assertJsonPath('redirect', '/admin/stock-opname')
            ->assertJsonPath('flash.success', 'Stok sistem untuk 3 varian produk berhasil disesuaikan.');
        $this->assertSame(10, $this->product->fresh()->stockForSize('S'));
        $this->assertDatabaseHas('product_size_stocks', [
            'produk_id' => $this->product->id, 'ukuran' => 'M', 'stok' => 12, 'reserved_qty' => 2,
        ]);
        $this->assertSame(14, $this->product->warehouseStocks()->where('ukuran', 'M')->value('stok'));
        $this->assertSame(6, $secondProduct->fresh()->stockForSize('XL'));
        $this->assertDatabaseMissing('product_size_stocks', ['produk_id' => $archived->id]);
        $this->getJson($index)->assertOk()->assertJsonPath('data.hasAdjustments', false);

        $this->authenticate($this->owner)->postJson($adjustAll)->assertOk()
            ->assertJsonPath('flash.success', 'Semua stok sistem sudah sesuai.');
        $this->assertDatabaseCount('stock_opnames', 3);
        $this->assertDatabaseCount('stock_movements', 3);
    }

    #[Test]
    public function procurement_and_opname_track_same_size_separately_by_sleeve()
    {
        $store = route('v1.admin.stock-procurements.store');
        $variant = ['produk_id' => $this->product->id, 'ukuran' => 'M', 'jenis_lengan' => 'panjang'];
        ProductSizeStock::create($variant + ['stok' => 4, 'reserved_qty' => 1]);
        WarehouseStock::create($variant + ['stok' => 5]);
        $this->authenticate($this->gudang)->postJson($store, [
            'items' => [$this->product->id => ['qty_m' => 2]],
        ])->assertUnprocessable();
        $this->assertDatabaseCount('stock_procurements', 0);

        $this->postJson($store, ['items' => [$this->product->id => [
            'pendek' => ['qty_m' => 2], 'panjang' => ['qty_m' => 7],
        ]]])->assertOk();
        $procurement = StockProcurement::sole();
        $this->assertSame(9, $procurement->total_qty);
        $this->assertDatabaseHas('stock_procurement_items', ['jenis_lengan' => 'panjang', 'qty_m' => 7]);
        $this->postJson(route('v1.admin.stock-procurements.status', $procurement), ['status' => 'arrived'])->assertOk();
        $this->postJson(route('v1.admin.stock-procurements.apply-stock', $procurement))->assertOk();
        $this->assertDatabaseHas('warehouse_stocks', $variant + ['stok' => 12]);
        $this->assertDatabaseHas('product_size_stocks', $variant + ['stok' => 4, 'reserved_qty' => 1]);

        $this->postJson(route('v1.admin.stock-opname.adjust-all'))->assertOk();
        $this->assertSame(12, $this->product->fresh()->stockForSize('M', 'pendek'));
        $this->assertSame(11, $this->product->fresh()->stockForSize('M', 'panjang'));
        $this->assertDatabaseHas('stock_opnames', $variant + ['difference' => 7]);
    }

    private function authenticate(User $user): self
    {
        return $this->withToken($user->createToken('supply-chain-test', ['motifnesia:v1'])->plainTextToken);
    }
}
