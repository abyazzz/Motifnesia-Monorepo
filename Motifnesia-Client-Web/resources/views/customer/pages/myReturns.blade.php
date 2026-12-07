@extends('customer.layouts.mainLayout')

@section('container')
<div class="mx-auto w-full max-w-4xl px-4 pb-12 pt-24" style="color:var(--customer-text)">
    <a href="{{ route('customer.profile.index') }}" class="text-sm underline">Profil dan Pesanan</a>
    <h1 class="my-2 font-serif text-3xl font-bold">Retur Saya</h1>
    <p class="mb-6" style="color:var(--customer-muted)">Cek status pengajuan dan langkah yang perlu Anda lakukan.</p>
    <x-return-feedback />

    <div class="space-y-4">
        @forelse($returns as $return)
            @php
                $stage = $return->return_stage;
                $photos = array_map(fn ($id) => route('customer.returns.proof', [$return->id, 'return', $id]), $return->photo_ids);
                if (! $photos && $return->photo_proof) $photos[] = route('customer.returns.proof', [$return->id, 'return']);
            @endphp
            <article class="space-y-4 rounded-2xl border p-5" style="background:var(--customer-surface);border-color:var(--customer-border)">
                <header class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 class="text-lg font-bold">Retur #{{ $return->id }}</h2>
                        <p class="text-sm" style="color:var(--customer-muted)">{{ $return->created_at->format('d/m/Y H:i') }} · Pesanan #{{ $return->order_id }}</p>
                    </div>
                    <span class="rounded-full border border-amber-500/60 px-3 py-1 text-sm font-semibold">{{ $return->stage_label }}</span>
                </header>

                <div class="flex items-center gap-4">
                    <img src="{{ $return->produk->image_url }}" alt="" class="h-16 w-16 rounded-lg object-cover">
                    <div>
                        <p class="font-semibold">{{ $return->orderItem->nama_produk ?: $return->produk->nama_produk }}</p>
                        <p class="text-sm">Lengan {{ ucfirst($return->orderItem->jenis_lengan) }} · Ukuran {{ $return->orderItem->ukuran }} · {{ $return->orderItem->qty }} pcs</p>
                    </div>
                </div>

                <dl class="grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-sm font-semibold">Alasan retur</dt><dd>{{ $return->reason }}</dd></div>
                    <div><dt class="text-sm font-semibold">Keterangan</dt><dd class="break-words">{{ $return->description ?: '—' }}</dd></div>
                    @if($return->admin_note)
                        <div><dt class="text-sm font-semibold">Catatan Kasir</dt><dd class="break-words">{{ $return->admin_note }}</dd></div>
                    @endif
                    @if($return->inspection_note)
                        <div><dt class="text-sm font-semibold">Hasil pemeriksaan Gudang</dt><dd class="break-words">{{ $return->inspection_note }}</dd></div>
                    @endif
                </dl>

                <div class="flex flex-wrap gap-2">
                    <x-return-proof-gallery :sources="$photos" label="Lihat Foto" />
                    @if($return->courier_photo)
                        <x-return-proof-gallery :sources="[route('customer.returns.proof', [$return->id, 'courier'])]" label="Lihat Foto Paket Retur" />
                    @endif
                </div>
                @if($return->courier_note)
                    <p class="break-words text-sm">Catatan pengiriman paket retur · {{ $return->courier_note }}</p>
                @endif

                @if($stage === 'awaiting_resolution_choice')
                    @include('customer.components.return-options', ['variants' => $alternatives[$return->id]])
                @endif

                @if($return->replacementProduct)
                    <div class="space-y-1 rounded-xl p-4" style="background:var(--customer-surface-2)">
                        <h3 class="font-semibold">Produk pengganti</h3>
                        <p>{{ $return->replacementProduct->nama_produk }} · Lengan {{ ucfirst($return->replacement_sleeve) }} · Ukuran {{ $return->replacement_size }}</p>
                        @if($return->replacement_carrier)
                            <p class="text-sm">Kurir {{ $return->replacement_carrier }}{{ $return->replacement_tracking_number ? ' · Resi '.$return->replacement_tracking_number : '' }}</p>
                        @endif
                    </div>
                @endif

                @if($stage !== 'legacy_review' && $return->action_type === 'Refund' && $return->refund_status !== 'Belum')
                    <div class="space-y-2 rounded-xl p-4" style="background:var(--customer-surface-2)">
                        <h3 class="font-semibold">Pengembalian dana · Rp {{ number_format($return->refund_amount, 0, ',', '.') }}</h3>
                        @if($return->refund_proof)
                            <p class="text-sm">{{ $return->refunded_at->format('d/m/Y') }} · Referensi {{ $return->refund_reference }}</p>
                            <x-return-proof-gallery :sources="[route('customer.returns.proof', [$return->id, 'refund'])]" label="Lihat Bukti Transfer" />
                        @elseif($return->refund_status === 'Selesai')
                            <p class="text-sm">Refund selesai. Bukti transfer belum tersedia untuk pengajuan lama ini.</p>
                        @else
                            <p class="text-sm">Menunggu pencatatan transfer oleh Finance setelah pemeriksaan paket retur.</p>
                        @endif
                    </div>
                @endif

                @if($stage === 'approved_waiting_courier')
                    <form method="POST" action="{{ route('customer.returns.courierProof', $return->id) }}" enctype="multipart/form-data"
                          class="space-y-3 rounded-xl p-4" style="background:var(--customer-surface-2)">
                        @csrf
                        <h3 class="font-semibold">Unggah Bukti Pengiriman Retur</h3>
                        <p class="text-sm">Hubungi Kasir melalui <a href="{{ route('customer.chat.index') }}" class="underline">Live Chat</a> untuk alamat retur Toko Viera. Setelah mengirim paket, unggah satu foto JPG atau PNG maksimal 2 MB.</p>
                        <label class="block text-sm font-semibold">
                            Foto paket
                            <input type="file" name="courier_photo" accept="image/jpeg,image/png" required class="mt-1 block w-full text-sm">
                        </label>
                        <label class="block text-sm font-semibold">
                            Catatan pengiriman (opsional)
                            <textarea name="courier_note" maxlength="500" rows="2" placeholder="Contoh: nama kurir dan nomor resi"
                                      class="mt-1 block w-full rounded-lg border border-current bg-transparent p-2">{{ old('courier_note') }}</textarea>
                        </label>
                        <button class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-900 hover:bg-amber-300">Kirim Bukti Paket</button>
                    </form>
                @endif
                @if($stage === 'request_submitted')
                    <form method="POST" action="{{ route('customer.returns.cancel', $return->id) }}" onsubmit="return confirm('Batalkan pengajuan retur ini?')">
                        @csrf
                        @method('PATCH')
                        <button class="rounded-lg px-3 py-2 text-sm underline hover:bg-amber-500/10">Batalkan Pengajuan</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="rounded-2xl border p-5" style="border-color:var(--customer-border)">Belum ada pengajuan retur. Anda bisa mengajukannya dari pesanan yang sudah dikonfirmasi sampai.</p>
        @endforelse
    </div>
    @if($returns->hasPages())
        <div class="mt-5">{{ $returns->links() }}</div>
    @endif
</div>
@endsection
