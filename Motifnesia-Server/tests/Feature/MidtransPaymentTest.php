<?php

namespace Tests\Feature;

use App\Models\MetodePembayaran;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Produk;
use App\Models\ProductSizeStock;
use App\Models\ShoppingCard;
use App\Models\User;
use App\Models\WarehouseStock;
use Database\Seeders\DeliveryStatusSeeder;
use Database\Seeders\MetodePembayaranSeeder;
use Database\Seeders\MetodePengirimanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    private const NOTIFICATION = '/api/v1/payments/midtrans/notification';
    private const START = '/api/v1/payment/midtrans/start';
    private const CHECK_STATUS = '/api/v1/payment/midtrans/status';
    private const SERVER_KEY = 'fake-api-credential';
    private const SIGNATURE_SECRET = 'fake-notification-credential';
    private const CLIENT_KEY = 'fake-public-client-key';
    private const SNAP_TOKEN = 'fake-snap-token';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-04 09:00:00', 'Asia/Jakarta'));
        config([
            'motifnesia.workflow_store' => 'array',
            'services.midtrans.server_key' => self::SERVER_KEY,
            'services.midtrans.client_key' => self::CLIENT_KEY,
            'services.midtrans.signature_secret_key' => self::SIGNATURE_SECRET,
            'services.midtrans.notification_url' => null,
        ]);
        Http::preventStrayRequests();
        $this->seed([DeliveryStatusSeeder::class, MetodePembayaranSeeder::class, MetodePengirimanSeeder::class]);
    }

    public static function channels(): array
    {
        return [
            'Mandiri Bill Payment' => [MetodePembayaran::MIDTRANS_MANDIRI, 'echannel'],
            'QRIS' => [MetodePembayaran::MIDTRANS_QRIS, 'qris'],
        ];
    }

    #[DataProvider('channels')]
    public function test_checkout_starts_snap_with_selected_channel_and_confirms_payment_once(string $channel, string $paymentType): void
    {
        $order = $this->checkout($channel);
        $ownerToken = $order->user->createToken('checkout-test', ['motifnesia:v1'])->plainTextToken;
        $input = ['order_id' => $order->id];
        $notificationUrl = 'https://sandbox.example.test'.self::NOTIFICATION;
        config(['services.midtrans.notification_url' => $notificationUrl]);

        // Failed or delayed browser events are resolved from Midtrans' own status.
        $pending = $this->transaction($order, $paymentType, 'pending');
        $settled = $this->transaction($order, $paymentType, 'settlement');
        Http::fake([
            self::SNAP_URL => Http::response(['token' => self::SNAP_TOKEN], 201),
            $this->statusUrl($order) => Http::sequence()
                ->push($pending)
                ->push([...$settled, 'gross_amount' => '100.00'])
                ->push($settled),
        ]);
        Http::assertNothingSent();

        $finance = User::factory()->create(['role' => 'admin', 'admin_role' => 'finance']);
        $cashier = User::factory()->create(['role' => 'admin', 'admin_role' => 'kasir']);
        $warehouse = User::factory()->create(['role' => 'admin', 'admin_role' => 'gudang']);
        $warehouseToken = $warehouse->createToken('warehouse-test', ['motifnesia:v1'])->plainTextToken;
        $ordersPath = '/api/v1/admin/order-status/'.$order->id;
        $financeToken = $finance->createToken('finance-test', ['motifnesia:v1'])->plainTextToken;
        $cashierToken = $cashier->createToken('cashier-test', ['motifnesia:v1'])->plainTextToken;
        $this->withToken($financeToken)->postJson($ordersPath.'/payment', ['payment_status' => 'verified'])->assertUnprocessable();
        $this->withToken($cashierToken)->postJson($ordersPath.'/update', ['delivery_status_id' => 3])->assertForbidden();
        $this->withToken($warehouseToken)->postJson($ordersPath.'/update', ['delivery_status_id' => 3])->assertUnprocessable();
        $this->withToken($this->customerToken())->postJson(self::START, $input)->assertNotFound();
        $this->postJson(self::CHECK_STATUS, $input)->assertNotFound();

        $this->withToken($ownerToken)->postJson(self::START, $input)->assertOk()->assertJsonPath('snap_token', self::SNAP_TOKEN);
        $this->postJson(self::START, $input)->assertOk()->assertJsonPath('snap_token', self::SNAP_TOKEN);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === self::SNAP_URL
            && $request->hasHeader('Authorization', 'Basic '.base64_encode(self::SERVER_KEY.':'))
            && $request->hasHeader('X-Override-Notification', $notificationUrl)
            && $request['transaction_details'] === ['order_id' => $order->order_number, 'gross_amount' => (int) $order->total_bayar]
            && $request['enabled_payments'] === [$channel]
            && $request['expiry'] === ['start_time' => '2026-12-04 09:00:00 +0700', 'unit' => 'minutes', 'duration' => 1439]);
        $this->assertNotSame(self::SNAP_TOKEN, $order->fresh()->getRawOriginal('midtrans_snap_token'));
        $this->getJson('/api/v1/payment?order='.$order->id)->assertOk()
            ->assertJsonPath('data.midtrans.clientKey', self::CLIENT_KEY)
            ->assertDontSee(self::SERVER_KEY)->assertDontSee(self::SIGNATURE_SECRET)->assertDontSee(self::SNAP_TOKEN);

        $notification = $this->notification($settled);
        $this->withoutHeader('Authorization')->postJson(self::NOTIFICATION, $this->notification($settled, self::SERVER_KEY))
            ->assertForbidden();
        Http::assertSentCount(1);
        $this->postJson(self::NOTIFICATION, $notification)->assertOk();
        $this->assertSame(Order::PAYMENT_PENDING, $order->fresh()->payment_status);
        $this->assertDatabaseMissing('notifications', ['user_id' => $order->user_id, 'title' => 'Pembayaran berhasil']);
        $this->postJson(self::NOTIFICATION, $notification)->assertServiceUnavailable();
        $this->assertSame(Order::PAYMENT_PENDING, $order->fresh()->payment_status);

        $this->postJson(self::NOTIFICATION, $notification)->assertOk();
        $this->postJson(self::NOTIFICATION, $notification)->assertOk();
        $this->postJson(self::NOTIFICATION, $this->notification($pending))->assertOk();
        Http::assertSentCount(4);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'payment_status' => 'verified', 'delivery_status_id' => 2,
            'inventory_status' => Order::INVENTORY_RESERVED, 'payment_number' => $settled['transaction_id'],
        ]);
        $this->assertSame(3, ProductSizeStock::sole()->stok);
        $this->assertSame(2, ProductSizeStock::sole()->reserved_qty);
        $this->assertSame(1, OrderStatusHistory::where('order_id', $order->id)->where('delivery_status_id', 2)->count());
        $this->assertDatabaseHas('notifications', ['user_id' => $order->user_id, 'title' => 'Pembayaran berhasil']);
        $successNotification = Notification::where('user_id', $order->user_id)->where('title', 'Pembayaran berhasil')->sole();
        $this->assertStringEndsWith('/payment?order='.$order->id, $successNotification->link);

        $this->withToken($financeToken)->postJson($ordersPath.'/payment', ['payment_status' => 'rejected'])->assertUnprocessable();
        $this->withToken($cashierToken)->postJson($ordersPath.'/update', ['delivery_status_id' => 3])->assertForbidden();
        $this->withToken($warehouseToken)->postJson($ordersPath.'/update', ['delivery_status_id' => 3])->assertOk();
    }

    public function test_started_payment_is_reconciled_before_release_and_late_settlement_needs_review(): void
    {
        $order = $this->checkout(MetodePembayaran::MIDTRANS_QRIS);
        Http::fake([
            self::SNAP_URL => Http::response(['token' => self::SNAP_TOKEN], 201),
            $this->statusUrl($order) => Http::sequence()
                ->push(['status_code' => '503'], 503)
                ->push($this->transaction($order, 'qris', 'pending'))
                ->push($this->transaction($order, 'qris', 'expire'))
                ->push($this->transaction($order, 'qris', 'settlement', '2026-12-05 08:59:05')),
        ]);
        $this->postJson(self::START, ['order_id' => $order->id])->assertOk();
        Http::assertSent(fn (Request $request) => $request->url() === self::SNAP_URL
            && ! $request->hasHeader('X-Override-Notification'));

        $this->travelTo($order->payment_deadline_at);
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertSame(3, ProductSizeStock::sole()->stok);
        $this->assertSame(Order::PAYMENT_PENDING, $order->fresh()->payment_status);

        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertSame(5, ProductSizeStock::sole()->stok);
        $this->assertSame(0, ProductSizeStock::sole()->reserved_qty);
        $this->assertSame('expired', $order->fresh()->payment_status);

        $this->postJson(self::NOTIFICATION, $this->notification($this->transaction($order, 'qris', 'settlement')))->assertOk();
        $this->assertDatabaseHas('orders', [
            'id' => $order->id, 'payment_status' => Order::PAYMENT_REVIEW, 'delivery_status_id' => 1,
            'inventory_status' => Order::INVENTORY_RELEASED,
        ]);
        $this->assertSame(5, ProductSizeStock::sole()->stok);
        $this->assertDatabaseHas('notifications', ['user_id' => $order->user_id, 'title' => 'Pembayaran sedang ditinjau']);
    }

    public function test_missing_sandbox_keys_and_proof_upload_cannot_pay_a_midtrans_order(): void
    {
        $order = $this->checkout(MetodePembayaran::MIDTRANS_MANDIRI);
        config(['services.midtrans.server_key' => null]);
        $this->getJson('/api/v1/payment?order='.$order->id)->assertOk()->assertJsonPath('data.midtrans.clientKey', null);
        $this->postJson(self::START, ['order_id' => $order->id])->assertServiceUnavailable();
        Storage::fake('local');
        $this->post('/api/v1/payment/store', [
            'payment_number' => '0123456789',
            'payment_proof' => UploadedFile::fake()->image('proof.png'),
        ])->assertUnprocessable();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(Order::PAYMENT_PENDING, $order->fresh()->payment_status);
    }

    private function checkout(string $channel): Order
    {
        $product = Produk::create(['nama_produk' => 'Batik Sandbox', 'harga' => 120000, 'kategori' => 'Pria', 'is_active' => true]);
        $stock = ['produk_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'stok' => 5];
        ProductSizeStock::create($stock);
        WarehouseStock::create($stock);
        $this->withToken($this->customerToken())->postJson('/api/v1/cart/add', [
            'product_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'qty' => 2,
        ])->assertOk();
        $this->postJson('/api/v1/cart/checkout', ['selected_items' => [ShoppingCard::sole()->id]])->assertOk();
        $this->getJson('/api/v1/checkout/midtrans')->assertOk()
            ->assertJsonPath('data.metodePembayaran.items.0.fields.nama_pembayaran', 'Mandiri Bill Payment')
            ->assertJsonPath('data.metodePembayaran.items.1.fields.nama_pembayaran', 'QRIS')
            ->assertJsonCount(2, 'data.metodePembayaran.items');

        $form = ['alamat' => 'Jalan Batik Nomor 10', 'metode_pengiriman_id' => 1];
        $this->postJson('/api/v1/checkout/midtrans', $form + [
            'metode_pembayaran_id' => MetodePembayaran::forCheckout(false)->firstOrFail()->id,
        ])->assertUnprocessable();
        $result = $this->postJson('/api/v1/checkout/midtrans', $form + [
            'metode_pembayaran_id' => MetodePembayaran::where('midtrans_channel', $channel)->sole()->id,
        ])->assertOk();
        $order = Order::findOrFail($result->json('order_id'));
        $this->assertSame($channel, $order->midtrans_channel);
        $this->assertNull($order->midtrans_snap_token);

        return $order;
    }

    private function customerToken(): string
    {
        return User::factory()->create(['role' => 'customer', 'account_status' => 'active'])
            ->createToken('customer-test', ['motifnesia:v1'])->plainTextToken;
    }

    private function statusUrl(Order $order): string
    {
        return 'https://api.sandbox.midtrans.com/v2/'.$order->order_number.'/status';
    }

    private function transaction(Order $order, string $type, string $status, string $settledAt = '2026-12-04 09:00:00'): array
    {
        return [
            'order_id' => $order->order_number, 'gross_amount' => $order->total_bayar, 'currency' => 'IDR',
            'status_code' => $status === 'settlement' ? '200' : '201',
            'transaction_id' => 'fixture-transaction', 'payment_type' => $type, 'transaction_status' => $status,
            'settlement_time' => $settledAt, 'fraud_status' => 'accept',
        ];
    }

    private function notification(array $transaction, string $secret = self::SIGNATURE_SECRET): array
    {
        return $transaction + [
            'signature_key' => hash('sha512', $transaction['order_id'].$transaction['status_code'].$transaction['gross_amount'].$secret),
        ];
    }
}
