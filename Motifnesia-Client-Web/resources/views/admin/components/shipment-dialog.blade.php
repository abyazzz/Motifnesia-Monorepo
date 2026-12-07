@php
    $shipment = $order->shipment;
    $recipient = $workflow['recipient'] ?? [];
    $inputClass = 'block w-full rounded-lg border border-white/15 bg-slate-900 px-3 py-2 text-sm text-slate-100';
@endphp
<dialog id="shipment-{{ $order->id }}" aria-labelledby="shipment-title-{{ $order->id }}"
        class="m-auto max-h-[90vh] w-11/12 max-w-2xl overflow-y-auto rounded-2xl border border-slate-700 bg-slate-800 text-slate-100 backdrop:bg-black/65">
    <div class="flex items-start justify-between gap-3 border-b border-slate-700 px-5 py-4">
        <div>
            <h2 id="shipment-title-{{ $order->id }}" class="font-bold text-white">Bukti Pengiriman</h2>
            <p class="mt-1 text-xs text-slate-400">{{ $order->order_number }}</p>
        </div>
        <div class="flex gap-3">
            @if ($shipment && $canEditShipment)
                <button type="button" data-edit-shipment onclick="editShipment(this)" class="text-sm font-bold text-amber-300 hover:text-amber-100">Edit</button>
            @endif
            <button type="button" aria-label="Tutup bukti pengiriman" onclick="this.closest('dialog').close()" class="rounded-md px-2 text-slate-300 hover:bg-slate-700">&times;</button>
        </div>
    </div>

    @if ($shipment)
        <div data-shipment-details class="p-5">
            @include('components.shipment-details', ['photoUrl' => route('admin.orders.shipment.photo', $order->id)])
        </div>
    @endif

    @if ($canEditShipment)
        <form method="POST" action="{{ route('admin.orders.shipment.store', $order->id) }}" enctype="multipart/form-data"
              data-shipment-form onsubmit="saveShipment(event)" class="p-5" @if($shipment) hidden @endif>
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="space-y-1 text-sm">Nama penerima
                    <input class="{{ $inputClass }}" type="text" name="recipient_name" maxlength="120" required
                           value="{{ $shipment->recipient_name ?? $recipient['recipient_name'] ?? $order->user->full_name ?? $order->user->name }}">
                </label>
                <label class="space-y-1 text-sm">Nomor HP penerima
                    <input class="{{ $inputClass }}" type="tel" name="recipient_phone" maxlength="25" required
                           value="{{ $shipment->recipient_phone ?? $recipient['recipient_phone'] ?? $order->user->phone_number }}">
                </label>
                <label class="space-y-1 text-sm sm:col-span-2">Alamat pengiriman
                    <textarea class="{{ $inputClass }}" name="address" rows="3" maxlength="1500" required>{{ $shipment->address ?? $recipient['address'] ?? $order->alamat }}</textarea>
                </label>
                <label class="space-y-1 text-sm">Nama ekspedisi
                    <input class="{{ $inputClass }}" name="carrier" maxlength="120" required value="{{ $shipment?->carrier }}">
                </label>
                <label class="space-y-1 text-sm">Layanan
                    <input class="{{ $inputClass }}" name="service" maxlength="120" required value="{{ $shipment->service ?? $order->metodePengiriman?->nama_pengiriman }}">
                </label>
                <label class="space-y-1 text-sm">Nomor resi <span class="text-slate-400">(opsional)</span>
                    <input class="{{ $inputClass }}" name="tracking_number" maxlength="100" value="{{ $shipment?->tracking_number }}">
                </label>
                <label class="space-y-1 text-sm">{{ $shipment ? 'Ganti foto' : 'Foto bukti pengiriman' }}
                    <input class="{{ $inputClass }}" type="file" name="photo" accept="image/jpeg,image/png,image/webp" @required(! $shipment)>
                    <span class="block text-xs text-slate-400">JPG, PNG, atau WebP. Maksimal 2 MB.</span>
                </label>
                <label class="space-y-1 text-sm sm:col-span-2">Catatan <span class="text-slate-400">(opsional)</span>
                    <textarea class="{{ $inputClass }}" name="notes" maxlength="500" rows="2">{{ $shipment?->notes }}</textarea>
                </label>
            </div>
            <p data-shipment-error role="alert" hidden class="mt-4 text-sm text-rose-300"></p>
            <div class="mt-5 flex justify-end">
                <button type="submit" class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-950 hover:bg-amber-300 disabled:opacity-50">
                    {{ $shipment ? 'Simpan' : 'Unggah' }}
                </button>
            </div>
        </form>
    @endif
</dialog>
