<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_guest_home_redirects_to_catalog(): void
    {
        Http::preventStrayRequests();

        $this->get('/')->assertRedirect('/homePage');
    }

    public function test_login_keeps_the_bearer_token_in_the_server_side_session(): void
    {
        Http::preventStrayRequests();
        $base = config('motifnesia.api_url');
        Http::fake([
            $base.'/login' => Http::response(['token' => 'test-token', 'viewer' => ['home' => '/homePage']]),
            $base.'/cart' => Http::response(['viewer' => null, 'page' => 'customer.pages.shoppingCard', 'data' => [
                'items' => ['_type' => 'collection', 'items' => []],
                'total' => 0,
            ]]),
        ]);

        $this->post('/login', ['username' => 'fixture', 'password' => 'fixture-password'])
            ->assertRedirect('/homePage')->assertSessionHas('motifnesia_token', 'test-token')
            ->assertDontSee('test-token');
        $this->get('/cart')->assertOk()->assertDontSee('test-token');
        Http::assertSent(fn (Request $request) => $request->url() === $base.'/cart'
            && $request->hasHeader('Authorization', 'Bearer test-token'));
    }

    public function test_invalid_server_session_redirects_to_login(): void
    {
        Http::fake([config('motifnesia.api_url').'/profile' => Http::response(['message' => 'Sesi berakhir.'], 401)]);

        $this->withSession(['motifnesia_token' => 'old-test-token'])->get('/profile')
            ->assertRedirect('/login')->assertSessionMissing('motifnesia_token');
    }

    public function test_admin_finance_lands_on_payments_and_has_its_own_menu(): void
    {
        $base = config('motifnesia.api_url');
        $viewer = [
            'id' => 1, 'name' => 'finance', 'full_name' => 'Admin Finance',
            'role' => 'admin', 'admin_role' => 'finance',
            'abilities' => ['is-finance'], 'home' => '/admin/order-status',
        ];
        $orderPage = Http::response([
            'page' => 'admin.pages.orderStatus',
            'viewer' => $viewer,
            'data' => ['orders' => [], 'deliveryStatuses' => []],
        ]);
        Http::preventStrayRequests();
        Http::fake([
            $base.'/login' => Http::response(['token' => 'fixture-token', 'viewer' => $viewer]),
            $base.'/admin/order-status' => $orderPage,
            $base.'/admin/refunds' => Http::response([
                'page' => 'admin.pages.refunds', 'viewer' => $viewer,
                'data' => ['returns' => [
                    '_type' => 'pagination', 'items' => [], 'total' => 0, 'per_page' => 15, 'current_page' => 1, 'page_name' => 'page',
                ]],
            ]),
            $base.'/admin/return-inspections' => Http::response(['message' => 'Forbidden'], 403),
        ]);

        $this->get('/admin/refunds')->assertRedirect('/login');
        $this->post('/login', ['username' => 'finance', 'password' => 'fixture'])->assertRedirect('/admin/payments');
        $this->get('/admin/order-status')->assertRedirect('/admin/payments');
        $this->get('/admin/payments')->assertOk()
            ->assertSee('Pengembalian Dana')
            ->assertSee('Laporan Penjualan')
            ->assertDontSee('Pemeriksaan Retur')
            ->assertDontSee('Membership');
        $this->get('/admin/refunds')->assertOk()->assertSee('Belum ada refund retur');
        $this->get('/admin/return-inspections')->assertForbidden();
    }

    public function test_warehouse_pages_show_packing_and_reports_from_the_server(): void
    {
        $base = config('motifnesia.api_url');
        $viewer = [
            'id' => 1, 'name' => 'gudang', 'full_name' => 'Admin Gudang',
            'role' => 'admin', 'admin_role' => 'gudang', 'abilities' => ['is-gudang'],
        ];
        $order = [
            'id' => 1, 'order_number' => 'ORD-UJI', 'payment_status' => 'verified',
            'user' => ['_type' => 'record', 'fields' => ['name' => 'Pelanggan Uji']],
            'alamat' => 'Alamat Uji', 'total_bayar' => 50000,
            'deliveryStatus' => ['_type' => 'record', 'fields' => ['nama_status' => 'Diproses']],
            'orderItems' => [],
        ];
        $filters = ['period' => '30', 'from' => '2026-11-09', 'to' => '2026-12-08'];
        $empty = ['_type' => 'pagination', 'items' => [], 'total' => 0, 'per_page' => 20, 'current_page' => 1, 'page_name' => 'page'];
        Http::preventStrayRequests();
        Http::fake([
            $base.'/admin/order-status' => Http::response([
                'viewer' => $viewer,
                'data' => ['canManageFulfillment' => true, 'fulfillment' => [1 => ['next_status' => 3]],
                    'orders' => ['_type' => 'collection', 'items' => [
                    ['_type' => 'record', 'fields' => $order],
                    ['_type' => 'record', 'fields' => [
                        ...$order, 'order_number' => 'ORD-BELUM-BAYAR', 'payment_status' => 'waiting_verification',
                    ]],
                ]]],
            ]),
            $base.'/admin/warehouse-reports*' => fn (Request $request) => Http::response([
                'page' => 'admin.pages.warehouse.reports', 'viewer' => $viewer,
                'data' => ['filters' => $filters, 'sleeves' => []]
                    + (str_contains($request->url(), 'tab=procurements')
                        ? ['tab' => 'procurements', 'statusLabels' => ['pending' => 'Pending'],
                            'procurementSummary' => ['Pending' => 8], 'procurements' => $empty]
                        : ['tab' => 'inventory', 'balances' => [], 'products' => [], 'balanceSummary' => [],
                            'movementSummary' => [], 'movements' => $empty, 'inspections' => $empty, 'lowStockThreshold' => 10]),
            ]),
        ]);

        $this->withSession(['motifnesia_token' => 'fixture-token']);
        $this->get('/admin/packing')->assertOk()->assertSee('ORD-UJI')
            ->assertSee('Tandai Dikemas')->assertSee('Konfirmasi Pelanggan')
            ->assertDontSee('ORD-BELUM-BAYAR')->assertDontSee('Membership');
        $this->get('/admin/warehouse-reports')->assertOk()->assertSee('Saldo Stok Saat Ini')->assertSee('Hasil Pemeriksaan Retur');
        $this->get('/admin/warehouse-reports?tab=procurements')->assertOk()->assertSee('Purchase Order')->assertSee('Pending');
        $this->get('/admin/payments')->assertForbidden();
    }
}
