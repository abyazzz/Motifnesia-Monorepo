<dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
    @foreach ([
        'Penerima' => $shipment->recipient_name,
        'Nomor HP' => $shipment->recipient_phone,
        'Ekspedisi' => $shipment->carrier,
        'Layanan' => $shipment->service,
        'Nomor resi' => $shipment->tracking_number ?: 'Belum tersedia',
        'Waktu penyerahan' => $shipment->dispatched_at ? $shipment->dispatched_at->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : null,
        'Diserahkan oleh' => $shipment->dispatcher?->full_name ?? $shipment->dispatcher?->name,
    ] as $label => $value)
        @continue(! filled($value))
        <div>
            <dt class="text-xs opacity-75">{{ $label }}</dt>
            <dd class="mt-1 break-words font-semibold">{{ $value }}</dd>
        </div>
    @endforeach
    <div class="sm:col-span-2">
        <dt class="text-xs opacity-75">Alamat pengiriman</dt>
        <dd class="mt-1 whitespace-pre-line break-words">{{ $shipment->address }}</dd>
    </div>
    @if ($shipment->notes)
        <div class="sm:col-span-2">
            <dt class="text-xs opacity-75">Catatan</dt>
            <dd class="mt-1 whitespace-pre-line break-words">{{ $shipment->notes }}</dd>
        </div>
    @endif
</dl>
<a href="{{ $photoUrl }}" target="_blank" rel="noopener" class="mt-4 block">
    <img src="{{ $photoUrl }}" loading="lazy" alt="Foto bukti pengiriman paket" class="max-h-72 w-full rounded-xl border border-current/15 object-contain">
</a>
