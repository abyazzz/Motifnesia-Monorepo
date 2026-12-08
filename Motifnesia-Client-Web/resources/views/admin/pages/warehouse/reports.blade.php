@extends('admin.layouts.mainLayout')

@section('title', 'Laporan Gudang')

@section('content')
<div class="space-y-5">
    @if($errors->any())
        <p role="alert" class="rounded-xl border border-red-500/20 p-4 text-red-300">{{ $errors->first() }}</p>
    @endif

    <form method="GET" action="{{ route('admin.warehouse-reports.index') }}" class="glass-card flex flex-wrap items-end gap-3 rounded-2xl p-4">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @include('admin.components.report-period', ['filters' => $filters])
        @if($tab === 'inventory')
            <label class="grid gap-1 text-sm text-slate-300">
                Produk
                <select name="product_id" class="max-w-60 rounded-xl border border-white/10 bg-slate-900 p-2 text-white">
                    <option value="">Semua produk</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" @selected((int) ($filters['product_id'] ?? 0) === $product->id)>{{ $product->nama_produk }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex min-h-9 items-center gap-2 text-sm text-slate-200">
                <input name="low_only" type="checkbox" value="1" @checked($filters['low_only'] ?? false)> Saldo stok rendah
            </label>
        @else
            <label class="grid gap-1 text-sm text-slate-300">
                Status PO
                <select name="status" class="rounded-xl border border-white/10 bg-slate-900 p-2 text-white">
                    <option value="">Semua status</option>
                    @foreach($statusLabels as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <button class="rounded-xl bg-amber-400 px-4 py-2 font-bold text-slate-950">Terapkan</button>
    </form>

    @if($tab === 'procurements')
        @include('admin.pages.warehouse.report-procurements')
    @else
        @include('admin.pages.warehouse.report-inventory')
    @endif
</div>
@endsection
