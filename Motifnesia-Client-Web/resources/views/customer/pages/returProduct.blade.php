@extends('customer.layouts.mainLayout')

@section('container')
<div class="mx-auto w-full max-w-3xl px-4 pb-12 pt-24" style="color:var(--customer-text)">
    <a href="{{ route('customer.returns.index') }}" class="text-sm underline">Retur Saya</a>
    <h1 class="my-2 font-serif text-3xl font-bold">Ajukan Retur Produk</h1>
    <p class="mb-5" style="color:var(--customer-muted)">Jelaskan masalah pada produk dan lampirkan foto bukti.</p>
    <x-return-feedback />

    <section class="mb-4 rounded-2xl border p-5" style="background:var(--customer-surface);border-color:var(--customer-border)">
        <h2 class="mb-3 font-semibold">Informasi Produk</h2>
        <div class="flex items-center gap-4">
            <img src="{{ $orderItem->produk->image_url }}" alt="" class="h-20 w-20 rounded-xl object-cover">
            <div>
                <p class="font-semibold">{{ $orderItem->nama_produk ?: $orderItem->produk->nama_produk }}</p>
                <p class="text-sm" style="color:var(--customer-muted)">Lengan {{ ucfirst($orderItem->jenis_lengan) }} · Ukuran {{ $orderItem->ukuran }} · {{ $orderItem->qty }} pcs</p>
                <p class="text-sm">Rp {{ number_format($orderItem->harga, 0, ',', '.') }} / pcs · Pesanan {{ $order->order_number ?: '#'.$order->id }}</p>
            </div>
        </div>
    </section>

    <form action="{{ route('customer.returns.store') }}" method="POST" enctype="multipart/form-data"
          class="space-y-5 rounded-2xl border p-5" style="background:var(--customer-surface);border-color:var(--customer-border)">
        @csrf
        <input type="hidden" name="order_item_id" value="{{ $orderItem->id }}">
        <div>
            <label for="return-reason" class="mb-2 block font-semibold">Alasan Retur</label>
            <select name="reason" id="return-reason" required class="w-full rounded-lg border p-3"
                    style="color:var(--customer-text);background:var(--customer-surface-2);border-color:var(--customer-border)">
                <option value="">Pilih alasan</option>
                @foreach(['Ukuran tidak sesuai', 'Barang rusak/cacat', 'Salah kirim produk', 'Tidak sesuai deskripsi', 'Berubah pikiran', 'Lainnya'] as $reason)
                    <option value="{{ $reason }}" @selected(old('reason') === $reason)>{{ $reason }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="return-description" class="mb-2 block font-semibold">Keterangan Tambahan</label>
            <textarea id="return-description" name="description" rows="4" maxlength="1000" class="w-full rounded-lg border p-3"
                      style="color:var(--customer-text);background:var(--customer-surface-2);border-color:var(--customer-border)">{{ old('description') }}</textarea>
        </div>
        <div>
            <label for="return-photos" class="mb-2 block font-semibold">Foto Bukti</label>
            <p id="return-photo-help" class="mb-2 text-sm" style="color:var(--customer-muted)">
                Unggah 1–3 foto JPG atau PNG, maksimal 2 MB per foto. Pastikan kerusakan, cacat, atau ketidaksesuaian produk terlihat jelas.
            </p>
            <input id="return-photos" type="file" name="photos[]" accept="image/jpeg,image/png" multiple required
                   aria-describedby="return-photo-help" class="block w-full rounded-lg border p-3 text-sm"
                   style="border-color:var(--customer-border)">
        </div>
        <button type="submit" class="rounded-xl bg-amber-400 px-5 py-3 font-bold text-slate-900 hover:bg-amber-300">Ajukan Retur</button>
    </form>

    <script>
        const returnPhotos = document.getElementById('return-photos');
        returnPhotos.addEventListener('change', () => {
            returnPhotos.setCustomValidity(returnPhotos.files.length > 3 ? 'Pilih maksimal tiga foto.' : '');
            returnPhotos.reportValidity();
        });
    </script>
</div>
@endsection
