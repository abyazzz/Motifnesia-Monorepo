@extends('admin.layouts.mainLayout')

@section('title', 'Kelola Retur')

@section('content')
    <x-return-feedback />
    <nav aria-label="Filter status retur" class="glass-card mb-5 flex flex-wrap gap-2 rounded-xl p-2">
        @foreach($counts as $status => $count)
            <a href="{{ route('admin.returns.index', ['status' => $status]) }}"
               @if($currentFilter === $status) aria-current="page" @endif
               class="rounded-lg px-3 py-2 text-sm font-semibold {{ $currentFilter === $status ? 'bg-amber-400 text-slate-900' : 'text-slate-200 hover:bg-white/5' }}">
                {{ $status === 'all' ? 'Semua' : $status }} ({{ $count }})
            </a>
        @endforeach
    </nav>
    <div class="space-y-4">
        @forelse($returns as $return)
            @include('admin.components.returnCard')
        @empty
            <p class="glass-card rounded-2xl p-5 text-slate-300">Tidak ada pengajuan retur untuk filter ini.</p>
        @endforelse
        {{ $returns->links() }}
    </div>
@endsection
