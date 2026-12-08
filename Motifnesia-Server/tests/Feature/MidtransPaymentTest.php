<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\MembershipPurchase;
use App\Models\MembershipReward;
use App\Models\MembershipTier;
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
    private const SNAP_REDIRECT = 'https://app.sandbox.midtrans.com/snap/v3/redirection/fixture';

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
            self::SNAP_URL => Http::response(['token' => self::SNAP_TOKEN, 'redirect_url' => self::SNAP_REDIRECT], 201),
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
        $this->getJson('/api/v1/orders/'.$order->id)->assertNotFound();
        $this->withToken($ownerToken)->getJson('/api/v1/orders/'.$order->id)->assertOk()
            ->assertJsonPath('data.order.fields.payment_status', 'pending')
            ->assertJsonPath('data.itemActions.0.order_id', $order->id);


        $this->withToken($ownerToken)->postJson(self::START, $input)->assertOk()->assertJsonPath('snap_token', self::SNAP_TOKEN)
            ->assertJsonPath('snap_url', self::SNAP_REDIRECT);
        $this->postJson(self::START, $input)->assertOk()->assertJsonPath('snap_token', self::SNAP_TOKEN)
            ->assertJsonPath('snap_url', self::SNAP_REDIRECT);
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
            ->assertDontSee(self::SERVER_KEY)->assertDontSee(self::SIGNATURE_SECRET)->assertDontSee(self::SNAP_TOKEN)->assertDontSee(self::SNAP_REDIRECT);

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
            self::SNAP_URL => Http::response(['token' => self::SNAP_TOKEN, 'redirect_url' => self::SNAP_REDIRECT], 201),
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

    public function test_membership_payment_activates_snapshotted_plan_and_stacks_with_single_use_reward(): void
    {
        $buyer = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $token = $buyer->createToken('membership', ['motifnesia:v1'])->plainTextToken;
        $this->withToken($token)->postJson('/api/v1/membership/register', [
            'name' => 'Pelanggan Uji', 'email' => $buyer->email, 'phone' => '081234567890',
        ])->assertOk();
        $plan = MembershipPlan::sole();
        $input = ['payment_channel' => MetodePembayaran::MIDTRANS_QRIS];
        $this->postJson("/api/v1/membership/plans/{$plan->id}/buy", $input)->assertOk();
        $this->postJson("/api/v1/membership/plans/{$plan->id}/buy", $input)->assertOk();
        $purchase = MembershipPurchase::sole();
        $purchasePath = "/api/v1/membership/payments/{$purchase->id}";
        $this->assertNull($buyer->fresh()->activeMembershipPurchase());
        $this->withToken($this->customerToken())->getJson($purchasePath)->assertForbidden();
        $this->withToken($token);

        $transaction = [
            'order_id' => $purchase->order_number, 'gross_amount' => '29000.00', 'currency' => 'IDR',
            'status_code' => '200', 'transaction_id' => 'fixture-membership-transaction', 'payment_type' => 'qris',
            'transaction_status' => 'settlement', 'settlement_time' => '2026-12-04 09:00:00', 'fraud_status' => 'accept',
        ];
        Http::fake([
            self::SNAP_URL => Http::response(['token' => self::SNAP_TOKEN, 'redirect_url' => self::SNAP_REDIRECT], 201),
            'https://api.sandbox.midtrans.com/v2/'.$purchase->order_number.'/status' => Http::response($transaction),
        ]);
        $this->postJson($purchasePath.'/start')->assertOk()->assertJsonPath('snap_token', self::SNAP_TOKEN)
            ->assertJsonPath('snap_url', self::SNAP_REDIRECT);
        Http::assertSent(fn (Request $request) => $request->url() === self::SNAP_URL
            && $request['transaction_details']['gross_amount'] === 29000
            && $request['enabled_payments'] === [MetodePembayaran::MIDTRANS_QRIS]);
        $plan->update(['discount_percent' => 9, 'duration_days' => 60, 'price' => 50000]);
        $this->postJson(self::NOTIFICATION, $this->notification($transaction))->assertOk();
        $this->postJson(self::NOTIFICATION, $this->notification($transaction))->assertOk();
        $purchase->refresh();
        $this->assertSame('verified', $purchase->payment_status);
        $this->assertSame('2027-01-03 09:00:00', $purchase->ends_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertSame(0.02, $buyer->fresh()->getTierDiscount());
        $this->getJson($purchasePath)->assertOk()->assertJsonMissingPath('data.purchase.fields.midtrans_snap_token')
            ->assertJsonMissingPath('data.purchase.fields.midtrans_snap_url');
        $this->assertDatabaseCount('orders', 0);

        $buyer->update(['reward_points' => 250]);
        $reward = MembershipReward::where('title', 'Voucher Rp10.000')->firstOrFail();
        $redeemPath = "/api/v1/membership/redeem/{$reward->id}";
        $key = ['request_key' => (string) \Illuminate\Support\Str::uuid()];
        $this->postJson($redeemPath, $key)->assertOk();
        $this->postJson($redeemPath, $key)->assertOk();
        $voucher = $buyer->rewardRedemptions()->sole();
        $this->assertSame(150, $buyer->fresh()->reward_points);
        $reward->update(['discount_value' => 100, 'is_active' => false]);
        $order = $this->checkout(MetodePembayaran::MIDTRANS_QRIS, $buyer, $voucher->voucher_code);
        $this->assertSame('4800.00', $order->membership_tier_discount);
        $this->assertSame('10000.00', $order->voucher_discount);
        $this->assertEquals(22, $order->membership_points_award);
        $this->assertSame('used', $voucher->fresh()->status);

        $this->travel(1)->days();
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertSame('active', $voucher->fresh()->status);
        $this->assertSame(150, $buyer->fresh()->reward_points);

        $paidOrder = $this->checkout(MetodePembayaran::MIDTRANS_QRIS, $buyer, $voucher->voucher_code);
        MembershipTier::findOrFail('bronze')->update(['points_multiplier' => 3]);
        $settled = $this->transaction($paidOrder, 'qris', 'settlement', now()->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        Http::fake([$this->statusUrl($paidOrder) => Http::response($settled)]);
        $this->postJson(self::START, ['order_id' => $paidOrder->id])->assertOk();
        $this->postJson(self::NOTIFICATION, $this->notification($settled))->assertOk();
        $this->postJson(self::NOTIFICATION, $this->notification($settled))->assertOk();
        $this->assertSame(172, $buyer->fresh()->reward_points);
        $this->travel(30)->days();
        $this->assertSame(0.0, $buyer->fresh()->getTierDiscount());
    }

    public function test_cashier_can_change_free_tier_rules_and_manage_paid_plans(): void
    {
        $role = fn (string $adminRole) => User::factory()->create(['role' => 'admin', 'admin_role' => $adminRole])
            ->createToken('admin-test', ['motifnesia:v1'])->plainTextToken;
        $this->withToken($role('finance'))->getJson('/api/v1/admin/membership-program')->assertForbidden();
        $this->withToken($role('kasir'))->getJson('/api/v1/admin/membership-program')->assertOk();

        $tiers = MembershipTier::all()->keyBy('code')->map(fn ($tier) => $tier->toArray())->all();
        $tiers['silver']['discount_percent'] = 7;
        $tiers['silver']['minimum_spending'] = 250000;
        $tiers['silver']['rupiah_per_point'] = 5000;
        $this->putJson('/api/v1/admin/membership-program/tiers', ['tiers' => $tiers])->assertOk();
        $customer = User::factory()->create(['is_member' => true, 'membership_status' => 'active', 'total_spending' => 300000]);
        $this->assertSame(0.07, $customer->getTierDiscount());
        $this->assertSame(5000, $customer->membership_tier_info['rupiah_per_point']);
        $this->postJson('/api/v1/admin/membership-program/plans', [
            'name' => 'Paket Uji', 'price' => 45000, 'duration_days' => 60,
            'discount_percent' => 3, 'is_active' => true,
        ])->assertOk();
        $this->assertDatabaseHas('membership_plans', ['name' => 'Paket Uji', 'price' => 45000, 'duration_days' => 60]);
    }

    private function checkout(string $channel, ?User $buyer = null, ?string $voucher = null): Order
    {
        $product = Produk::create(['nama_produk' => 'Batik Sandbox', 'harga' => 120000, 'kategori' => 'Pria', 'is_active' => true]);
        $stock = ['produk_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'stok' => 5];
        ProductSizeStock::create($stock);
        WarehouseStock::create($stock);
        $this->withToken($buyer ? $buyer->createToken('checkout', ['motifnesia:v1'])->plainTextToken : $this->customerToken())->postJson('/api/v1/cart/add', [
            'product_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'qty' => 2,
        ])->assertOk();
        $this->postJson('/api/v1/cart/checkout', ['selected_items' => [ShoppingCard::sole()->id]])->assertOk();
        $this->getJson('/api/v1/checkout/midtrans')->assertOk()
            ->assertJsonPath('data.metodePembayaran.items.0.fields.nama_pembayaran', 'Mandiri Bill Payment')
            ->assertJsonPath('data.metodePembayaran.items.1.fields.nama_pembayaran', 'QRIS')
            ->assertJsonCount(2, 'data.metodePembayaran.items');

        $form = ['alamat' => 'Jalan Batik Nomor 10', 'metode_pengiriman_id' => 1, 'voucher_code' => $voucher];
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
