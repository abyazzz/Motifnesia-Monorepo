@extends('admin.layouts.mainLayout')

@section('title', 'Detail Pengadaan Stok')

@section('content')
<div class="space-y-5">
    <div class="glass-card flex flex-wrap items-start justify-between gap-4 rounded-3xl p-6">
        <div>
            <a href="{{ route('admin.stock-procurements.index') }}" class="text-sm font-semibold text-amber-500 hover:underline">
                <i class="ri-arrow-left-line"></i> Daftar Pengadaan
            </a>
            <h1 class="mt-3 text-2xl font-extrabold text-white">Pengadaan No. {{ $procurement->id }}</h1>
            <p class="mt-1 text-sm text-slate-400">{{ $procurement->procurement_number }} · {{ $procurement->created_at->timezone('Asia/Jakarta')->format('H:i · d/m/Y') }} WIB</p>
        </div>
    </div>

    <div class="glass-card overflow-hidden rounded-3xl">
        <div class="flex flex-wrap justify-between gap-3 border-b border-white/10 p-5">
            <h2 class="text-lg font-extrabold text-white">Produk Pengadaan</h2>
            <span class="font-bold text-amber-500">{{ $procurement->total_qty }} pcs</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-slate-300">
                <thead class="bg-slate-800/50 text-xs uppercase text-slate-400">
                    <tr>
                        <th scope="col" class="px-5 py-4">Produk</th>
                        <th scope="col" class="whitespace-nowrap px-4 py-4">Jenis Lengan</th>
                        @foreach($sizes as $size)
                            <th scope="col" class="px-4 py-4 text-right">{{ $size }}</th>
                        @endforeach
                        <th scope="col" class="px-5 py-4 text-right">Total</th>
                        <th scope="col" class="whitespace-nowrap px-5 py-4 text-right">Modal per unit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach($procurement->items as $item)
                        <tr>
                            <th scope="row" class="min-w-[180px] px-5 py-4 text-white">
                                {{ $item->produk?->nama_produk ?? 'Produk #'.$item->produk_id }}
                                @if($item->produk?->sku)
                                    <span class="block font-normal text-slate-400">{{ $item->produk->sku }}</span>
                                @endif
                            </th>
                            <td class="px-4 py-4">{{ ucfirst($item->jenis_lengan) }}</td>
                            @foreach($item->sizeQuantities() as $qty)
                                <td class="px-4 py-4 text-right">{{ $qty }}</td>
                            @endforeach
                            <td class="px-5 py-4 text-right font-bold">{{ $item->total_qty }}</td>
                            <td class="whitespace-nowrap px-5 py-4 text-right">{{ $item->unit_cost === null ? '—' : 'Rp '.number_format($item->unit_cost, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($procurement->note)
        <div class="glass-card rounded-3xl p-5">
            <h2 class="text-lg font-extrabold text-white">Catatan Pengadaan</h2>
            <p class="mt-2 whitespace-pre-wrap text-sm text-slate-300">{{ $procurement->note }}</p>
        </div>
    @endif
</div>
@endsection
