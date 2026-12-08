<?php

namespace Tests\Feature;

use App\Models\MetodePembayaran;
use App\Models\Notification;
use App\Models\Order;
use App\Models\ProductReturn;
use App\Models\Produk;
use App\Models\StockProcurement;
use App\Models\User;
use Database\Seeders\DeliveryStatusSeeder;
use Database\Seeders\MetodePembayaranSeeder;
use Database\Seeders\MetodePengirimanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([DeliveryStatusSeeder::class, MetodePembayaranSeeder::class, MetodePengirimanSeeder::class]);
    }

    public function test_sales_and_csv_use_wib_payment_date_and_include_refunds_from_other_order_periods(): void
    {
        $customer = User::factory()->create();
        $finance = $this->admin('finance');
        $kasir = $this->admin('kasir');
        $paid = $this->order($customer, 'ORD-LUNAS', 'verified', [
            'created_at' => '2026-12-07 12:00:00', 'paid_at' => '2026-12-07 17:02:00',
        ]);
        $prior = $this->order($customer, 'ORD-LAMA', 'verified', ['paid_at' => '2026-12-07 16:59:00']);
        $this->order($customer, 'ORD-PENDING', 'pending', ['created_at' => '2026-12-08 12:00:00']);
        $this->order($customer, 'ORD-TANPA-TANGGAL', 'verified');
        $this->order($customer, 'ORD-VERIFIKASI-LAMA', 'verified', ['payment_verified_at' => '2026-12-08 05:00:00']);
        $product = $this->product();

        $refundedItem = $prior->orderItems()->create([
            'produk_id' => $product->id, 'nama_produk' => $product->nama_produk, 'ukuran' => 'M', 'jenis_lengan' => 'pendek',
            'harga' => 75000, 'qty' => 1, 'subtotal' => 75000,
        ]);
        ProductReturn::create([
            'user_id' => $customer->id, 'order_id' => $prior->id, 'order_item_id' => $refundedItem->id, 'produk_id' => $product->id,
            'reason' => 'Barang rusak/cacat', 'status' => 'Selesai', 'action_type' => 'Refund', 'refund_amount' => 75000,
            'refund_status' => 'Selesai', 'refunded_at' => '2026-12-08', 'return_stage' => ProductReturn::REFUNDED,
        ]);
        $path = '/api/v1/admin/sales-report';
        $range = '?period=custom&from=2026-12-08&to=2026-12-08';
        $this->as($kasir)->getJson($path.$range)->assertForbidden();
        $this->as($finance)->getJson($path.'?period=custom&from=2026-12-09&to=2026-12-08')->assertUnprocessable();
        $report = $this->getJson($path.$range)->assertOk()
            ->assertJsonPath('data.totalOrders', 2)->assertJsonPath('data.totalRevenue', 200000)
            ->assertJsonPath('data.totalRefund', 75000)->assertJsonPath('data.netCash', 125000)
            ->assertJsonPath('data.undatedPaidOrders', 1)->assertJsonPath('data.chartData.0.total', 200000)
            ->assertJsonPath('data.orders.items.1.fields.id', $paid->id)
            ->assertJsonPath('data.refunds.items.0.fields.order.fields.order_number', 'ORD-LAMA');
        $this->assertNotContains('ORD-LAMA', array_column(array_column($report->json('data.orders.items'), 'fields'), 'order_number'));

        $csv = $this->get($path.'/export'.$range)->assertOk()->streamedContent();
        $this->assertStringContainsString('"2026-12-08 00:02:00",ORD-LUNAS', $csv);
        $this->assertStringContainsString('Refund,2026-12-08,ORD-LAMA', $csv);
        $this->assertStringNotContainsString('ORD-PENDING', $csv);
        $this->assertStringNotContainsString('ORD-TANPA-TANGGAL', $csv);
    }

    public function test_admin_notification_reads_and_deletes_are_isolated_by_account(): void
    {
        $customer = User::factory()->create();
        $gudang = $this->admin('gudang');
        $kasir = $this->admin('kasir');
        $finance = $this->admin('finance');
        $owner = $this->admin('owner');
        $otherFinance = $this->admin('finance');
        $order = $this->order($customer, 'ORD-UJI-NOTIF', 'pending');
        $order->update(['payment_status' => 'verified', 'paid_at' => now()]);
        $notices = Notification::where('title', 'Pembayaran pesanan berhasil')->get()->keyBy('user_id');
        $this->assertEqualsCanonicalizing(
            [$gudang->id, $kasir->id, $finance->id, $owner->id, $otherFinance->id],
            $notices->keys()->all(),
        );
        $order->update(['payment_status' => 'verified']);
        $this->assertSame(5, Notification::where('title', 'Pembayaran pesanan berhasil')->count());

        $path = '/api/v1/admin/notifications';
        $this->as($finance)->getJson($path)->assertOk()->assertJsonPath('viewer.unread_notifications', 1)
            ->assertJsonPath('data.totalCount', 1);
        $this->postJson($path.'/'.$notices[$otherFinance->id]->id.'/toggle-read')->assertNotFound();
        $this->deleteJson($path.'/'.Notification::where('user_id', $customer->id)->firstOrFail()->id)->assertNotFound();
        $this->postJson($path.'/mark-all-read')->assertOk();
        $this->postJson($path.'/clear-read')->assertOk();
        $this->assertDatabaseMissing('notifications', ['user_id' => $finance->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $otherFinance->id, 'is_read' => false]);
        $this->assertDatabaseHas('notifications', ['user_id' => $customer->id, 'is_read' => false]);
    }

    public function test_warehouse_report_uses_physical_movements_and_optional_recorded_costs(): void
    {
        $gudang = $this->admin('gudang');
        $product = $this->product();
        $this->as($gudang)->postJson('/api/v1/admin/stock-procurements', [
            'items' => [$product->id => ['pendek' => ['qty_m' => 5, 'unit_cost' => '75000.50']]],
        ])->assertOk();
        $po = StockProcurement::firstOrFail();
        $this->assertSame('75000.50', $po->items()->sole()->unit_cost);
        $po->update(['status' => StockProcurement::STATUS_ARRIVED]);
        $this->postJson('/api/v1/admin/stock-procurements/'.$po->id.'/apply-stock')->assertOk();

        $reports = '/api/v1/admin/warehouse-reports';
        $this->getJson($reports.'?tab=unknown')->assertUnprocessable();
        $this->getJson($reports.'?tab=procurements')->assertOk()
            ->assertJsonPath('data.procurements.items.0.fields.items.items.0.fields.total_qty', 5)
            ->assertJsonPath('data.receipts.items.'.$po->id.':'.$product->id.':pendek', 5);
        $this->getJson($reports.'?product_id='.$product->id.'&low_only=1')->assertOk()
            ->assertJsonPath('data.balanceSummary.Stok fisik', 5)
            ->assertJsonPath('data.balanceSummary.Stok tersedia', 0)
            ->assertJsonPath('data.balanceSummary.Varian stok rendah', 1)
            ->assertJsonPath('data.movementSummary.Fisik masuk', 5);
        $this->as($this->admin('finance'))->getJson($reports)->assertForbidden();
    }

    private function product(): Produk
    {
        return Produk::create(['nama_produk' => 'Batik Uji', 'harga' => 100000, 'kategori' => 'Pria', 'is_active' => true]);
    }

    private function order(User $customer, string $number, string $status, array $data = []): Order
    {
        return Order::forceCreate([
            'user_id' => $customer->id, 'order_number' => $number, 'alamat' => 'Alamat Uji', 'metode_pengiriman_id' => 1,
            'metode_pembayaran_id' => MetodePembayaran::min('id'), 'delivery_status_id' => 1, 'total_ongkir' => 0,
            'total_bayar' => 100000, 'payment_status' => $status,
        ] + $data);
    }

    private function admin(string $role): User
    {
        return User::factory()->create(['role' => 'admin', 'admin_role' => $role]);
    }

    private function as(User $user): self
    {
        return $this->withToken($user->createToken('report-test', ['motifnesia:v1'])->plainTextToken);
    }
}
