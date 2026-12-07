@php
    $sectionLinks = match (true) {
        request()->routeIs('admin.memberships.*', 'admin.membership-rewards.*') => [
            ['Program, Member & Poin', route('admin.memberships.index'), request()->routeIs('admin.memberships.*')],
            ['Reward', route('admin.membership-rewards.index'), request()->routeIs('admin.membership-rewards.*')],
        ],
        request()->routeIs('admin.konten.*', 'admin.membership-broadcast.*') => [
            ['Konten', route('admin.konten.index'), request()->routeIs('admin.konten.*')],
            ['Broadcast', route('admin.membership-broadcast.index'), request()->routeIs('admin.membership-broadcast.*')],
        ],
        request()->routeIs('admin.warehouse.*', 'admin.stock-opname.*') => [
            ['Stok & Mutasi', route('admin.warehouse.index'), request()->routeIs('admin.warehouse.*')],
            ['Stock Opname', route('admin.stock-opname.index'), request()->routeIs('admin.stock-opname.*')],
        ],
        request()->routeIs('admin.warehouse-reports.index') => [
            ['Persediaan', route('admin.warehouse-reports.index'), request('tab') !== 'procurements'],
            ['Pengadaan', route('admin.warehouse-reports.index', ['tab' => 'procurements']), request('tab') === 'procurements'],
        ],
        default => [],
    };
@endphp

@if($sectionLinks)
    <nav aria-label="Bagian halaman" class="flex flex-wrap gap-2 mb-5">
        @foreach($sectionLinks as [$label, $url, $active])
            <a href="{{ $url }}" @if($active) aria-current="page" @endif
                class="rounded-xl px-4 py-2 text-sm font-semibold {{ $active ? 'bg-amber-500/15 text-amber-400' : 'glass-card text-slate-400 hover:text-amber-400' }}">
                {{ $label }}
            </a>
        @endforeach
    </nav>
@endif
