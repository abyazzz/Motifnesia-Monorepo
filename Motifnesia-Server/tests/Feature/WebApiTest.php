<?php

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\MetodePembayaran;
use App\Models\Order;
use App\Models\Produk;
use App\Models\ProductSizeStock;
use App\Models\ShoppingCard;
use App\Models\StockProcurement;
use App\Models\Supplier;
use App\Models\WarehouseStock;
use App\Models\User;
use App\Models\UserAddress;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\DeliveryStatusSeeder;
use Database\Seeders\MetodePembayaranSeeder;
use Database\Seeders\MetodePengirimanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['motifnesia.workflow_store' => 'array']);
    }

    public function test_web_sessions_use_server_roles_and_revoke_the_token_at_logout(): void
    {
        $this->getJson('/api/v1/cart')->assertUnauthorized();

        $user = User::factory()->create([
            'role' => 'customer',
            'account_status' => 'active',
            'secret_question' => 'hobi',
            'secret_answer' => 'synthetic-secret',
        ]);

        $login = $this->postJson('/api/v1/login', ['username' => $user->name, 'password' => 'password'])
            ->assertOk()->assertJsonPath('viewer.home', '/homePage')
            ->assertJsonMissingPath('viewer.secret_answer');

        $this->withToken($login->json('token'))->getJson('/api/v1/cart')
            ->assertOk()->assertJsonPath('page', 'customer.pages.shoppingCard');
        $this->getJson('/api/v1/admin/warehouse')->assertForbidden();
        $this->getJson('/api/profile')->assertForbidden();

        $this->postJson('/api/v1/logout')->assertOk();
        $this->getJson('/api/v1/cart')->assertUnauthorized();
    }

    public function test_seeded_admins_can_log_in_and_access_only_their_assigned_modules(): void
    {
        $staff = [
            'kasir' => ['Admin Kasir', ['customers', 'memberships', 'membership-rewards', 'membership-broadcast', 'konten', 'product-reviews', 'returns', 'live-chat']],
            'gudang' => ['Admin Gudang', ['product-management', 'products/create', 'stock-procurements', 'warehouse', 'stock-opname']],
            'finance' => ['Admin Finance', ['sales-report']],
        ];
        $modules = array_merge(...array_column($staff, 1));
        $accounts = [];
        foreach ($staff as $role => [$label]) {
            $accounts[$role] = User::factory()->create([
                'name' => $role,
                'email' => $role.'@motifnesia.com',
                'role' => 'admin',
                'admin_role' => $role,
            ]);
        }
        $this->seed(AdminUserSeeder::class);

        foreach ($staff as $role => [$label, $allowed]) {
            $this->flushHeaders();
            $login = $this->postJson('/api/v1/login', ['username' => $role, 'password' => 'password'])
                ->assertOk()
                ->assertJsonPath('viewer.full_name', $label)
                ->assertJsonPath('viewer.admin_role', $role)
                ->assertJsonPath('viewer.abilities', ['is-'.$role]);
            $this->withToken($login->json('token'));

            foreach ($modules as $path) {
                $this->getJson('/api/v1/admin/'.$path)
                    ->assertStatus(in_array($path, $allowed, true) ? 200 : 403);
            }
            $this->getJson('/api/v1/admin/notifications')->assertOk();
        }

        $this->withToken($accounts['kasir']->createToken('test', ['motifnesia:v1'])->plainTextToken)
            ->deleteJson('/api/v1/admin/customers/'.$accounts['finance']->id)->assertForbidden();
        $this->postJson('/api/v1/admin/memberships/'.$accounts['finance']->id.'/points', [
            'points' => 1,
            'description' => 'Fixture',
        ])->assertForbidden();
    }

    public function test_checkout_uses_the_authenticated_cart_and_stores_only_one_order(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 16:05', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->seed([MetodePengirimanSeeder::class, MetodePembayaranSeeder::class, DeliveryStatusSeeder::class]);
        $user = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $other = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $primary = UserAddress::create([
            'user_id' => $user->id, 'recipient_name' => 'Fixture', 'phone_number' => '081234567891',
            'address_line' => 'Jalan Batik Nomor 10', 'province' => 'DIY',
            'city' => 'Yogyakarta', 'postal_code' => '55111', 'is_primary' => true,
        ]);
        $product = Produk::create([
            'nama_produk' => 'Batik Fixture', 'kategori' => 'Pria', 'harga' => 150000,
            'is_active' => true,
        ]);
        $short = ['produk_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'stok' => 6];
        ProductSizeStock::create($short);
        WarehouseStock::create($short);
        $long = ['produk_id' => $product->id, 'jenis_lengan' => 'panjang', 'ukuran' => 'M', 'stok' => 4];
        $variant = ProductSizeStock::create($long);
        $warehouse = WarehouseStock::create($long);

        $token = $user->createToken('web-test', ['motifnesia:v1'])->plainTextToken;
        $selection = ['product_id' => $product->id, 'ukuran' => 'M', 'qty' => 1];
        $this->withToken($token)->postJson('/api/v1/cart/add', $selection)
            ->assertUnprocessable()->assertJsonValidationErrors('jenis_lengan');
        $this->postJson('/api/v1/cart/add', $selection + ['jenis_lengan' => 'pendek'])->assertOk();
        $this->postJson('/api/v1/cart/add', $selection + ['jenis_lengan' => 'panjang'])->assertOk();
        $this->assertDatabaseCount('shopping_card', 2);
        $cart = ShoppingCard::where('jenis_lengan', 'panjang')->sole();
        $this->postJson('/api/v1/cart/update', ['cart_id' => $cart->id, 'qty' => 5])->assertUnprocessable();
        $this->postJson('/api/v1/cart/update', ['cart_id' => $cart->id, 'qty' => 2])->assertOk();
        $another = Produk::create(['nama_produk' => 'Batik Pesisir', 'kategori' => 'Pria', 'harga' => 130000, 'is_active' => true]);
        $otherStock = ['produk_id' => $another->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'S', 'stok' => 5];
        $secondVariant = ProductSizeStock::create($otherStock);
        WarehouseStock::create($otherStock);
        $this->postJson('/api/v1/cart/add', [
            'product_id' => $another->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'S', 'qty' => 3,
        ])->assertOk();
        $secondCart = ShoppingCard::where('product_id', $another->id)->sole();
        $savedAddress = $this->postJson('/api/v1/profile/addresses', [
            'label' => 'Kantor', 'recipient_name' => 'Fixture', 'phone_number' => '081234567891',
            'address_line' => 'Jalan Tenun Nomor 77', 'province' => 'DIY', 'city' => 'Yogyakarta', 'postal_code' => '55112',
        ])->assertOk()->json('address.id');
        $otherAddress = $primary->replicate();
        $otherAddress->user_id = $other->id;
        $otherAddress->save();

        $secondToken = $user->createToken('second-web-test', ['motifnesia:v1'])->plainTextToken;
        foreach ([$token, $secondToken] as $draftToken) {
            $this->withToken($draftToken)->postJson('/api/v1/cart/checkout', ['selected_items' => [$cart->id, $secondCart->id]])
                ->assertOk()->assertJsonPath('redirect', '/checkout');
        }
        $checkout = ['address_id' => $savedAddress, 'metode_pengiriman_id' => 1, 'metode_pembayaran_id' => MetodePembayaran::forCheckout(false)->orderBy('id')->value('id')];
        $this->withToken($token)->getJson('/api/v1/checkout')->assertOk()
            ->assertJsonCount(2, 'data.shippingAddresses.items');
        $this->postJson('/api/v1/checkout/store', ['address_id' => $otherAddress->id] + $checkout)
            ->assertUnprocessable()->assertJsonValidationErrors('address_id');
        $this->assertDatabaseCount('orders', 0);

        $orderId = $this->postJson('/api/v1/checkout/store', $checkout)
            ->assertOk()->assertJsonPath('redirect_url', '/payment')->json('order_id');
        $this->postJson('/api/v1/checkout/store', $checkout)->assertOk()->assertJsonPath('order_id', $orderId);
        $this->withToken($secondToken)->postJson('/api/v1/checkout/store', $checkout)->assertUnprocessable();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'payment_status' => Order::PAYMENT_PENDING, 'payment_number' => null]);
        $this->assertStringContainsString('Jalan Tenun Nomor 77', Order::findOrFail($orderId)->alamat);
        $this->assertSame(2, $variant->refresh()->stok);
        $this->assertSame(2, $variant->reserved_qty);
        $this->assertSame(2, $secondVariant->refresh()->stok);
        $this->assertSame(3, $secondVariant->reserved_qty);

        $this->withToken($other->createToken('web-test')->plainTextToken)
            ->getJson('/api/v1/payment?order='.$orderId)->assertUnprocessable()->assertJsonPath('redirect', '/cart');
        $this->withToken($other->createToken('other-web-test')->plainTextToken)
            ->getJson('/api/v1/payment')->assertUnprocessable()->assertJsonPath('redirect', '/cart');
        $this->withToken($token)->getJson('/api/v1/payment?order='.$orderId)
            ->assertOk()->assertJsonPath('data.paymentDeadline.iso', '2026-12-04T16:04:00+07:00')
            ->assertJsonCount(2, 'data.paymentOrder.items')
            ->assertJsonPath('data.paymentOrder.items.0.jenis_lengan', 'panjang')
            ->assertJsonPath('data.paymentOrder.items.0.ukuran', 'M')
            ->assertJsonPath('data.paymentOrder.items.0.qty', 2);

        $this->withToken($token)->post('/api/v1/payment/store', [
            'payment_number' => '081234567891',
            'payment_proof' => UploadedFile::fake()->image('proof.png'),
        ])->assertOk();
        $this->withToken($secondToken)->post('/api/v1/payment/store', [
            'payment_number' => '081234567891',
            'payment_proof' => UploadedFile::fake()->image('proof.png'),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseHas('orders', ['user_id' => $user->id, 'payment_status' => 'waiting_verification']);
        $this->assertDatabaseCount('order_items', 2);
        $this->assertDatabaseHas('order_items', ['jenis_lengan' => 'panjang', 'ukuran' => 'M', 'qty' => 2]);
        $this->assertDatabaseCount('shopping_card', 1);
        $this->assertDatabaseHas('shopping_card', ['jenis_lengan' => 'pendek', 'qty' => 1]);
        $this->assertSame(2, $variant->refresh()->stok);
        $this->assertSame(2, $variant->reserved_qty);
        $this->assertSame(4, $warehouse->fresh()->stok);
        $this->assertSame(0, $product->fresh()->stockForSize('XL'));

        $gudang = User::factory()->create(['role' => 'admin', 'admin_role' => 'gudang']);
        $this->withToken($gudang->createToken('web-test')->plainTextToken)
            ->postJson('/api/v1/admin/stock-opname/adjust', ['produk_id' => $product->id, 'ukuran' => 'M'])
            ->assertUnprocessable()->assertJsonValidationErrors('jenis_lengan');
        $this->postJson('/api/v1/admin/stock-opname/adjust', [
            'produk_id' => $product->id, 'ukuran' => 'M', 'jenis_lengan' => 'panjang',
        ])->assertOk();
        $this->assertSame(2, $variant->fresh()->stok);
        $this->assertDatabaseCount('stock_opnames', 0);

        $finance = User::factory()->create(['role' => 'admin', 'admin_role' => 'finance']);
        $this->withToken($finance->createToken('web-test')->plainTextToken)
            ->get('/api/v1/admin/order-status/1/payment-proof')->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->postJson('/api/v1/admin/order-status/1/payment', ['payment_status' => 'verified'])->assertOk();
        $this->withToken($token)->get('/api/v1/admin/order-status/1/payment-proof')->assertForbidden();
        $this->travelTo(Carbon::parse('2026-12-04 00:00', 'Asia/Jakarta'));
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'payment_status' => 'verified', 'inventory_status' => 'reserved']);
        $this->assertSame(2, $variant->refresh()->stok);

        $shipments = '/api/v1/admin/order-status/'.$orderId;
        $this->withToken($gudang->createToken('fulfillment-test')->plainTextToken);
        $this->postJson($shipments.'/update', ['delivery_status_id' => 3])->assertOk();
        $this->assertSame(4, $warehouse->fresh()->stok);
        $this->postJson($shipments.'/update', ['delivery_status_id' => 4])->assertUnprocessable();
        $this->post($shipments.'/shipment', $this->shipmentForm() + [
            'photo' => UploadedFile::fake()->image('package.png'),
        ])->assertOk();
        $this->postJson($shipments.'/update', ['delivery_status_id' => 4])->assertOk();
        $this->postJson($shipments.'/update', ['delivery_status_id' => 4])->assertOk();
        $this->withToken($token)
            ->postJson('/api/v1/orders/'.$orderId.'/confirm-arrived')->assertOk();
        $this->postJson('/api/v1/orders/'.$orderId.'/confirm-arrived')->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'delivery_status_id' => 5]);
        $this->assertNotNull(Order::findOrFail($orderId)->customer_confirmed_at);
        $this->assertDatabaseCount('order_shipments', 1);
        $this->assertSame(1, Order::findOrFail($orderId)->statusHistory()->where('delivery_status_id', 5)->count());
        $this->assertSame(2, $warehouse->fresh()->stok);
        $this->assertSame(2, $variant->refresh()->stok);
        $this->assertSame(0, $variant->reserved_qty);
        $this->assertDatabaseHas('product_size_stocks', $short + ['reserved_qty' => 0]);
        $this->assertDatabaseHas('warehouse_stocks', $short);
        $this->assertDatabaseHas('orders', ['id' => 1, 'inventory_status' => 'dispatched']);
        $this->assertSame(2, \App\Models\StockMovement::where('movement_type', 'order_dispatched')->count());
    }

    public function test_cart_merges_equal_variants_only_if_combined_quantity_fits(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $product = Produk::create(['nama_produk' => 'Batik Uji Varian', 'is_active' => true]);
        foreach (['pendek' => 5, 'panjang' => 3] as $sleeve => $stock) {
            ProductSizeStock::create(['produk_id' => $product->id, 'jenis_lengan' => $sleeve, 'ukuran' => 'M', 'stok' => $stock]);
        }
        ProductSizeStock::create(['produk_id' => $product->id, 'jenis_lengan' => 'panjang', 'ukuran' => 'L', 'stok' => 0]);
        $this->withToken($user->createToken('test', ['motifnesia:v1'])->plainTextToken);
        foreach (['pendek', 'panjang'] as $sleeve) {
            $this->postJson('/api/v1/cart/add', [
                'product_id' => $product->id, 'jenis_lengan' => $sleeve, 'ukuran' => 'M', 'qty' => 2,
            ])->assertOk();
        }
        $short = ShoppingCard::where('jenis_lengan', 'pendek')->sole();
        $long = ShoppingCard::where('jenis_lengan', 'panjang')->sole();
        foreach (['M', 'L'] as $size) {
            $this->postJson('/api/v1/cart/update', ['cart_id' => $short->id, 'jenis_lengan' => 'panjang', 'ukuran' => $size])
                ->assertUnprocessable()->assertJsonValidationErrors('ukuran');
        }
        $this->assertDatabaseCount('shopping_card', 2);
        $this->postJson('/api/v1/cart/update', ['cart_id' => $long->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M'])
            ->assertOk()->assertJsonPath('merged_cart_ids.0', $short->id);
        $this->assertDatabaseCount('shopping_card', 1);
        $this->assertDatabaseHas('shopping_card', ['id' => $long->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'qty' => 4]);
    }

    public function test_checkout_deadline_is_23_hours_59_minutes_and_expiry_releases_stock_once(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 02:00:15', 'Asia/Jakarta'));
        $this->seed([MetodePengirimanSeeder::class, MetodePembayaranSeeder::class, DeliveryStatusSeeder::class]);
        $user = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $product = Produk::create(['nama_produk' => 'Batik Tenggat', 'kategori' => 'Pria', 'harga' => 100000, 'is_active' => true]);
        $stock = ['produk_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'stok' => 5];
        $system = ProductSizeStock::create($stock);
        WarehouseStock::create($stock);
        $this->withToken($user->createToken('test', ['motifnesia:v1'])->plainTextToken);
        $this->postJson('/api/v1/cart/add', [
            'product_id' => $product->id, 'jenis_lengan' => 'pendek', 'ukuran' => 'M', 'qty' => 2,
        ])->assertOk();
        $this->postJson('/api/v1/cart/checkout', ['selected_items' => [ShoppingCard::sole()->id]])->assertOk();
        $orderId = $this->postJson('/api/v1/checkout/store', [
            'alamat' => 'Jalan Batik Nomor 10', 'metode_pengiriman_id' => 1, 'metode_pembayaran_id' => MetodePembayaran::forCheckout(false)->orderBy('id')->value('id'),
        ])->assertOk()->json('order_id');
        $this->getJson('/api/v1/payment?order='.$orderId)
            ->assertOk()->assertJsonPath('data.paymentDeadline.iso', '2026-12-04T01:59:15+07:00');

        $this->travelTo(Carbon::parse('2026-12-04 01:59:14', 'Asia/Jakarta'));
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertSame(3, $system->refresh()->stok);
        $this->assertSame('pending', Order::findOrFail($orderId)->payment_status);

        $this->travelTo(Carbon::parse('2026-12-04 01:59:15', 'Asia/Jakarta'));
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->artisan('app:release-expired-stocks')->assertSuccessful();
        $this->assertSame(5, $system->refresh()->stok);
        $this->assertSame(0, $system->reserved_qty);
        $this->assertSame('expired', Order::findOrFail($orderId)->payment_status);
    }

    public function test_deadline_migration_corrects_only_active_orders_using_the_old_rule(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 02:00:15', 'Asia/Jakarta'));
        $this->seed([MetodePengirimanSeeder::class, MetodePembayaranSeeder::class, DeliveryStatusSeeder::class]);
        $user = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $details = [
            'user_id' => $user->id, 'alamat' => 'Jalan Batik Nomor 10', 'metode_pengiriman_id' => 1,
            'metode_pembayaran_id' => MetodePembayaran::forCheckout(false)->orderBy('id')->value('id'), 'delivery_status_id' => 1, 'total_ongkir' => 0, 'total_bayar' => 100000,
            'payment_status' => 'pending', 'payment_deadline_at' => Carbon::parse('2026-12-03 23:59', 'Asia/Jakarta')->utc(),
        ];
        $active = Order::create($details + ['order_number' => 'MIGRATION-ACTIVE']);
        $active->forceFill(['inventory_status' => Order::INVENTORY_RESERVED])->save();
        $expired = Order::create(array_merge($details, ['order_number' => 'MIGRATION-EXPIRED', 'payment_status' => 'expired']));
        $expired->forceFill(['inventory_status' => Order::INVENTORY_RELEASED])->save();
        $other = Order::create(array_merge($details, [
            'order_number' => 'MIGRATION-OTHER', 'payment_deadline_at' => now()->addHours(24),
        ]));
        $other->forceFill(['inventory_status' => Order::INVENTORY_RESERVED])->save();

        $migration = require database_path('migrations/2026_12_03_000001_correct_active_order_payment_deadlines.php');
        $migration->up();
        $migration->up();
        $this->assertSame('2026-12-04 01:59:15', $active->fresh()->payment_deadline_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-03 23:59:00', $expired->fresh()->payment_deadline_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-04 02:00:15', $other->fresh()->payment_deadline_at->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
    }

    public function test_only_gudang_manages_shipping_and_only_the_buyer_confirms_receipt(): void
    {
        config(['motifnesia.client_url' => 'https://shop.motifnesia.test']);
        Storage::fake('local');
        $this->seed([MetodePengirimanSeeder::class, MetodePembayaranSeeder::class, DeliveryStatusSeeder::class]);
        $buyer = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $other = User::factory()->create(['role' => 'customer', 'account_status' => 'active']);
        $finance = User::factory()->create(['role' => 'admin', 'admin_role' => 'finance']);
        $cashier = User::factory()->create(['role' => 'admin', 'admin_role' => 'kasir']);
        $gudang = User::factory()->create(['role' => 'admin', 'admin_role' => 'gudang']);
        $owner = User::factory()->create(['role' => 'admin', 'admin_role' => 'owner']);
        $order = Order::create([
            'user_id' => $buyer->id,
            'order_number' => 'FIXTURE-SHIPPING',
            'alamat' => 'Jalan Batik Nomor 10',
            'metode_pengiriman_id' => 1,
            'metode_pembayaran_id' => MetodePembayaran::forCheckout(false)->orderBy('id')->value('id'),
            'delivery_status_id' => 1,
            'total_ongkir' => 10000,
            'total_bayar' => 160000,
            'payment_status' => 'waiting_verification',
        ]);
        $order->forceFill(['inventory_status' => Order::INVENTORY_RESERVED])->save();
        $endpoint = '/api/v1/admin/order-status/'.$order->id;
        $receipt = '/api/v1/orders/'.$order->id.'/confirm-arrived';
        $buyerPhoto = '/api/v1/orders/'.$order->id.'/shipment/photo';
        $gudangToken = $gudang->createToken('fulfillment-test')->plainTextToken;
        $buyerToken = $buyer->createToken('fulfillment-test')->plainTextToken;

        $this->withToken($gudangToken)
            ->getJson('/api/v1/admin/order-status')->assertOk()->assertJsonPath('data.canManageFulfillment', true);
        $this->postJson($endpoint.'/update', ['delivery_status_id' => 3])->assertUnprocessable();

        $this->withToken($finance->createToken('fulfillment-test')->plainTextToken)
            ->postJson($endpoint.'/payment', ['payment_status' => 'verified'])->assertOk();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'payment_status' => 'verified', 'delivery_status_id' => 2]);
        $this->withToken($gudangToken)->postJson($endpoint.'/shipment', $this->shipmentForm())->assertUnprocessable();
        $this->postJson($endpoint.'/update', ['delivery_status_id' => 5])->assertUnprocessable();
        foreach ([$cashier, $owner, $finance] as $reader) {
            $this->withToken($reader->createToken('fulfillment-test')->plainTextToken)
                ->postJson($endpoint.'/update', ['delivery_status_id' => 3])->assertForbidden();
            $this->postJson($endpoint.'/shipment', $this->shipmentForm())->assertForbidden();
            $this->getJson('/api/v1/admin/order-status')->assertOk()->assertJsonPath('data.canManageFulfillment', false);
        }
        $this->withToken($gudangToken)->postJson($endpoint.'/update', ['delivery_status_id' => 3])->assertOk();
        $this->postJson($endpoint.'/shipment', $this->shipmentForm())->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->post($endpoint.'/shipment', $this->shipmentForm() + [
            'photo' => UploadedFile::fake()->image('package.png'),
        ])->assertOk();
        $initialPhoto = $order->shipment()->firstOrFail()->photo_path;
        Storage::disk('local')->assertExists($initialPhoto);
        $this->post($endpoint.'/shipment', $this->shipmentForm() + [
            'photo' => UploadedFile::fake()->image('replacement.png'),
        ])->assertOk();
        Storage::disk('local')->assertMissing($initialPhoto);
        $newPhoto = $order->shipment()->firstOrFail()->photo_path;
        Storage::disk('local')->assertExists($newPhoto);

        $this->withToken($buyerToken)->postJson($receipt)->assertUnprocessable();
        $this->withToken($gudangToken)->postJson($endpoint.'/update', ['delivery_status_id' => 4])->assertOk();
        $this->postJson($endpoint.'/shipment', $this->shipmentForm() + ['tracking_number' => 'RESI-UJI'])
            ->assertOk();
        $this->postJson($endpoint.'/update', ['delivery_status_id' => 5, 'customer_confirmed_at' => now()])
            ->assertOk();
        $this->assertNull($order->fresh()->customer_confirmed_at);
        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $order->id, 'tracking_number' => 'RESI-UJI', 'dispatched_by' => $gudang->id,
            'photo_path' => $newPhoto,
        ]);

        $this->withToken($cashier->createToken('fulfillment-test')->plainTextToken)
            ->get($endpoint.'/shipment/photo')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->withToken($other->createToken('fulfillment-test')->plainTextToken)->get($buyerPhoto)->assertForbidden();
        $this->postJson($receipt)->assertForbidden();
        $this->withToken($buyerToken)->get($buyerPhoto)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/transaction/success/'.$order->id)->assertOk()
            ->assertJsonPath('data.order.fields.shipment.fields.tracking_number', 'RESI-UJI')
            ->assertJsonMissingPath('data.order.fields.shipment.fields.photo_path')
            ->assertJsonPath('data.canConfirmReceipt', true);

        $this->postJson($receipt)->assertOk();
        $confirmedAt = $order->fresh()->customer_confirmed_at;
        $this->assertNotNull($confirmedAt);
        $this->travel(1)->minute();
        $this->postJson($receipt)->assertOk();
        $this->assertTrue($confirmedAt->equalTo($order->fresh()->customer_confirmed_at));
        $this->assertSame([2, 3, 4, 5], $order->statusHistory()->orderBy('id')->pluck('delivery_status_id')->all());
        $this->assertSame(1, Notification::where('user_id', $buyer->id)->where('title', 'Status Pesanan Anda: Sampai')->count());
        $this->assertSame(1, Notification::where('title', 'Pelanggan mengonfirmasi penerimaan')->count());
        $this->getJson('/api/v1/transaction/success/'.$order->id)->assertOk()->assertJsonPath('data.canConfirmReceipt', false);
    }

    private function shipmentForm(): array
    {
        return [
            'recipient_name' => 'Penerima Uji',
            'recipient_phone' => '081234567891',
            'address' => 'Jalan Batik Nomor 10',
            'carrier' => 'Ekspedisi Uji',
            'service' => 'Reguler',
        ];
    }

    public function test_supplier_can_only_access_its_own_procurement(): void
    {
        $supplier = User::factory()->create(['role' => 'supplier', 'account_status' => 'active']);
        $other = User::factory()->create(['role' => 'supplier', 'account_status' => 'active']);
        $supplierId = Supplier::create(['user_id' => $supplier->id, 'name' => 'Fixture Supplier', 'status' => 'active'])->id;
        Supplier::create(['user_id' => $other->id, 'name' => 'Other Fixture Supplier', 'status' => 'active']);
        StockProcurement::create([
            'procurement_number' => 'LEGACY-1', 'supplier_id' => $supplierId, 'status' => 'pending',
        ]);

        $this->withToken($other->createToken('web-test')->plainTextToken)
            ->getJson('/api/v1/supplier/procurements/1')->assertForbidden();
        $this->withToken($supplier->createToken('web-test')->plainTextToken)
            ->getJson('/api/v1/supplier/procurements/1')->assertOk();
        $this->postJson('/api/v1/supplier/procurements/1/status', ['status' => 'approved'])->assertNotFound();
        $this->assertDatabaseHas('stock_procurements', ['id' => 1, 'status' => 'pending']);
    }
}
