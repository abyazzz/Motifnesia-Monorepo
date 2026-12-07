@extends('admin.layouts.mainLayout')

@section('title', 'Laporan Gudang')

@section('content')
@php
    $isProcurementReport = request('tab') === 'procurements';
    $metrics = $isProcurementReport
        ? collect($statusLabels)->mapWithKeys(fn ($label, $status) => [$label => $stats->get($status, 0)])
        : [
            'Produk' => $matrix->count(),
            'Stok gudang' => $matrix->sum(fn ($row) => $row['sizes']->sum('warehouse')),
            'Stok sistem' => $matrix->sum(fn ($row) => $row['sizes']->sum('system')),
            'Produk dengan selisih' => $matrix->filter(fn ($row) => $row['sizes']->contains(fn ($size) => $size['difference'] != 0))->count(),
        ];
@endphp

<div class="space-y-4">
    <h3 class="text-lg font-semibold">{{ $isProcurementReport ? 'Ringkasan Pengadaan' : 'Ringkasan Persediaan' }}</h3>
    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach($metrics as $label => $value)
            <div class="glass-card rounded-2xl p-4">
                <dt class="text-sm text-slate-400">{{ $label }}</dt>
                <dd class="text-2xl font-bold">{{ number_format($value, 0, ',', '.') }}</dd>
            </div>
        @endforeach
    </dl>
    <a class="inline-block text-sm font-semibold text-amber-400 hover:underline"
        href="{{ $isProcurementReport ? route('admin.stock-procurements.index') : route('admin.warehouse.index') }}">
        {{ $isProcurementReport ? 'Lihat daftar pengadaan' : 'Lihat rincian stok dan mutasi' }}
    </a>
</div>
@endsection
