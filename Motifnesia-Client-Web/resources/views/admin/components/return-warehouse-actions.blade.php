@if($stage === 'courier_proof_submitted')
    <form action="{{ route('admin.return-inspections.inspect', $return->id) }}" method="POST" class="space-y-3 border-t border-white/10 pt-4">
        @csrf
        <h3 class="font-bold text-white">Catat Penerimaan dan Pemeriksaan</h3>
        <label class="block text-sm font-semibold text-slate-300">
            Jumlah barang diterima
            <input name="received_qty" type="number" min="1" max="65535" required value="{{ $return->orderItem->qty }}"
                   class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white sm:w-40">
        </label>
        <label class="block text-sm font-semibold text-slate-300">
            Hasil pemeriksaan kondisi dan kecocokan barang dengan bukti
            <textarea name="inspection_note" maxlength="1000" rows="2" required
                      class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white"></textarea>
        </label>
        <label class="block text-sm font-semibold text-slate-300">
            Keputusan pemeriksaan
            <select name="result" required class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white">
                <option value="">Pilih hasil</option>
                <option value="accept">Retur diterima, barang tidak masuk stok jual</option>
                <option value="restock">Sesuai varian asli dan layak jual, masukkan ke stok</option>
                <option value="reject">Tidak sesuai pengajuan, tolak retur</option>
            </select>
        </label>
        <button class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-900 hover:bg-amber-300">Simpan Hasil Pemeriksaan</button>
    </form>
@elseif($stage === 'awaiting_replacement_shipment')
    <form action="{{ route('admin.return-inspections.dispatch', $return->id) }}" method="POST" class="space-y-3 border-t border-white/10 pt-4">
        @csrf
        <h3 class="font-bold text-white">Catat Pengiriman Produk Pengganti</h3>
        <div class="text-sm text-slate-300">
            <p>{{ $recipients[$return->id]['recipient_name'] }} · {{ $recipients[$return->id]['recipient_phone'] }}</p>
            <p class="break-words">{{ $recipients[$return->id]['address'] }}</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block text-sm font-semibold text-slate-300">
                Jasa pengiriman
                <input name="replacement_carrier" maxlength="80" required class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white">
            </label>
            <label class="block text-sm font-semibold text-slate-300">
                Nomor resi (opsional)
                <input name="replacement_tracking_number" maxlength="100" class="mt-1 block w-full rounded-lg border border-white/10 bg-slate-900 p-2 text-white">
            </label>
        </div>
        <button class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-900 hover:bg-amber-300">Catat Pengiriman</button>
    </form>
@endif
