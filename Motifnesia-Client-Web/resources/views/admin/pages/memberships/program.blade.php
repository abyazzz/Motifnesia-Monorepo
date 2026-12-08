@extends('admin.layouts.mainLayout')

@section('title', 'Program Membership')

@section('content')
<div class="space-y-6">
    <a class="text-amber-400 underline" href="{{ route('admin.memberships.index') }}">Daftar Member</a>
    <x-return-feedback />

    <form method="POST" action="{{ route('admin.membership-program.tiers') }}" class="glass-card space-y-4 rounded-2xl p-5">
        @csrf
        @method('PUT')
        <h2 class="text-xl font-semibold text-white">Level membership gratis</h2>
        <div class="grid gap-4 lg:grid-cols-3">
            @foreach($tiers as $tier)
                @php($prefix = 'tiers['.$tier->code.']')
                <fieldset class="space-y-3 rounded-xl border border-white/10 p-3">
                    <legend class="px-2 font-semibold text-amber-400">{{ $tier->name }}</legend>
                    <label class="block">Nama level
                        <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="{{ $prefix }}[name]" maxlength="60" value="{{ $tier->name }}" required>
                    </label>
                    @if($tier->code !== 'bronze')
                        <label class="block">Ambang total belanja (Rp)
                            <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="{{ $prefix }}[minimum_spending]" type="number" min="1" value="{{ $tier->minimum_spending }}" required>
                        </label>
                    @endif
                    <label class="block">Diskon member (%)
                        <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="{{ $prefix }}[discount_percent]" type="number" min="0" max="95" value="{{ $tier->discount_percent }}" required>
                    </label>
                    <label class="block">Belanja per poin dasar (Rp)
                        <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="{{ $prefix }}[rupiah_per_point]" type="number" min="1" value="{{ $tier->rupiah_per_point }}" required>
                    </label>
                    <label class="block">Pengali poin
                        <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="{{ $prefix }}[points_multiplier]" type="number" min="0.01" max="10" step="0.01" value="{{ $tier->points_multiplier }}" required>
                    </label>
                </fieldset>
            @endforeach
        </div>
        <button class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-slate-900">Simpan Aturan Level</button>
    </form>

    <section class="glass-card space-y-4 rounded-2xl p-5">
        <h2 class="text-xl font-semibold text-white">Paket berbayar</h2>
        <p class="text-sm text-slate-400">Pelanggan membayar sekali untuk setiap periode. Perubahan paket berlaku pada pembelian baru.</p>
        @foreach($plans as $plan)
            @include('admin.pages.memberships.plan-form', ['plan' => $plan])
        @endforeach
        <details class="rounded-xl border border-white/10 p-3">
            <summary class="cursor-pointer font-semibold text-amber-400">Tambah Paket</summary>
            @include('admin.pages.memberships.plan-form', ['plan' => null])
        </details>
    </section>
    @if($purchases->isNotEmpty())
        <section class="glass-card space-y-2 rounded-2xl p-5">
            <h2 class="text-xl font-semibold text-white">Pembayaran paket terbaru</h2>
            <ul class="space-y-2 divide-y divide-white/10">
                @foreach($purchases as $purchase)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span>{{ $purchase->order_number }} · {{ $purchase->plan_name }} · Rp{{ number_format($purchase->total_bayar, 0, ',', '.') }}</span>
                        <span>{{ match($purchase->payment_status) {
                            'verified' => 'Lunas',
                            'expired' => 'Kedaluwarsa',
                            'payment_review' => 'Perlu Ditinjau',
                            default => 'Menunggu Pembayaran',
                        } }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
@endsection
