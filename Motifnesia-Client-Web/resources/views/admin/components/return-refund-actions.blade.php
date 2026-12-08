@if($stage === 'processing_refund')
    <form action="{{ route('admin.refunds.store', $return->id) }}" method="POST" enctype="multipart/form-data"
          class="space-y-3 border-t border-white/10 pt-4">
        @csrf
        <h3 class="font-bold text-white">Catat Bukti Transfer</h3>
        <p class="text-sm text-slate-300">Isi setelah dana ditransfer kepada pelanggan melalui kanal eksternal.</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-300">
                Tanggal transfer
                <input name="refunded_at" type="date" max="{{ today('Asia/Jakarta')->toDateString() }}" required
                       class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white">
            </label>
            <label class="block text-sm font-semibold text-slate-300">
                Referensi transfer
                <input name="refund_reference" maxlength="100" required
                       class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white">
            </label>
        </div>
        <label class="block text-sm font-semibold text-slate-300">
            Foto bukti transfer (JPG atau PNG, maks. 2 MB)
            <input type="file" name="refund_proof" accept="image/jpeg,image/png" required class="mt-1 block w-full rounded-lg border border-white/10 p-2 text-slate-100">
        </label>
        <button class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-900 hover:bg-amber-300">Simpan Bukti Transfer</button>
    </form>
@elseif($return->refund_proof)
    <p class="text-sm text-slate-300">Transfer {{ $return->refunded_at->format('d/m/Y') }} · Referensi {{ $return->refund_reference }}</p>
    <x-return-proof-gallery :sources="[route('admin.returns.proof', [$return->id, 'refund'])]" label="Lihat Bukti Transfer" />
@endif
