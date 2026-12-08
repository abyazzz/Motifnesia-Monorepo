<?php

namespace Tests\Feature;

use App\Models\MembershipReward;
use App\Models\MetodePembayaran;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductReturn;
use App\Models\Produk;
use App\Models\User;
use App\Services\ProductService;
use Database\Seeders\DeliveryStatusSeeder;
use Database\Seeders\MetodePembayaranSeeder;
use Database\Seeders\MetodePengirimanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReturnWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([DeliveryStatusSeeder::class, MetodePembayaranSeeder::class, MetodePengirimanSeeder::class]);
    }

    public function test_same_variant_return_validates_evidence_and_releases_reserved_stock_on_failed_inspection(): void
    {
        $item = $this->purchasedItem($this->product('Batik Uji', 50000, 5));
        $buyer = $item->order->user;
        $kasir = $this->admin('kasir');
        $gudang = $this->admin('gudang');

        $base = ['order_item_id' => $item->id, 'reason' => 'Ukuran tidak sesuai'];
        $this->as($buyer)->post('/api/v1/returns', $base)->assertUnprocessable();
        $this->as($buyer)->post('/api/v1/returns', $base + ['photos' => $this->photos(4)])->assertUnprocessable();
        $this->as(User::factory()->create())->post('/api/v1/returns', $base + ['photos' => $this->photos(1)])->assertForbidden();
        $item->order->update(['customer_confirmed_at' => now()->subDays(3)->subMinute()]);
        $this->as($buyer)->post('/api/v1/returns', $base + ['photos' => $this->photos(1)])->assertUnprocessable();
        $item->order->update(['customer_confirmed_at' => now()]);
        $return = $this->submit($item, 3);
        $this->assertNull($return->action_type);
        $this->assertCount(3, $return->photos);
        $proof = '/api/v1/returns/'.$return->id.'/proof/return/'.$return->photos->last()->id;
        $this->as($buyer)->get($proof)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->as(User::factory()->create())->get($proof)->assertForbidden();

        $this->as($buyer)->post('/api/v1/returns', $base + ['photos' => $this->photos(1)])->assertUnprocessable();
        $this->as($buyer)->post('/api/v1/returns/'.$return->id.'/courier-proof', ['courier_photo' => $this->photos(1)[0]])->assertUnprocessable();
        $this->as($gudang)->postJson($this->reviewUrl($return), ['decision' => 'approve'])->assertForbidden();
        $this->as($kasir)->postJson($this->reviewUrl($return), ['decision' => 'offer'])->assertUnprocessable();
        $this->as($kasir)->postJson($this->reviewUrl($return), ['decision' => 'approve'])->assertOk();
        $this->as($kasir)->postJson($this->reviewUrl($return), ['decision' => 'approve'])->assertUnprocessable();
        $this->assertStock($item->produk, 3, 5, 2);

        $this->courier($return, $buyer);
        $this->as($gudang)->postJson('/api/v1/admin/return-inspections/'.$return->id.'/dispatch', ['replacement_carrier' => 'Ekspedisi Uji'])->assertUnprocessable();
        $this->inspect($return, $gudang, 'reject', 1)->assertOk();
        $this->assertSame(ProductReturn::REJECTED, $return->fresh()->return_stage);
        $this->assertStock($item->produk, 5, 5, 0);
        $this->assertDatabaseHas('stock_movements', ['reference_type' => ProductReturn::class, 'reference_id' => $return->id, 'movement_type' => 'return_released']);
        $this->assertDatabaseMissing('stock_movements', ['reference_id' => $return->id, 'movement_type' => 'return_restocked']);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $kasir->id, 'link' => '/admin/returns',
            'message' => 'Paket retur sudah diterima dan diperiksa Gudang. Ditolak',
        ]);
        $this->getJson('/api/v1/admin/warehouse-reports')->assertOk()
            ->assertJsonPath('data.inspections.items.0.fields.received_qty', 1)
            ->assertJsonPath('data.inspections.items.0.fields.restocked', false);
    }

    public function test_customer_selects_a_same_price_product_and_warehouse_dispatches_it_exactly_once(): void
    {
        $item = $this->purchasedItem($this->product('Varian habis', 50000, 0));
        $alternative = $this->product('Pengganti setara', 50000, 5);
        $moreExpensive = $this->product('Harga berbeda', 51000, 5);
        $return = $this->submit($item);
        $buyer = $item->order->user;
        $gudang = $this->admin('gudang');
        $kasir = $this->admin('kasir');
        $this->as($kasir)->postJson($this->reviewUrl($return), ['decision' => 'approve'])->assertOk()
            ->assertJsonPath('flash.success', 'Retur disetujui. Pelanggan dapat memilih penukaran produk seharga atau refund di Retur Saya.');
        $this->assertSame(ProductReturn::CHOICE, $return->fresh()->return_stage);
        $this->assertStock($item->produk, 0, 0, 0);
        $this->as($buyer)->getJson('/api/v1/returns')->assertOk()
            ->assertJsonPath('data.returns.items.0.fields.return_stage', ProductReturn::CHOICE);
        $detail = '/api/v1/returns/'.$return->id;
        $this->as(User::factory()->create())->getJson($detail)->assertNotFound();
        $this->as($buyer)->getJson($detail)->assertOk()
            ->assertJsonPath('data.return.fields.return_stage', ProductReturn::CHOICE)
            ->assertJsonPath('data.alternatives.items.0.fields.produk_id', $alternative->id);


        $selection = '/api/v1/returns/'.$return->id.'/resolution';
        $this->as($buyer)->postJson($selection, ['decision' => 'exchange', 'variant_id' => $moreExpensive->sizeStocks()->where('stok', '>', 0)->value('id')])->assertUnprocessable();
        $this->as($buyer)->postJson($selection, ['decision' => 'exchange', 'variant_id' => $alternative->sizeStocks()->where('stok', '>', 0)->value('id')])->assertOk();
        $this->assertStock($alternative, 3, 5, 2);
        $this->assertSame($alternative->id, $return->fresh()->replacement_product_id);
        $this->courier($return, $buyer);
        $this->inspect($return, $gudang, 'accept', 1)->assertUnprocessable();
        $this->inspect($return, $gudang, 'restock', 2)->assertOk();
        $this->assertStock($item->produk, 2, 2, 0);

        $dispatch = '/api/v1/admin/return-inspections/'.$return->id.'/dispatch';
        $data = ['replacement_carrier' => 'Ekspedisi Uji', 'replacement_tracking_number' => 'RETUR-UJI'];
        $this->as($kasir)->postJson($dispatch, $data)->assertForbidden();
        $this->as($gudang)->getJson('/api/v1/admin/return-inspections')->assertOk()
            ->assertJsonPath('data.recipients.items.'.$return->id.'.address', 'Jalan Uji');
        $this->as($gudang)->postJson($dispatch, $data)->assertOk();
        $this->as($gudang)->postJson($dispatch, $data)->assertUnprocessable();
        $this->assertSame(ProductReturn::EXCHANGED, $return->fresh()->return_stage);
        $this->assertStock($alternative, 3, 3, 0);
        $this->assertStock($moreExpensive, 5, 5, 0);
    }

    public function test_refund_fallback_waits_for_inspection_and_preserves_private_transfer_evidence(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 00:30', 'Asia/Jakarta'));
        $item = $this->purchasedItem($this->product('Varian habis', 50000, 0));
        $buyer = $item->order->user;
        $buyer->update(['reward_points' => 2]);
        $voucher = $buyer->rewardRedemptions()->create([
            'reward_id' => MembershipReward::firstOrFail()->id, 'voucher_code' => 'VOUCHER-UJI',
            'points_used' => 100, 'status' => 'used', 'used_at' => now()->subDay(), 'expires_at' => now()->subHour(),
        ]);
        $item->order->update(['membership_redemption_id' => $voucher->id]);
        $buyer->pointTransactions()->create(['order_id' => $item->order_id, 'type' => 'earn', 'points' => 9]);
        $return = $this->submit($item);
        $kasir = $this->admin('kasir');
        $gudang = $this->admin('gudang');
        $finance = $this->admin('finance');
        $this->as($kasir)->postJson($this->reviewUrl($return), ['decision' => 'offer'])->assertOk();
        $this->as($buyer)->postJson('/api/v1/returns/'.$return->id.'/resolution', ['decision' => 'exchange'])->assertOk();
        $this->assertSame('Refund', $return->fresh()->action_type);
        $this->assertSame('90000.00', $return->fresh()->refund_amount);

        $refund = '/api/v1/admin/refunds/'.$return->id;
        $data = fn () => ['refund_proof' => $this->photos(1)[0], 'refund_reference' => 'TF-UJI', 'refunded_at' => today('Asia/Jakarta')->toDateString()];
        $this->as($finance)->post($refund, $data())->assertUnprocessable();
        $this->courier($return, $buyer);
        $this->inspect($return, $gudang, 'accept', 2)->assertOk();
        $this->as($kasir)->post($refund, $data())->assertForbidden();
        $this->as($finance)->post($refund, $data())->assertOk();
        $this->as($finance)->post($refund, $data())->assertUnprocessable();
        $this->assertSame(ProductReturn::REFUNDED, $return->fresh()->return_stage);
        $this->assertSame(0, $buyer->fresh()->reward_points);
        $this->assertSame('active', $voucher->fresh()->status);
        $this->assertTrue($voucher->fresh()->expires_at->isFuture());
        $this->assertDatabaseHas('point_transactions', ['order_id' => $item->order_id, 'type' => 'refund_reversal', 'points' => -2]);
        $this->assertSame(1, $buyer->pointTransactions()->where('type', 'refund_reversal')->count());

        $this->as($buyer)->get('/api/v1/returns/'.$return->id.'/proof/refund')->assertOk();
        $this->as($finance)->get('/api/v1/admin/returns/'.$return->id.'/proof/refund')->assertOk();
        $this->as($kasir)->get('/api/v1/admin/returns/'.$return->id.'/proof/refund')->assertForbidden();
        $this->as($buyer)->getJson('/api/v1/returns')->assertOk()
            ->assertJsonPath('data.returns.items.0.fields.refund_proof', true)
            ->assertDontSee('order-proofs');
        $this->assertDatabaseHas('notifications', ['user_id' => $buyer->id, 'type' => 'return', 'message' => 'Pengembalian dana tercatat. Bukti transfer tersedia di Retur Saya.']);
    }

    private function product(string $name, int $price, int $stock): Produk
    {
        $product = Produk::create(['nama_produk' => $name, 'kategori' => 'Pria', 'harga' => $price, 'is_active' => true]);
        app(ProductService::class)->initializeVariantStocks($product, ['pendek' => ['M' => $stock]]);

        return $product;
    }

    private function purchasedItem(Produk $product): OrderItem
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id, 'order_number' => 'ORD-RETUR-UJI', 'alamat' => 'Jalan Uji',
            'metode_pengiriman_id' => 1, 'metode_pembayaran_id' => MetodePembayaran::query()->min('id'),
            'delivery_status_id' => 5, 'total_ongkir' => 10000, 'total_bayar' => 100000,
            'payment_status' => 'verified', 'paid_at' => now(), 'customer_confirmed_at' => now(),
        ]);

        return $order->orderItems()->create([
            'produk_id' => $product->id, 'nama_produk' => $product->nama_produk, 'ukuran' => 'M',
            'jenis_lengan' => 'pendek', 'qty' => 2, 'harga' => 50000, 'subtotal' => 100000,
        ]);
    }

    private function submit(OrderItem $item, int $count = 1): ProductReturn
    {
        $this->as($item->order->user)->post('/api/v1/returns', [
            'order_item_id' => $item->id, 'reason' => 'Barang rusak/cacat',
            'description' => 'Keterangan uji', 'photos' => $this->photos($count),
        ])->assertOk();

        return $item->productReturns()->firstOrFail();
    }

    private function photos(int $count): array
    {
        return array_map(fn ($index) => UploadedFile::fake()->image('uji-'.$index.'.png'), range(1, $count));
    }

    private function admin(string $role): User
    {
        return User::factory()->create(['role' => 'admin', 'admin_role' => $role]);
    }

    private function as(User $user): static
    {
        return $this->withToken($user->createToken('return-test', ['motifnesia:v1'])->plainTextToken);
    }

    private function reviewUrl(ProductReturn $return): string
    {
        return '/api/v1/admin/returns/'.$return->id.'/update-status';
    }

    private function courier(ProductReturn $return, User $buyer): void
    {
        $this->as($buyer)->post('/api/v1/returns/'.$return->id.'/courier-proof', [
            'courier_photo' => $this->photos(1)[0], 'courier_note' => 'Resi uji',
        ])->assertOk();
    }

    private function inspect(ProductReturn $return, User $operator, string $result, int $received)
    {
        return $this->as($operator)->postJson('/api/v1/admin/return-inspections/'.$return->id.'/inspect', [
            'result' => $result, 'inspection_note' => 'Catatan pemeriksaan uji', 'received_qty' => $received,
        ]);
    }

    private function assertStock(Produk $product, int $system, int $warehouse, int $reserved): void
    {
        $key = ['produk_id' => $product->id, 'ukuran' => 'M', 'jenis_lengan' => 'pendek'];
        $this->assertDatabaseHas('product_size_stocks', $key + ['stok' => $system, 'reserved_qty' => $reserved]);
        $this->assertDatabaseHas('warehouse_stocks', $key + ['stok' => $warehouse]);
    }
}
