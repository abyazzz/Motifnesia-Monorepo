<aside :class="sidebarOpen ? 'w-64' : 'w-20'" class="admin-sidebar h-screen border-r transition-colors flex flex-col relative z-30 shrink-0">
    <div class="h-20 flex items-center justify-center border-b admin-sidebar-border px-4">
        <h1 class="text-amber-500 font-bold text-2xl font-['Plus_Jakarta_Sans'] whitespace-nowrap overflow-hidden" x-show="sidebarOpen" style="display:none;">
            M <span class="admin-sidebar-title text-lg ml-1">- Motifnesia</span>
        </h1>
        <h1 class="text-amber-500 font-bold text-2xl font-['Plus_Jakarta_Sans']" x-show="!sidebarOpen" style="display:none;">
            M
        </h1>
    </div>

    <div class="flex-1 overflow-y-auto py-6 px-3 flex flex-col gap-2 custom-scrollbar">
        @php
            $menus = [
                ['admin.orders.status', 'admin.orders.status', 'ri-truck-line', 'Pesanan', 'is-kasir'],
                ['admin.returns.index', 'admin.returns.*', 'ri-arrow-go-back-line', 'Retur', 'is-kasir'],
                ['admin.customers.index', 'admin.customers.*', 'ri-group-line', 'Pelanggan', 'is-kasir'],
                ['admin.reviews.index', 'admin.reviews.*', 'ri-star-line', 'Ulasan Produk', 'is-kasir'],
                ['admin.memberships.index', ['admin.memberships.*', 'admin.membership-rewards.*'], 'ri-vip-crown-line', 'Membership', 'is-kasir'],
                ['admin.konten.index', ['admin.konten.*', 'admin.membership-broadcast.*'], 'ri-megaphone-line', 'Promosi', 'is-kasir'],
                ['admin.chat.index', 'admin.chat.*', 'ri-chat-3-line', 'Live Chat', 'is-kasir'],
                ['admin.product.management.index', ['admin.product.management.*', 'admin.products.*', 'admin.daftar-produk'], 'ri-store-2-line', 'Produk', 'is-gudang'],
                ['admin.packing.index', 'admin.packing.*', 'ri-box-3-line', 'Pengemasan & Pengiriman', 'is-gudang'],
                ['admin.stock-procurements.index', 'admin.stock-procurements.*', 'ri-clipboard-line', 'Pengadaan', 'is-gudang'],
                ['admin.warehouse.index', ['admin.warehouse.*', 'admin.stock-opname.*'], 'ri-archive-stack-line', 'Persediaan', 'is-gudang'],
                ['admin.return-inspections.index', 'admin.return-inspections.*', 'ri-search-eye-line', 'Pemeriksaan Retur', 'is-gudang'],
                ['admin.warehouse-reports.index', 'admin.warehouse-reports.*', 'ri-bar-chart-line', 'Laporan Gudang', 'is-gudang'],
                ['admin.payments.index', 'admin.payments.*', 'ri-bank-card-line', 'Pembayaran', 'is-finance'],
                ['admin.refunds.index', 'admin.refunds.*', 'ri-refund-2-line', 'Pengembalian Dana', 'is-finance'],
                ['admin.reports.sales', 'admin.reports.*', 'ri-bar-chart-line', 'Laporan Penjualan', 'is-finance'],
                ['admin.notifications.index', 'admin.notifications.*', 'ri-notification-3-line', 'Notifikasi', null],
            ];
        @endphp

        @foreach($menus as [$name, $activeRoutes, $icon, $label, $ability])
            @continue($ability && Gate::denies($ability))
            @php $isActive = request()->routeIs($activeRoutes); @endphp
            <a href="{{ route($name) }}"
               class="flex items-center gap-4 px-3 py-3 rounded-xl transition-colors group relative overflow-hidden admin-menu-link {{ $isActive ? 'admin-menu-active' : 'admin-menu-inactive' }}"
               title="{{ $label }}">
                @if($isActive)
                    <div class="absolute left-0 top-0 bottom-0 w-1 bg-amber-400 rounded-r-full"></div>
                @endif
                <i class="{{ $icon }} text-xl shrink-0 z-10 {{ $isActive ? 'text-amber-400' : '' }}"></i>
                <span class="font-semibold text-sm whitespace-nowrap z-10" x-show="sidebarOpen" style="display:none;">{{ $label }}</span>
            </a>
        @endforeach
    </div>

    <div class="p-4 border-t admin-sidebar-border">
        <form method="POST" action="{{ route('auth.logout') }}" style="display:contents">@csrf<button type="submit" class="flex items-center gap-4 px-3 py-3 rounded-xl text-red-400 hover:bg-red-500/10 hover:text-red-300 transition-colors group relative">
            <i class="ri-logout-box-line text-xl shrink-0"></i>
            <span class="font-semibold text-sm whitespace-nowrap" x-show="sidebarOpen" style="display:none;">Logout</span>
        </button></form>
    </div>
</aside>

<style>
    /* ===== DARK (default) ===== */
    .admin-sidebar {
        background-color: #0a0f1e;
        border-color: rgba(255,255,255,0.08);
    }
    .admin-sidebar-border { border-color: rgba(255,255,255,0.08); }
    .admin-sidebar-title { color: #f1f5f9; }
    .admin-menu-link { }
    .admin-menu-active { background: rgba(245,158,11,0.10); color: #fbbf24; }
    .admin-menu-inactive { color: #94a3b8; }
    .admin-menu-inactive:hover { background: rgba(255,255,255,0.05); color: #e2e8f0; }

    /* ===== LIGHT MODE overrides ===== */
    .light-mode .admin-sidebar {
        background-color: #ffffff !important;
        border-color: #e2e8f0 !important;
        box-shadow: 4px 0 24px -8px rgba(0,0,0,0.08) !important;
    }
    .light-mode .admin-sidebar-border { border-color: #e2e8f0 !important; }
    .light-mode .admin-sidebar-title { color: #1e293b !important; }
    .light-mode .admin-menu-active {
        background: rgba(245,158,11,0.12) !important;
        color: #d97706 !important;
    }
    .light-mode .admin-menu-active i { color: #d97706 !important; }
    .light-mode .admin-menu-inactive { color: #64748b !important; }
    .light-mode .admin-menu-inactive:hover {
        background: rgba(0,0,0,0.05) !important;
        color: #0f172a !important;
    }
</style>
