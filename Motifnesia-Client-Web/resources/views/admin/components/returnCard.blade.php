@php
    $mode = $mode ?? 'kasir';
    $stage = $return->return_stage;
    $photos = array_map(fn ($id) => route('admin.returns.proof', [$return->id, 'return', $id]), $return->photo_ids);
    if (! $photos && $return->photo_proof) $photos[] = route('admin.returns.proof', [$return->id, 'return']);
@endphp
<article class="glass-card space-y-4 rounded-2xl p-5">
    <header class="flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 class="font-bold text-white">Retur #{{ $return->id }}</h2>
            <p class="text-sm text-slate-400">{{ $return->created_at->format('d/m/Y H:i') }} · Pesanan #{{ $return->order_id }}</p>
        </div>
        <span class="rounded-full border border-amber-500/60 px-3 py-1 text-sm font-semibold text-slate-100">{{ $return->stage_label }}</span>
    </header>

    <p class="text-sm text-slate-300">Pelanggan <strong>{{ $return->user->name }}</strong> · {{ $return->user->email }}</p>
    <div class="flex flex-wrap items-center gap-4 rounded-xl bg-slate-900/50 p-3">
        <img src="{{ $return->produk->image_url }}" alt="" class="h-16 w-16 rounded-lg object-cover">
        <div class="flex-1">
            <p class="font-bold text-white">{{ $return->orderItem->nama_produk ?: $return->produk->nama_produk }}</p>
            <p class="text-sm text-slate-400">Lengan {{ ucfirst($return->orderItem->jenis_lengan) }} · Ukuran {{ $return->orderItem->ukuran }} · {{ $return->orderItem->qty }} pcs</p>
            <p class="text-sm font-semibold text-slate-100">Rp {{ number_format($return->orderItem->harga, 0, ',', '.') }} / pcs</p>
        </div>
        @if($mode === 'kasir')
            <div class="rounded-lg border border-white/10 px-3 py-2 text-sm text-slate-200">
                <span class="block">Stok sistem varian asli <strong>{{ $systemStocks[$return->id] }} pcs</strong></span>
                <span class="block">Kebutuhan pengganti {{ $return->orderItem->qty }} pcs</span>
                @if(! $return->produk->is_active)<span class="block text-slate-400">Produk diarsipkan</span>@endif
            </div>
        @endif
    </div>

    <dl class="grid gap-3 text-sm sm:grid-cols-2">
        <div><dt class="font-semibold text-slate-300">Alasan</dt><dd class="text-white">{{ $return->reason }}</dd></div>
        <div><dt class="font-semibold text-slate-300">Keterangan</dt><dd class="break-words text-white">{{ $return->description ?: '—' }}</dd></div>
        @if($return->admin_note)
            <div><dt class="font-semibold text-slate-300">Catatan Kasir</dt><dd class="break-words text-white">{{ $return->admin_note }}</dd></div>
        @endif
        @if($return->inspection_note)
            <div><dt class="font-semibold text-slate-300">Hasil pemeriksaan Gudang</dt><dd class="break-words text-white">{{ $return->inspection_note }}</dd></div>
        @endif
        @if($return->received_at)
            <div><dt class="font-semibold text-slate-300">Paket retur diterima</dt><dd class="text-white">{{ $return->received_qty }} pcs · {{ $return->received_at->format('d/m/Y H:i') }}</dd></div>
        @endif
        @if($stage !== 'legacy_review' && $return->action_type === 'Refund' && $return->refund_status !== 'Belum')
            <div><dt class="font-semibold text-slate-300">Nominal refund</dt><dd class="text-white">Rp {{ number_format($return->refund_amount, 0, ',', '.') }}</dd></div>
        @endif
        @if($return->replacementProduct)
            <div>
                <dt class="font-semibold text-slate-300">Produk pengganti</dt>
                <dd class="text-white">{{ $return->replacementProduct->nama_produk }} · Lengan {{ ucfirst($return->replacement_sleeve) }} · {{ $return->replacement_size }}</dd>
            </div>
        @endif
        @if($return->replacement_carrier)
            <div>
                <dt class="font-semibold text-slate-300">Pengiriman pengganti</dt>
                <dd class="text-white">{{ $return->replacement_carrier }}{{ $return->replacement_tracking_number ? ' · Resi '.$return->replacement_tracking_number : '' }}</dd>
            </div>
        @endif
    </dl>

    @if($mode !== 'finance')
        <div class="flex flex-wrap gap-2 text-slate-200">
            <x-return-proof-gallery :sources="$photos" />
            @if($return->courier_photo)
                <x-return-proof-gallery :sources="[route('admin.returns.proof', [$return->id, 'courier'])]" label="Lihat Foto Paket Retur" />
            @endif
        </div>
        @if($return->courier_note)
            <p class="break-words text-sm text-slate-300">Catatan pengiriman paket retur · {{ $return->courier_note }}</p>
        @endif
    @endif

    @if($mode === 'kasir' && in_array($stage, ['request_submitted', 'legacy_review'], true))
        @php($hasOriginal = $canReplaceOriginal[$return->id])
        <form action="{{ route('admin.returns.updateStatus', $return->id) }}" method="POST" class="space-y-3 border-t border-white/10 pt-4">
            @csrf
            <label class="block text-sm font-semibold text-slate-300">
                Catatan keputusan (opsional)
                <textarea name="admin_note" maxlength="500" rows="2"
                          class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white">{{ old('admin_note') }}</textarea>
            </label>
            <div class="flex flex-wrap gap-2">
                <button name="decision" value="approve"
                        class="rounded-lg px-4 py-2 text-sm font-bold {{ $hasOriginal ? 'bg-emerald-700 text-white hover:bg-emerald-800' : 'bg-amber-400 text-slate-900 hover:bg-amber-300' }}">
                    {{ $hasOriginal ? 'Setujui Penukaran' : 'Setujui & Kirim Opsi Penukaran atau Refund' }}
                </button>
                <button name="decision" value="reject" class="rounded-lg border border-red-500 px-4 py-2 text-sm font-semibold text-slate-100 hover:bg-red-500/10">Tolak</button>
            </div>
        </form>
    @elseif($mode === 'kasir' && $stage === 'awaiting_resolution_choice')
        <p class="border-t border-white/10 pt-4 text-sm text-slate-300">Opsi penyelesaian sudah dikirim ke halaman Retur Saya milik pelanggan.</p>
    @endif

    @if($mode === 'gudang')
        @include('admin.components.return-warehouse-actions')
    @endif
    @if($mode === 'finance')
        @include('admin.components.return-refund-actions')
    @endif
</article>
