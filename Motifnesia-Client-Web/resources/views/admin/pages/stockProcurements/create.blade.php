@extends('admin.layouts.mainLayout')

@section('title', 'Buat Pengadaan Stok')

@section('content')
<div class="space-y-6">
    @if(session('error'))
        <div class="bg-red-500/10 border border-red-500/20 text-red-300 p-4 rounded-xl font-semibold">{{ session('error') }}</div>
    @endif

    @if($errors->any())
        <div class="bg-red-500/10 border border-red-500/20 text-red-300 p-4 rounded-xl">
            @foreach($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="glass-card rounded-3xl p-6">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <p class="text-xs uppercase tracking-[0.18em] text-amber-300 font-bold">Procurement Order</p>
                <h1 class="text-3xl font-extrabold text-white mt-1">Buat Pengadaan Stok</h1>
                <p class="text-sm text-slate-400 mt-2">Isi jumlah untuk setiap jenis lengan dan ukuran yang dipesan.</p>
            </div>
            <a href="{{ route('admin.stock-procurements.index') }}" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white/5 hover:bg-white/10 text-slate-200 border border-white/10 font-bold transition-colors">
                <i class="ri-arrow-left-line"></i> Kembali
            </a>
        </div>
    </div>

    <form id="procurementForm" action="{{ route('admin.stock-procurements.store') }}" method="POST" class="space-y-6">
        @csrf
        <div class="glass-card rounded-3xl overflow-hidden">
            <div class="p-5 border-b border-white/10 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-extrabold text-white">Produk Pengadaan</h2>
                    <p class="text-sm text-slate-400 mt-1">Jumlah yang kosong dihitung 0.</p>
                </div>
                <div class="relative">
                    <i class="ri-search-line absolute left-3 top-1/2 -translate-y-1/2 text-slate-500"></i>
                    <input type="text" id="procurementProductSearch" class="w-full md:w-72 pl-10 pr-4 py-3 bg-slate-900 border border-white/10 rounded-xl text-white focus:outline-none" placeholder="Cari produk...">
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left text-sm text-slate-300">
                    <thead class="text-xs uppercase bg-slate-800/50 text-slate-400 border-b border-white/5">
                        <tr>
                            <th class="px-6 py-4 font-bold min-w-[280px]">Produk</th>
                            <th class="whitespace-nowrap px-4 py-4">Jenis Lengan</th>
                            @foreach($sizes as $size)
                                <th class="px-3 py-4 text-center font-bold">{{ $size }}</th>
                            @endforeach
                            <th class="px-6 py-4 text-center font-bold">Total</th>
                            <th class="whitespace-nowrap px-4 py-4">Modal per unit (opsional)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/5">
                        @forelse($products as $product)
                            @foreach($sleeves as $sleeve => $label)
                                <tr class="procurement-product-row hover:bg-white/[0.03] transition-colors" data-product-name="{{ strtolower($product->nama_produk . ' ' . $product->sku) }}">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            <img src="{{ $product->image_url }}" alt="{{ $product->nama_produk }}" class="w-14 h-14 rounded-xl object-cover bg-white/5 border border-white/10">
                                            <div class="min-w-0">
                                                <div class="font-extrabold text-white truncate">{{ $product->nama_produk }}</div>
                                                <div class="text-xs text-slate-500">{{ $product->sku ?: 'SKU belum ada' }}</div>
                                                <div class="text-xs text-slate-400 mt-1">Stok sistem: {{ $product->stok }} pcs</div>
                                            </div>
                                        </div>
                                    </td>
                                    <th scope="row" class="whitespace-nowrap px-4 py-4 font-semibold">{{ $label }}</th>
                                    @foreach($sizes as $size)
                                        @php $field = 'qty_' . strtolower($size); @endphp
                                        <td class="px-3 py-4">
                                            <input type="number" min="0" max="1000000" name="items[{{ $product->id }}][{{ $sleeve }}][{{ $field }}]" aria-label="{{ $product->nama_produk }} {{ $label }} ukuran {{ $size }}" value="{{ old('items.' . $product->id . '.' . $sleeve . '.' . $field, 0) }}" class="procurement-qty w-24 px-3 py-2 text-center bg-slate-900 border border-white/10 rounded-xl text-white focus:outline-none" data-row="{{ $product->id }}-{{ $sleeve }}" placeholder="0">
                                            <div class="text-[11px] text-slate-500 mt-1 text-center">Stok {{ (int) ($product->variant_stocks[$sleeve][$size] ?? 0) }}</div>
                                        </td>
                                    @endforeach
                                    <td class="px-6 py-4 text-center">
                                        <span class="procurement-row-total inline-flex min-w-14 justify-center px-3 py-2 rounded-xl bg-white/5 text-white font-extrabold border border-white/10" data-row-total="{{ $product->id }}-{{ $sleeve }}">0</span>
                                    </td>
                                    <td class="px-4 py-4">
                                        <input type="number" min="0" max="1000000000" step="0.01" name="items[{{ $product->id }}][{{ $sleeve }}][unit_cost]"
                                               aria-label="Modal per unit {{ $product->nama_produk }} {{ $label }}"
                                               value="{{ old('items.' . $product->id . '.' . $sleeve . '.unit_cost') }}"
                                               class="procurement-cost w-40 rounded-xl border border-white/10 bg-slate-900 px-3 py-2 text-white" placeholder="Rp">
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-16 text-center text-slate-500">Produk aktif belum tersedia.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="glass-card rounded-3xl p-6 space-y-4">
            <div class="flex items-center justify-between gap-4">
                <span class="text-sm font-bold text-slate-300">Total Qty Pengadaan</span>
                <span class="text-xl font-extrabold text-amber-400"><span id="procurementGrandTotal" aria-live="polite">0</span> pcs</span>
            </div>
            <div>
                <label for="procurementNote" class="block text-sm font-bold text-slate-300 mb-2">Catatan Pengadaan</label>
                <textarea id="procurementNote" name="note" rows="3" maxlength="1000"
                    class="w-full px-4 py-3 bg-slate-900 border border-white/10 rounded-xl text-white focus:outline-none"
                    placeholder="Contoh: Restock koleksi batik pria minggu ini">{{ old('note') }}</textarea>
            </div>
        </div>

        <div class="flex flex-col md:flex-row md:items-center md:justify-end gap-3">
            <a href="{{ route('admin.stock-procurements.index') }}" class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-white/5 hover:bg-white/10 text-slate-200 border border-white/10 font-bold transition-colors">
                Batal
            </a>
            <button type="submit" id="createProcurement" class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 font-extrabold disabled:cursor-not-allowed disabled:opacity-50">
                <i class="ri-add-line" aria-hidden="true"></i> Buat Pengadaan
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const qtyInputs = document.querySelectorAll('.procurement-qty');
    const costInputs = document.querySelectorAll('.procurement-cost');
    const grandTotal = document.getElementById('procurementGrandTotal');
    const searchInput = document.getElementById('procurementProductSearch');
    const form = document.getElementById('procurementForm');
    const createButton = document.getElementById('createProcurement');

    function updateTotals() {
        const totals = {};
        let grand = 0;

        qtyInputs.forEach((input) => {
            const row = input.dataset.row;
            const value = Math.max(0, parseInt(input.value || '0', 10));
            totals[row] = (totals[row] || 0) + value;
            grand += value;
        });

        document.querySelectorAll('.procurement-row-total').forEach((target) => {
            target.textContent = totals[target.dataset.rowTotal] || 0;
        });

        grandTotal.textContent = grand;
        createButton.disabled = grand === 0;
    }

    qtyInputs.forEach((input) => input.addEventListener('input', updateTotals));
    updateTotals();
    form.addEventListener('submit', () => {
        createButton.disabled = true;
        qtyInputs.forEach(input => {
            if (!Number(input.value)) input.disabled = true;
        });
        costInputs.forEach(input => {
            if (input.value === '') input.disabled = true;
        });
    });
    window.addEventListener('pageshow', () => {
        qtyInputs.forEach(input => input.disabled = false);
        costInputs.forEach(input => input.disabled = false);
        updateTotals();
    });

    searchInput?.addEventListener('input', () => {
        const keyword = searchInput.value.trim().toLowerCase();
        document.querySelectorAll('.procurement-product-row').forEach((row) => {
            row.style.display = row.dataset.productName.includes(keyword) ? '' : 'none';
        });
    });
});
</script>
@endpush
