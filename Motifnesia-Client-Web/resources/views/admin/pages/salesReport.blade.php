@extends('admin.layouts.mainLayout')

@section('title', 'Laporan Penjualan')

@section('content')
<div class="space-y-6">
    @if($errors->any())
        <p role="alert" class="rounded-xl border border-red-500/20 p-4 text-red-300">{{ $errors->first() }}</p>
    @endif

    <form action="{{ route('admin.reports.sales') }}" method="GET" class="glass-card flex flex-wrap items-end gap-3 rounded-2xl p-4">
        @include('admin.components.report-period', ['filters' => $filters])
        <button class="rounded-xl bg-amber-400 px-4 py-2 font-bold text-slate-950">Terapkan</button>
        <a href="{{ route('admin.reports.export', $filters) }}" class="rounded-xl border border-white/10 px-4 py-2 text-sm font-semibold text-slate-200">
            <i class="ri-download-line"></i> Unduh CSV
        </a>
    </form>

    <dl class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach(['Pembayaran pesanan' => $totalRevenue, 'Refund tercatat' => $totalRefund, 'Arus bersih periode' => $netCash] as $label => $value)
            <div class="glass-card rounded-2xl p-5">
                <dt class="text-sm text-slate-400">{{ $label }}</dt>
                <dd class="mt-1 text-xl font-bold text-white">Rp {{ number_format($value, 2, ',', '.') }}</dd>
            </div>
        @endforeach
        <div class="glass-card rounded-2xl p-5">
            <dt class="text-sm text-slate-400">Pesanan dibayar</dt>
            <dd class="mt-1 text-xl font-bold text-white">{{ number_format($totalOrders, 0, ',', '.') }} pesanan</dd>
            <dd class="text-xs text-slate-400">{{ number_format($totalProductsSold, 0, ',', '.') }} barang</dd>
        </div>
    </dl>
    <p class="text-sm text-slate-400">
        Pembayaran termasuk ongkir. Refund dihitung pada tanggal transfer, termasuk untuk pesanan yang dibayar pada periode lain.
        @if($undatedPaidOrders || $undatedRefunds)
            Data lama yang belum memiliki tanggal tercatat terpisah dari periode ini ({{ $undatedPaidOrders }} pembayaran dan {{ $undatedRefunds }} refund).
        @endif
    </p>

    {{-- Membership Metrics --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="glass-card rounded-2xl p-5 border border-amber-500/10">
            <p class="text-slate-400 text-sm font-medium mb-1">Member Aktif</p>
            <h3 class="text-2xl font-bold text-amber-400 font-['Plus_Jakarta_Sans']">{{ number_format($activeMembers, 0, ',', '.') }}</h3>
        </div>
        <div class="glass-card rounded-2xl p-5 border border-emerald-500/10">
            <p class="text-slate-400 text-sm font-medium mb-1">Poin Earned / Redeemed</p>
            <h3 class="text-xl font-bold text-white font-['Plus_Jakarta_Sans']">{{ number_format($pointsEarned, 0, ',', '.') }} / {{ number_format($pointsRedeemed, 0, ',', '.') }}</h3>
        </div>
        <div class="glass-card rounded-2xl p-5 border border-blue-500/10">
            <p class="text-slate-400 text-sm font-medium mb-1">Voucher Redeemed</p>
            <h3 class="text-2xl font-bold text-blue-400 font-['Plus_Jakarta_Sans']">{{ number_format($vouchersRedeemed, 0, ',', '.') }}</h3>
        </div>
        <div class="glass-card rounded-2xl p-5 border border-emerald-500/10">
            <p class="text-slate-400 text-sm font-medium mb-1">Diskon Voucher Terpakai</p>
            <h3 class="text-xl font-bold text-emerald-400 font-['Plus_Jakarta_Sans']">Rp {{ number_format($voucherDiscountTotal, 0, ',', '.') }}</h3>
            <p class="text-xs text-slate-500 mt-1">{{ number_format($memberOrders, 0, ',', '.') }} order memakai voucher</p>
        </div>
    </div>

    {{-- Charts Section --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Area Chart --}}
        <div class="lg:col-span-2 glass-card rounded-3xl p-6">
            <h2 class="text-lg font-bold font-['Plus_Jakarta_Sans'] text-white mb-6 flex items-center gap-2">
                <i class="ri-line-chart-line text-amber-500"></i> Tren Penjualan
            </h2>
            <div id="salesAreaChart" class="h-80 w-full"></div>
        </div>

        {{-- Bar Chart Top Products --}}
        <div class="glass-card rounded-3xl p-6 flex flex-col">
            <h2 class="text-lg font-bold font-['Plus_Jakarta_Sans'] text-white mb-6 flex items-center gap-2">
                <i class="ri-fire-line text-orange-500"></i> Top 5 Produk Terlaris
            </h2>
            <div id="topProductsBarChart" class="flex-1 w-full min-h-[300px]"></div>
        </div>
    </div>

    {{-- Orders Table --}}
    <div class="glass-card rounded-3xl p-6 overflow-hidden">
        <h2 class="text-lg font-bold font-['Plus_Jakarta_Sans'] text-white mb-6 flex items-center gap-2">
            <i class="ri-list-check-2 text-blue-400"></i> Pembayaran Berhasil
        </h2>
        
        <div class="overflow-x-auto custom-scrollbar pb-2">
            <table class="w-full text-left text-sm text-slate-300">
                <thead class="text-xs uppercase bg-slate-800/50 text-slate-400 border-b border-white/5">
                    <tr>
                        <th class="px-6 py-4 rounded-tl-xl">Order ID</th>
                        <th class="px-6 py-4">Waktu bayar (WIB)</th>
                        <th class="px-6 py-4">Customer</th>
                        <th class="px-6 py-4 text-center">Items</th>
                        <th class="px-6 py-4 text-right">Voucher</th>
                        <th class="px-6 py-4 text-right">Total</th>
                        <th class="px-6 py-4 rounded-tr-xl">Metode</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @forelse($orders as $order)
                        <tr class="hover:bg-white/5 transition-colors group">
                            <td class="px-6 py-4 font-semibold text-amber-400 group-hover:text-amber-300">#{{ $order->order_number }}</td>
                            <td class="px-6 py-4 text-slate-400">{{ ($order->paid_at ?? $order->payment_verified_at)->timezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                            <td class="px-6 py-4 font-medium text-slate-200">{{ $order->user?->full_name ?: ($order->user?->name ?? '—') }}</td>
                            <td class="px-6 py-4 text-center"><span class="bg-slate-800 px-2.5 py-1 rounded-lg text-xs font-semibold">{{ $order->order_items_sum_qty ?? 0 }}</span></td>
                            <td class="px-6 py-4 text-right">
                                @if(($order->voucher_discount ?? 0) > 0)
                                    <div class="text-emerald-400 font-bold">-Rp {{ number_format($order->voucher_discount, 0, ',', '.') }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $order->voucher_code }}</div>
                                @else
                                    <span class="text-slate-600">-</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-right font-bold text-white">Rp {{ number_format($order->total_bayar, 0, ',', '.') }}</td>
                            <td class="px-6 py-4">
                                <span class="px-3 py-1 text-xs font-semibold rounded-full bg-blue-500/10 text-blue-400 border border-blue-500/20">
                                    {{ $order->midtrans_channel ?: ($order->metodePembayaran->nama_pembayaran ?? $order->metodePembayaran->nama ?? '—') }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                <i class="ri-inbox-archive-line text-4xl block mb-2 opacity-50"></i>
                                Belum ada transaksi pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $orders->links() }}

    <section class="glass-card rounded-3xl p-5">
        <h2 class="mb-4 text-lg font-bold text-white">Rincian Refund</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-300">
                <thead class="border-b border-white/10 text-xs uppercase text-slate-400">
                    <tr>
                        <th class="p-3">Tanggal transfer</th>
                        <th class="p-3">Retur</th>
                        <th class="p-3">Pesanan</th>
                        <th class="p-3">Produk</th>
                        <th class="p-3 text-right">Refund</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @forelse($refunds as $refund)
                        <tr>
                            <td class="whitespace-nowrap p-3">{{ $refund->refunded_at->format('d M Y') }}</td>
                            <td class="p-3">#{{ $refund->id }}</td>
                            <td class="p-3">{{ $refund->order?->order_number ?? '—' }}</td>
                            <td class="p-3">{{ $refund->orderItem?->nama_produk ?? '—' }}</td>
                            <td class="whitespace-nowrap p-3 text-right font-semibold">Rp {{ number_format($refund->refund_amount, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-5 text-center text-slate-400">Belum ada refund yang tercatat pada periode ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $refunds->links() }}
    </section>

</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.ApexCharts) return;
        // Data for Area Chart
        const chartData = @json($chartData);
        const areaLabels = chartData.map(item => item.date);
        const areaData = chartData.map(item => item.total);

        const areaOptions = {
            series: [{ name: 'Revenue', data: areaData }],
            chart: {
                type: 'area',
                height: '100%',
                fontFamily: 'Nunito, sans-serif',
                toolbar: { show: false },
                background: 'transparent',
                animations: { enabled: false }
            },
            colors: ['#f59e0b'], // Amber 500
            fill: {
                type: 'gradient',
                gradient: {
                    shadeIntensity: 1,
                    opacityFrom: 0.45,
                    opacityTo: 0.05,
                    stops: [0, 100]
                }
            },
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 3 },
            xaxis: {
                categories: areaLabels,
                axisBorder: { show: false },
                axisTicks: { show: false },
                labels: { style: { colors: '#94a3b8' } } // slate 400
            },
            yaxis: {
                labels: {
                    style: { colors: '#94a3b8' },
                    formatter: (value) => { return "Rp " + value.toLocaleString('id-ID'); }
                }
            },
            grid: {
                borderColor: 'rgba(255,255,255,0.05)',
                strokeDashArray: 4,
                yaxis: { lines: { show: true } },
                xaxis: { lines: { show: false } },
            },
            theme: { mode: 'dark' },
            tooltip: {
                theme: 'dark',
                y: { formatter: function (val) { return "Rp " + val.toLocaleString('id-ID') } }
            }
        };

        const areaChart = new ApexCharts(document.querySelector("#salesAreaChart"), areaOptions);
        areaChart.render();

        // Data for Bar Chart Top Products
        const topProductsData = @json($topProducts);
        // Only take top 5
        const top5 = topProductsData.slice(0, 5);
        const barLabels = top5.map(item => {
            let name = item.produk ? item.produk.nama_produk : 'Unknown';
            return name.length > 20 ? name.substring(0,20) + '...' : name;
        });
        const barData = top5.map(item => item.total_sold);

        const barOptions = {
            series: [{ name: 'Terjual', data: barData }],
            chart: {
                type: 'bar',
                height: '100%',
                fontFamily: 'Nunito, sans-serif',
                toolbar: { show: false },
                background: 'transparent',
                animations: { enabled: false }
            },
            plotOptions: {
                bar: {
                    horizontal: true,
                    borderRadius: 6,
                    barHeight: '50%',
                    dataLabels: { position: 'bottom' }
                }
            },
            colors: ['#f97316'], // Orange 500
            dataLabels: {
                enabled: true,
                textAnchor: 'start',
                style: { colors: ['#fff'] },
                formatter: function (val, opt) { return val + " pcs" },
                offsetX: 0,
            },
            xaxis: {
                categories: barLabels,
                labels: { show: false },
                axisBorder: { show: false },
                axisTicks: { show: false }
            },
            yaxis: {
                labels: {
                    style: { colors: '#e2e8f0', fontSize: '12px', fontWeight: 600 }
                }
            },
            grid: { show: false },
            theme: { mode: 'dark' },
            tooltip: {
                theme: 'dark',
                y: { formatter: function (val) { return val + " items" } }
            }
        };

        const barChart = new ApexCharts(document.querySelector("#topProductsBarChart"), barOptions);
        barChart.render();
    });
</script>
@endpush
@endsection
