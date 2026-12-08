<section class="glass-card rounded-2xl p-4 sm:p-5">
    <h2 class="font-bold text-white">Purchase Order</h2>
    <p class="mt-1 text-sm text-slate-400">Periode mengikuti pembuatan PO. Jumlah diterima mengikuti barang yang tercatat masuk ke stok gudang.</p>
    @include('admin.pages.warehouse.report-metrics', ['metrics' => $procurementSummary])

    <div class="space-y-3">
        @forelse($procurements as $procurement)
            <details class="rounded-xl border border-white/10 p-3 text-sm">
                <summary class="cursor-pointer font-semibold text-slate-100">
                    {{ $procurement->procurement_number }} <span class="font-normal text-slate-400">· {{ $procurement->status_label }} · {{ $procurement->total_qty }} dipesan</span>
                </summary>
                <div class="my-3 flex flex-wrap gap-x-4 gap-y-2 text-slate-400">
                    <span>Supplier {{ $procurement->supplier?->name ?? 'belum dicatat' }}</span>
                    <span>Dibuat {{ $procurement->created_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</span>
                    @if($procurement->stock_applied_at)
                        <span>Masuk gudang {{ $procurement->stock_applied_at->timezone('Asia/Jakarta')->format('d M Y H:i') }}</span>
                    @endif
                    <a href="{{ route('admin.stock-procurements.show', $procurement->id) }}" class="font-semibold text-amber-400">Buka PO</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-300">
                        <thead class="border-b border-white/10 text-xs uppercase text-slate-400">
                            <tr><th class="p-3">Produk dan varian</th><th class="p-3">Dipesan</th><th class="p-3">Diterima</th>
                                <th class="p-3">Sisa</th><th class="p-3">Modal per unit</th><th class="p-3">Nilai PO</th></tr>
                        </thead>
                        <tbody class="divide-y divide-white/5">
                            @foreach($procurement->items as $item)
                                @php
                                    $reference = $procurement->id.':'.$item->produk_id.':'.$item->jenis_lengan;
                                    $received = $receipts->get($reference, $procurement->status === 'stock_applied' ? null : 0);
                                @endphp
                                <tr>
                                    <td class="p-3">
                                        {{ $item->produk?->nama_produk ?? 'Produk #'.$item->produk_id }}
                                        <small class="block">{{ $sleeves[$item->jenis_lengan] ?? $item->jenis_lengan }}</small>
                                    </td>
                                    <td class="p-3">
                                        {{ $item->total_qty }}
                                        <small class="block">
                                            @foreach($item->sizeQuantities() as $size => $qty)
                                                @if($qty)<span class="mr-2 whitespace-nowrap">{{ $size }}: {{ $qty }}</span>@endif
                                            @endforeach
                                        </small>
                                    </td>
                                    <td class="p-3">{{ $received ?? 'Belum tercatat' }}</td>
                                    <td class="p-3">{{ $received === null ? '—' : max(0, $item->total_qty - $received) }}</td>
                                    <td class="whitespace-nowrap p-3">{{ $item->unit_cost === null ? 'Belum dicatat' : 'Rp '.number_format($item->unit_cost, 2, ',', '.') }}</td>
                                    <td class="whitespace-nowrap p-3">{{ $item->unit_cost === null ? '—' : 'Rp '.number_format($item->unit_cost * $item->total_qty, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <p class="py-5 text-center text-slate-400">Belum ada PO sesuai filter.</p>
        @endforelse
        {{ $procurements->links() }}
    </div>
</section>
