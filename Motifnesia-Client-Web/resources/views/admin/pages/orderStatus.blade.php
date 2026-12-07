@extends('admin.layouts.mainLayout')

@php
    $isPaymentPage = request()->routeIs('admin.payments.index');
    $isPackingPage = request()->routeIs('admin.packing.index');
    $pageTitle = $isPaymentPage ? 'Pembayaran' : ($isPackingPage ? 'Pengemasan & Pengiriman' : 'Pesanan');
    $canManage = ($canManageFulfillment ?? false) && ! $isPaymentPage;
    if ($isPackingPage) {
        $orders = $orders->filter(fn ($order) => $order->payment_status === 'verified');
    }
    $actions = [
        $shipmentStatuses['packed'] ?? 3 => 'Tandai Dikemas',
        $shipmentStatuses['in_transit'] ?? 4 => 'Tandai Dikirim',
        $shipmentStatuses['delivered'] ?? 5 => 'Tandai Sampai',
    ];
@endphp

@section('title', $pageTitle)

@section('content')
<div class="space-y-6">
    {{-- Search & Filter Bar --}}
    <div class="glass-card rounded-2xl p-4 flex flex-col md:flex-row items-center gap-4">
        <div class="relative flex-1 w-full group">
            <i class="ri-search-line absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-amber-400 transition-colors"></i>
            <input type="text" 
                   id="searchOrder"
                   oninput="filterOrders()"
                   placeholder="Cari nama pelanggan atau alamat..." 
                   class="w-full pl-10 pr-4 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-slate-200 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 placeholder-slate-500 transition-colors text-sm">
        </div>
        <div class="relative w-full md:w-64">
            <i class="ri-filter-3-line absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"></i>
            <select id="statusFilter" 
                    onchange="filterOrders()"
                    class="w-full pl-10 pr-4 py-2.5 bg-slate-900 border border-white/10 rounded-xl text-slate-200 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 appearance-none transition-colors text-sm">
                <option value="all" class="bg-slate-800">Semua Status</option>
                @foreach($deliveryStatuses ?? [] as $status)
                    <option value="{{ $status->nama_status }}" class="bg-slate-800">{{ $status->nama_status }}</option>
                @endforeach
            </select>
            <i class="ri-arrow-down-s-line absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"></i>
        </div>
    </div>

    {{-- Orders Table --}}
    <div class="glass-card rounded-3xl overflow-hidden">
        <div class="overflow-x-auto custom-scrollbar pb-2">
            <table class="w-full text-left text-sm text-slate-300">
                <thead class="text-xs uppercase bg-slate-800/50 text-slate-400 border-b border-white/5">
                    <tr>
                        <th class="px-6 py-4 rounded-tl-xl font-bold">Detail Pesanan</th>
                        <th class="px-6 py-4 font-bold">Produk</th>
                        <th class="px-6 py-4 font-bold">Total</th>
                        <th class="px-6 py-4 font-bold">Alamat Pengiriman</th>
                        <th class="px-6 py-4 font-bold">Bukti Pengiriman</th>
                        <th class="px-6 py-4 font-bold">Status</th>
                        <th class="px-6 py-4 font-bold">Konfirmasi Pelanggan</th>
                        <th class="px-6 py-4 text-center rounded-tr-xl font-bold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @forelse($orders as $order)
                        @php
                            $workflow = $fulfillment[$order->id] ?? [];
                            $nextStatus = $canManage ? ($workflow['next_status'] ?? null) : null;
                            $canEditShipment = $canManage && ($workflow['can_save_shipment'] ?? false);
                            $currentStatus = $order->deliveryStatus?->nama_status ?? 'Pending';
                            $statusColor = [
                                'Diproses' => 'text-sky-300 bg-sky-400/10',
                                'Dikemas' => 'text-violet-300 bg-violet-400/10',
                                'Dalam Perjalanan' => 'text-amber-300 bg-amber-400/10',
                                'Sampai' => 'text-emerald-300 bg-emerald-400/10',
                            ][$currentStatus] ?? 'text-slate-300 bg-slate-400/10';
                        @endphp
                        <tr class="hover:bg-slate-700/50 transition-colors group order-row" 
                            data-customer="{{ $order->user->full_name ?? $order->user->name }}" 
                            data-address="{{ $order->alamat }}" 
                            data-status="{{ $currentStatus }}">
                            
                            <!-- Customer Info -->
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg bg-white/5 flex items-center justify-center text-amber-500 shrink-0">
                                        <i class="ri-shopping-bag-3-fill text-xl"></i>
                                    </div>
                                    <div>
                                        <p class="font-bold text-white group-hover:text-amber-400 transition-colors">{{ $order->user->full_name ?? $order->user->name }}</p>
                                        <p class="text-xs text-slate-500 font-mono mt-0.5 break-all">
                                            {{ $order->order_number ?? 'ORD-#'.str_pad($order->id, 5, '0', STR_PAD_LEFT) }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <!-- Products -->
                            <td class="px-6 py-4 min-w-[200px]">
                                <div class="space-y-2">
                                    @foreach($order->orderItems as $item)
                                        <div class="flex justify-between items-start text-xs">
                                            <div>
                                                <p class="text-slate-300">{{ $item->nama_produk }}</p>
                                                @if($item->ukuran)
                                                    <p class="text-slate-400">Lengan {{ ucfirst($item->jenis_lengan) }} · {{ $item->ukuran }}</p>
                                                @endif
                                            </div>
                                            <p class="text-slate-500 whitespace-nowrap ml-2">x{{ $item->qty }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </td>

                            <!-- Total -->
                            <td class="px-6 py-4 whitespace-nowrap">
                                <p class="font-bold text-emerald-400">Rp {{ number_format($order->total_bayar, 0, ',', '.') }}</p>
                                @if($isPaymentPage && $order->metodePembayaran)
                                    <p class="mt-1 text-xs text-slate-400">{{ $order->metodePembayaran->nama_pembayaran }}</p>
                                @endif
                                @if(($order->voucher_discount ?? 0) > 0)
                                    <p class="text-[11px] text-emerald-300 mt-1">Voucher {{ $order->voucher_code }}: -Rp {{ number_format($order->voucher_discount, 0, ',', '.') }}</p>
                                @endif
                                @php
                                    $paymentStatus = $order->payment_status ?? 'waiting_verification';
                                    $isMidtrans = filled($order->midtrans_channel);
                                    $canVerifyManually = ! $isMidtrans && in_array($paymentStatus, ['waiting_verification', 'verified', 'rejected'], true);
                                @endphp
                                @if($isPaymentPage && $canVerifyManually)
                                <select class="payment-dropdown mt-3 w-full px-3 py-2 bg-slate-900 border border-white/10 rounded-lg text-xs font-bold focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 cursor-pointer
                                    {{ $paymentStatus === 'verified' ? 'text-emerald-400' : '' }}
                                    {{ $paymentStatus === 'rejected' ? 'text-red-400' : '' }}
                                    {{ $paymentStatus === 'waiting_verification' ? 'text-amber-400' : '' }}"
                                    data-order-id="{{ $order->id }}">
                                    @foreach($paymentStatuses as $value => $label)
                                        @continue(! in_array($value, ['waiting_verification', 'verified', 'rejected'], true))
                                        <option value="{{ $value }}" @selected($paymentStatus === $value) class="bg-slate-800 text-slate-300">{{ $label }}</option>
                                    @endforeach
                                </select>
                                @else
                                <div class="mt-3 text-xs font-bold uppercase tracking-wider
                                    {{ $paymentStatus === 'verified' ? 'text-emerald-400' : '' }}
                                    {{ $paymentStatus === 'rejected' ? 'text-red-400' : '' }}
                                    {{ $paymentStatus === 'waiting_verification' ? 'text-amber-400' : '' }}">
                                    {{ $isMidtrans && $paymentStatus === 'verified' ? 'Lunas · Midtrans' : ($paymentStatuses[$paymentStatus] ?? $paymentStatus) }}
                                </div>
                                @endif
                                @if($isPaymentPage && $isMidtrans && $order->payment_number)
                                    <p class="mt-1 break-all text-[11px] text-slate-400">{{ $order->payment_number }}</p>
                                @endif
                                @if($isPaymentPage && $order->payment_note)
                                    <p class="text-[11px] text-slate-400 mt-1">{{ $order->payment_note }}</p>
                                @endif
                            </td>

                            <!-- Address -->
                            <td class="px-6 py-4 text-xs text-slate-400 max-w-[200px] leading-relaxed">
                                {{ Str::limit($order->alamat, 60) }}
                            </td>

                            <td class="px-6 py-4">
                                @if ($order->shipment || $canEditShipment)
                                    <button type="button" data-shipment-order="{{ $order->id }}" onclick="openShipment(this)"
                                            class="whitespace-nowrap rounded-lg bg-slate-700/60 px-3 py-2 text-xs font-bold text-sky-200 hover:bg-slate-700">
                                        {{ $order->shipment ? 'Lihat Bukti Pengiriman' : 'Bukti Pengiriman' }}
                                    </button>
                                    @include('admin.components.shipment-dialog', ['canEditShipment' => $canEditShipment])
                                @elseif ($canManage)
                                    <button type="button" disabled class="whitespace-nowrap rounded-lg bg-slate-700/40 px-3 py-2 text-xs font-bold text-slate-400">
                                        Bukti Pengiriman
                                    </button>
                                @else
                                    <span class="text-xs text-slate-400">Belum diunggah</span>
                                @endif
                            </td>

                            <td class="px-6 py-4">
                                <span class="inline-block whitespace-nowrap rounded-full px-3 py-1.5 text-xs font-bold {{ $statusColor }}">{{ $currentStatus }}</span>
                            </td>

                            <td class="px-6 py-4 text-xs">
                                <span class="{{ $order->customer_confirmed_at ? 'text-emerald-300' : 'text-slate-400' }}">
                                    {{ $order->customer_confirmed_at ? 'Sudah dikonfirmasi' : 'Belum dikonfirmasi' }}
                                </span>
                            </td>

                            <!-- Actions -->
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-2">
                                    @if($isPaymentPage && $canVerifyManually)
                                    @if($order->payment_proof)
                                    <button onclick="showPaymentProof('{{ $order->payment_number }}', '{{ $order->payment_proof ? route('admin.orders.payment.proof', $order->id) : '' }}')"
                                            class="p-2 bg-blue-500/10 hover:bg-blue-500 text-blue-400 hover:text-white rounded-lg transition-colors" title="Bukti Pembayaran">
                                        <i class="ri-bank-card-line text-lg"></i>
                                    </button>
                                    @endif
                                    <button onclick="updatePaymentStatus({{ $order->id }})"
                                            class="p-2 bg-emerald-500/10 hover:bg-emerald-500 text-emerald-400 hover:text-white rounded-lg transition-colors" title="Update Pembayaran" aria-label="Update Pembayaran">
                                        <i class="ri-shield-check-line text-lg"></i>
                                    </button>
                                    @endif
                                    @if ($nextStatus)
                                        <button type="button" data-status-url="{{ route('admin.orders.status.update', $order->id) }}"
                                                data-next-status="{{ $nextStatus }}" onclick="updateStatus(this)"
                                                class="whitespace-nowrap rounded-lg bg-amber-400/10 px-3 py-2 text-xs font-bold text-amber-300 hover:bg-amber-400/20 disabled:opacity-50">
                                            {{ $actions[$nextStatus] }}
                                        </button>
                                    @elseif ($canEditShipment && ! $order->shipment)
                                        <span class="text-xs text-slate-400">Unggah bukti untuk mengirim</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr id="defaultEmptyRow">
                            <td colspan="8" class="px-6 py-16 text-center text-slate-500">
                                <i class="ri-truck-line text-5xl block mb-3 text-slate-600"></i>
                                <p class="font-medium text-lg text-slate-400">Belum Ada Pesanan</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            {{-- Search Empty State --}}
            <div id="searchEmptyState" class="hidden py-16 text-center text-slate-500">
                <i class="ri-search-line text-5xl block mb-3 text-slate-600"></i>
                <p class="font-medium text-lg text-slate-400">Pesanan tidak ditemukan</p>
            </div>
        </div>
    </div>
<!-- Payment Proof Modal -->
<div id="paymentProofModal" class="fixed inset-0 bg-black/80 z-50 hidden flex items-center justify-center p-4">
    <div class="glass-card max-w-lg w-full rounded-3xl overflow-hidden border border-white/10" style="background:#1e293b;">
        <div class="flex justify-between items-center px-6 py-4 border-b border-white/5">
            <h3 class="font-bold text-white font-['Plus_Jakarta_Sans']">Bukti Pembayaran</h3>
            <button onclick="closePaymentProof()" class="text-slate-400 hover:text-white text-xl">
                <i class="ri-close-line"></i>
            </button>
        </div>
        <div class="p-6 text-center">
            <div id="modalPaymentInfo" class="mb-4 text-slate-300 text-sm font-semibold font-mono"></div>
            <div class="relative w-full max-h-[400px] overflow-auto rounded-xl bg-slate-950 flex items-center justify-center p-2 border border-white/5">
                <img id="modalPaymentImg" src="" alt="Bukti Pembayaran" class="max-w-full max-h-[380px] object-contain hidden">
                <div id="modalNoImgText" class="text-slate-500 py-12 hidden">
                    <i class="ri-image-line text-5xl block mb-2"></i>
                    <span>Tidak ada unggahan foto bukti pembayaran</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Toast Notification -->
<div id="toast" role="status" hidden class="fixed top-24 right-6 bg-emerald-600 text-white px-6 py-4 rounded-xl shadow-2xl z-50 border border-emerald-500/50">
    <div class="flex items-center gap-3">
        <i class="ri-checkbox-circle-fill text-xl"></i>
        <span id="toastMsg" class="font-medium font-['Plus_Jakarta_Sans']"></span>
    </div>
</div>

@push('scripts')
<script>
function filterOrders() {
    const searchTerm = document.getElementById('searchOrder').value.trim().toLowerCase();
    const selectedStatus = document.getElementById('statusFilter').value;
    const rows = document.querySelectorAll('.order-row');
    let visibleCount = 0;
    
    rows.forEach(row => {
        const customerName = row.getAttribute('data-customer').toLowerCase();
        const address = row.getAttribute('data-address').toLowerCase();
        const status = row.getAttribute('data-status');
        
        const matchSearch = customerName.includes(searchTerm) || address.includes(searchTerm);
        const matchStatus = selectedStatus === 'all' || status === selectedStatus;
        
        if (matchSearch && matchStatus) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const defaultEmptyRow = document.getElementById('defaultEmptyRow');
    const searchEmptyState = document.getElementById('searchEmptyState');
    
    if (defaultEmptyRow) defaultEmptyRow.style.display = 'none';
    
    if (visibleCount === 0 && rows.length > 0) {
        searchEmptyState.classList.remove('hidden');
    } else {
        searchEmptyState.classList.add('hidden');
        if (visibleCount === 0 && rows.length === 0 && defaultEmptyRow) {
            defaultEmptyRow.style.display = '';
        }
    }
}

let toastTimer;
function showToast(message, type = 'success') {
    const toast = document.getElementById('toast');
    const isError = type === 'error';
    toast.classList.toggle('bg-red-600', isError);
    toast.classList.toggle('border-red-500/50', isError);
    toast.classList.toggle('bg-emerald-600', !isError);
    toast.classList.toggle('border-emerald-500/50', !isError);
    toast.querySelector('i').className = isError ? 'ri-error-warning-fill text-xl' : 'ri-checkbox-circle-fill text-xl';
    document.getElementById('toastMsg').textContent = message;

    toast.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.hidden = true; }, 3000);
}

function showPaymentProof(paymentNumber, proofUrl) {
    const modal = document.getElementById('paymentProofModal');
    const info = document.getElementById('modalPaymentInfo');
    const img = document.getElementById('modalPaymentImg');
    const noImgText = document.getElementById('modalNoImgText');
    
    info.textContent = `Nomor Referensi: ${paymentNumber}`;
    
    if (proofUrl) {
        img.src = proofUrl;
        img.classList.remove('hidden');
        noImgText.classList.add('hidden');
    } else {
        img.src = '';
        img.classList.add('hidden');
        noImgText.classList.remove('hidden');
    }
    
    modal.classList.remove('hidden');
}

function closePaymentProof() {
    document.getElementById('paymentProofModal').classList.add('hidden');
}

async function updateStatus(button) {
    button.disabled = true;
    try {
        const response = await fetch(button.dataset.statusUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ delivery_status_id: Number(button.dataset.nextStatus) })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            showToast(data.message || 'Gagal memperbarui status.', 'error');
            button.disabled = false;
            return;
        }
        location.reload();
    } catch {
        showToast('Terjadi kesalahan koneksi.', 'error');
        button.disabled = false;
    }
}

function openShipment(button) {
    const dialog = document.getElementById('shipment-' + button.dataset.shipmentOrder);
    const form = dialog.querySelector('[data-shipment-form]');
    const edit = dialog.querySelector('[data-edit-shipment]');
    if (edit) {
        dialog.querySelector('[data-shipment-details]').hidden = false;
        edit.hidden = false;
        form.hidden = true;
        form.reset();
        form.querySelector('[data-shipment-error]').hidden = true;
    }
    dialog.showModal();
}

function editShipment(button) {
    const dialog = button.closest('dialog');
    dialog.querySelector('[data-shipment-details]').hidden = true;
    const form = dialog.querySelector('[data-shipment-form]');
    form.hidden = false;
    form.querySelector('[name="recipient_name"]').focus();
    button.hidden = true;
}

async function saveShipment(event) {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');
    const error = form.querySelector('[data-shipment-error]');
    button.disabled = true;
    error.hidden = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { 'Accept': 'application/json' },
            body: new FormData(form)
        });
        const data = await response.json();
        if (response.ok && data.success) {
            location.reload();
            return;
        }
        error.textContent = Object.values(data.errors || {}).flat().join(' ') || data.message || 'Bukti pengiriman belum tersimpan.';
    } catch {
        error.textContent = 'Bukti pengiriman belum tersimpan. Silakan coba lagi.';
    }
    error.hidden = false;
    button.disabled = false;
}

function updatePaymentStatus(orderId) {
    const dropdown = document.querySelector(`.payment-dropdown[data-order-id="${orderId}"]`);
    const paymentStatus = dropdown.value;
    let paymentNote = '';

    if (paymentStatus === 'rejected') {
        paymentNote = prompt('Catatan penolakan pembayaran:') || '';
        if (!paymentNote.trim()) {
            showToast('Catatan wajib diisi saat pembayaran ditolak.', 'error');
            return;
        }
    }

    fetch(`/admin/order-status/${orderId}/payment`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            payment_status: paymentStatus,
            payment_note: paymentNote
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast(data.message || 'Status pembayaran berhasil diperbarui!');
            setTimeout(() => location.reload(), 1200);
        } else {
            showToast(data.message || 'Gagal memperbarui pembayaran.', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('Terjadi kesalahan koneksi.', 'error');
    });
}
</script>
@endpush
@endsection
