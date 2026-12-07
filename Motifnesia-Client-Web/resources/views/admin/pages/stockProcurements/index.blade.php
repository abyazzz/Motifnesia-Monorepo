@extends('admin.layouts.mainLayout')

@section('title', 'Pengadaan Stok')

@section('content')
@php
    $ranks = array_flip(array_keys($manualStatuses));
@endphp
<div class="space-y-5">
    @if(session('success'))
        <div class="glass-card rounded-xl p-4 text-sm">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error') || $errors->any())
        <div role="alert" class="bg-red-500/10 border border-red-500/20 text-red-400 p-4 rounded-xl">
            {{ session('error') ?: $errors->first() }}
        </div>
    @endif

    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-extrabold text-white">Daftar Pengadaan</h1>
        <a href="{{ route('admin.stock-procurements.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-amber-500 px-5 py-3 font-extrabold text-slate-950 transition-colors hover:bg-amber-400">
            <i class="ri-add-line"></i> Buat Pengadaan
        </a>
    </div>

    <div class="glass-card overflow-hidden rounded-3xl">
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left text-sm text-slate-300">
                <thead class="bg-slate-800/50 text-xs uppercase text-slate-400">
                    <tr>
                        <th scope="col" class="px-5 py-4">No.</th>
                        <th scope="col" class="px-5 py-4">Waktu Pengadaan</th>
                        <th scope="col" class="px-5 py-4 text-right">Total Qty</th>
                        <th scope="col" class="px-5 py-4">Status</th>
                        <th scope="col" class="px-5 py-4">Aksi</th>
                        <th scope="col" class="whitespace-nowrap px-5 py-4">Dokumen PO</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @forelse($procurements as $procurement)
                        @php
                            $applied = $procurement->status === 'stock_applied' || $procurement->stock_applied_at;
                            $current = $applied ? 'arrived' : $procurement->status;
                        @endphp
                        <tr>
                            <td class="px-5 py-4">
                                <a class="font-bold text-amber-500 hover:underline"
                                    href="{{ route('admin.stock-procurements.show', $procurement->id) }}"
                                    aria-label="Detail pengadaan {{ $procurement->id }}">{{ $procurement->id }}</a>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <time datetime="{{ $procurement->created_at->toIso8601String() }}">
                                    {{ $procurement->created_at->timezone('Asia/Jakarta')->format('H:i · d/m/Y') }} WIB
                                </time>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-right font-bold">{{ $procurement->total_qty }} pcs</td>
                            <td class="px-5 py-4">
                                <form action="{{ route('admin.stock-procurements.status', $procurement->id) }}" method="POST">
                                    @csrf
                                    <select name="status" aria-label="Status pengadaan {{ $procurement->id }}"
                                        data-procurement-status @disabled($applied)
                                        class="rounded-xl border border-white/10 bg-slate-900 px-3 py-2 text-sm text-white">
                                        @foreach($manualStatuses as $status => $label)
                                            <option value="{{ $status }}" @selected($status === $current)
                                                @disabled($ranks[$status] < ($ranks[$current] ?? 0))>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @unless($applied)
                                        <noscript><button type="submit">Simpan Status</button></noscript>
                                    @endunless
                                </form>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                @if($applied)
                                    <span class="font-semibold text-emerald-400">Sudah diterapkan</span>
                                @else
                                    <form action="{{ route('admin.stock-procurements.apply-stock', $procurement->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" @disabled($current !== 'arrived')
                                            class="rounded-xl bg-amber-500 px-3 py-2 font-bold text-slate-950 hover:bg-amber-400 disabled:cursor-not-allowed disabled:opacity-40">
                                            Terapkan ke Stok Gudang
                                        </button>
                                    </form>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('admin.stock-procurements.po', ['stockProcurement' => $procurement->id, 'preview' => 1]) }}"
                                        target="_blank" rel="noopener"
                                        aria-label="Review PDF pengadaan {{ $procurement->id }} (tab baru)"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-3 py-2 font-semibold text-slate-200 hover:bg-white/10">
                                        <i class="ri-file-search-line" aria-hidden="true"></i> Review PDF
                                    </a>
                                    <a href="{{ route('admin.stock-procurements.po', $procurement->id) }}"
                                        aria-label="Unduh PDF pengadaan {{ $procurement->id }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 px-3 py-2 font-semibold text-slate-200 hover:bg-white/10">
                                        <i class="ri-download-2-line" aria-hidden="true"></i> Unduh PDF
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-10 text-center text-slate-500">Belum ada pengadaan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($procurements->hasPages())
            <div class="p-4">{{ $procurements->withQueryString()->links() }}</div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-procurement-status]').forEach(select =>
        select.addEventListener('change', () => select.form.requestSubmit())
    );
</script>
@endpush
