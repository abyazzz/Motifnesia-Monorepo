@extends('admin.layouts.mainLayout')

@section('title', 'Pemeriksaan Retur')

@section('content')
    <x-return-feedback />
    <div class="space-y-4">
        @forelse($returns as $return)
            @include('admin.components.returnCard', ['mode' => 'gudang'])
        @empty
            <p class="glass-card rounded-2xl p-5 text-slate-300">Belum ada retur yang sudah mengirim bukti paket atau diperiksa Gudang.</p>
        @endforelse
        {{ $returns->links() }}
    </div>
@endsection
