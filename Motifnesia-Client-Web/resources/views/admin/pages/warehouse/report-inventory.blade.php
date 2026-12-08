<section class="glass-card rounded-2xl p-4 sm:p-5">
    <h2 class="font-bold text-white">Saldo Stok Saat Ini</h2>
    <p class="mt-1 text-sm text-slate-400">Stok rendah berarti stok tersedia kurang dari {{ $lowStockThreshold }} unit per varian.</p>
    @include('admin.pages.warehouse.report-metrics', ['metrics' => $balanceSummary])
    <div class="overflow-x-auto">
        <table class="w-full whitespace-nowrap text-left text-sm text-slate-300">
            <thead class="border-b border-white/10 text-xs uppercase text-slate-400">
                <tr><th class="p-3">Produk</th><th class="p-3">Varian</th><th class="p-3">Fisik</th>
                    <th class="p-3">Tersedia</th><th class="p-3">Cadangan</th><th class="p-3">Selisih opname</th></tr>
            </thead>
            <tbody class="divide-y divide-white/5">
                @forelse($balances as $row)
                    <tr>
                        <td class="p-3 font-semibold">{{ $row['product'] }}</td>
                        <td class="p-3">{{ $sleeves[$row['sleeve']] }} · {{ $row['size'] }}</td>
                        <td class="p-3">{{ $row['warehouse'] }}</td>
                        <td class="p-3 {{ $row['system'] < $lowStockThreshold ? 'font-semibold text-amber-400' : '' }}">
                            {{ $row['system'] }} @if($row['system'] < $lowStockThreshold)<span class="ml-1 text-xs">Rendah</span>@endif
                        </td>
                        <td class="p-3">{{ $row['reserved'] }}</td>
                        <td class="p-3">{{ $row['adjustment'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center">Belum ada saldo sesuai filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="glass-card rounded-2xl p-4 sm:p-5">
    <h2 class="font-bold text-white">Mutasi dan Penyesuaian Stok</h2>
    @include('admin.pages.warehouse.report-metrics', ['metrics' => $movementSummary])
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-300">
            <thead class="border-b border-white/10 text-xs uppercase text-slate-400">
                <tr><th class="p-3">Waktu (WIB)</th><th class="p-3">Produk dan varian</th><th class="p-3">Mutasi</th>
                    <th class="p-3">Fisik</th><th class="p-3">Tersedia</th><th class="p-3">Referensi</th></tr>
            </thead>
            <tbody class="divide-y divide-white/5">
                @forelse($movements as $movement)
                    <tr>
                        <td class="whitespace-nowrap p-3">{{ $movement->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                        <td class="p-3">{{ $movement->produk?->nama_produk ?? '—' }}<small class="block">{{ $sleeves[$movement->jenis_lengan] ?? $movement->jenis_lengan }} · {{ $movement->ukuran }}</small></td>
                        <td class="p-3">{{ match ($movement->movement_type) {
                            'procurement_applied' => 'Penerimaan PO',
                            'stock_opname' => 'Penyesuaian opname',
                            'order_reserved' => 'Reservasi pesanan',
                            'order_dispatched' => 'Pengiriman pesanan',
                            'order_released' => 'Pelepasan reservasi pesanan',
                            'return_restocked' => 'Retur layak jual',
                            'return_reserved' => 'Reservasi pengganti',
                            'return_released' => 'Pelepasan reservasi pengganti',
                            'return_dispatched' => 'Pengiriman pengganti',
                            default => $movement->movement_type,
                        } }}</td>
                        <td class="whitespace-nowrap p-3">{{ $movement->warehouse_stock_before }} → {{ $movement->warehouse_stock_after }}</td>
                        <td class="whitespace-nowrap p-3">{{ $movement->system_stock_before }} → {{ $movement->system_stock_after }}</td>
                        <td class="p-3">{{ $movement->note ?? '—' }} @if($movement->reference_id)<small class="block">Referensi #{{ $movement->reference_id }}</small>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center">Belum ada mutasi pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $movements->links() }}
</section>

<section class="glass-card rounded-2xl p-4 sm:p-5">
    <h2 class="mb-3 font-bold text-white">Hasil Pemeriksaan Retur</h2>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-300">
            <thead class="border-b border-white/10 text-xs uppercase text-slate-400">
                <tr><th class="p-3">Retur</th><th class="p-3">Diperiksa (WIB)</th><th class="p-3">Produk asal</th>
                    <th class="p-3">Diterima</th><th class="p-3">Masuk stok jual</th><th class="p-3">Hasil dan catatan</th></tr>
            </thead>
            <tbody class="divide-y divide-white/5">
                @forelse($inspections as $inspection)
                    <tr>
                        <td class="p-3">#{{ $inspection->id }}</td>
                        <td class="whitespace-nowrap p-3">{{ $inspection->received_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</td>
                        <td class="p-3">{{ $inspection->orderItem?->nama_produk ?? '—' }}
                            <small class="block">{{ $sleeves[$inspection->orderItem?->jenis_lengan] ?? '' }} {{ $inspection->orderItem?->ukuran }}</small></td>
                        <td class="p-3">{{ $inspection->received_qty }}</td>
                        <td class="p-3">{{ $inspection->restocked ? $inspection->received_qty : 0 }}</td>
                        <td class="p-3">
                            <strong>{{ $inspection->restocked ? 'Layak jual' : ($inspection->return_stage === 'rejected' ? 'Retur ditolak' : 'Diterima tanpa restock') }}</strong>
                            <small class="block">{{ $inspection->inspection_note }}</small>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center">Belum ada pemeriksaan pada periode ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $inspections->links() }}
</section>
