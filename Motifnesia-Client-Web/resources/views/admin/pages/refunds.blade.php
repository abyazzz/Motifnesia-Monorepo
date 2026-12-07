@extends('admin.layouts.mainLayout')

@section('title', 'Pengembalian Dana')

@section('content')
    <x-return-feedback />
    <div class="space-y-4">
        @forelse($returns as $return)
            @include('admin.components.returnCard', ['mode' => 'finance'])
        @empty
            <p class="glass-card rounded-2xl p-5 text-slate-300">Belum ada refund retur yang siap dicatat atau sudah dibayarkan.</p>
        @endforelse
        {{ $returns->links() }}
    </div>
@endsection
