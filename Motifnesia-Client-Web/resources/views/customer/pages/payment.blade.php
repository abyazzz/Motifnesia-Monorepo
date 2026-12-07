@extends('customer.layouts.mainLayout')

@section('container')
<style>
    .payment-summary {
        width: min(100% - 32px, 700px);
        margin-inline: auto;
        padding-block: 110px 56px;
        color: #f8f3e9;
    }

    .payment-panel {
        padding: clamp(16px, 4vw, 28px);
        border: 1px solid rgba(143, 119, 81, .24);
        border-radius: 20px;
        background: rgba(127, 104, 66, .08);
    }

    html.customer-light .payment-summary { color: #2f2519; }
    .payment-muted { opacity: .76; }
    .payment-amount { color: #c9a84c; font-family: 'Playfair Display', serif; font-weight: 700; }
    html.customer-light .payment-amount { color: #80611e; }
    .payment-line { display: flex; justify-content: space-between; gap: 12px; }
    .payment-items > li + li { border-top: 1px solid rgba(143, 119, 81, .24); }
</style>

@php
    $paymentStatus = match ($paymentOrder['status']) {
        'verified' => 'Sudah Dibayar',
        'waiting_verification' => 'Menunggu Verifikasi',
        'expired' => 'Pembayaran Kedaluwarsa',
        'rejected' => 'Pembayaran Ditolak',
        'payment_review' => 'Pembayaran Sedang Ditinjau',
        default => 'Menunggu Pembayaran',
    };
@endphp

<div class="payment-summary">
    <header class="mb-6">
        <h1 class="mb-1 text-3xl font-bold" style="font-family:'Playfair Display',serif;">Pembayaran</h1>
        <p class="payment-muted break-words text-sm">Pesanan {{ $paymentOrder['number'] }}</p>
    </header>

    <section class="payment-panel mb-4" aria-labelledby="payment-status">
        <h2 id="payment-status" class="mb-2 text-lg font-bold">{{ $paymentStatus }}</h2>
        <p class="mb-2 text-sm">{{ $checkoutData['metode_pembayaran']['nama'] }}</p>
        @if($paymentDeadline)
            <p class="payment-muted text-sm">
                Batas pembayaran <time datetime="{{ $paymentDeadline->toIso8601String() }}">{{ $paymentDeadline->format('d/m/Y, H:i') }} WIB</time>
            </p>
            @if($paymentOrder['status'] === 'pending')
                <p id="countdown_timer" class="payment-amount mt-1 text-2xl tabular-nums" data-deadline="{{ $paymentDeadline->getTimestamp() * 1000 }}"></p>
            @endif
        @endif
        @if(($midtrans ?? null) && $paymentOrder['status'] === 'pending')
            <p class="payment-muted mt-3 text-sm">Simulasi pembayaran melalui Midtrans Sandbox</p>
            @if($midtrans['clientKey'])
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    @if($midtrans['canStart'])
                        <button type="button" id="start-midtrans-payment"
                            class="rounded-full bg-[#c9a84c] px-5 py-2.5 text-sm font-bold text-neutral-900 disabled:opacity-50">
                            Bayar Sekarang
                        </button>
                    @endif
                    <button type="button" id="check-midtrans-payment" @if(! $midtrans['started']) hidden @endif
                        class="text-sm font-semibold underline disabled:opacity-50">Cek Status Pembayaran</button>
                </div>
                <p id="midtrans-payment-message" class="payment-muted mt-2 text-sm" role="status" aria-live="polite"></p>
            @else
                <p class="mt-2 text-sm">Pembayaran Sandbox belum tersedia.</p>
            @endif
        @endif
    </section>

    <section class="payment-panel" aria-labelledby="payment-items-title">
        <h2 id="payment-items-title" class="mb-2 text-lg font-bold">Rincian Belanja</h2>
        <ul class="payment-items">
            @foreach($paymentOrder['items'] as $item)
                <li class="payment-line py-3">
                    <div>
                        <p class="font-semibold">{{ $item['nama_produk'] }}</p>
                        <p class="payment-muted text-sm">Lengan {{ ucfirst($item['jenis_lengan']) }} · Ukuran {{ $item['ukuran'] }} · {{ $item['qty'] }} pcs</p>
                    </div>
                    <p class="shrink-0 font-semibold">Rp {{ number_format($item['subtotal'], 0, ',', '.') }}</p>
                </li>
            @endforeach
        </ul>
        <dl class="space-y-2 border-t border-amber-600/20 pt-4 text-sm">
            <div class="payment-line">
                <dt>Subtotal Produk</dt>
                <dd>Rp {{ number_format($checkoutData['subtotal_produk'], 0, ',', '.') }}</dd>
            </div>
            <div class="payment-line">
                <dt>Ongkos Kirim</dt>
                <dd>Rp {{ number_format($checkoutData['total_ongkir'], 0, ',', '.') }}</dd>
            </div>
            @if($checkoutData['membership_tier_discount'] > 0)
                <div class="payment-line">
                    <dt>Diskon Membership</dt>
                    <dd>−Rp {{ number_format($checkoutData['membership_tier_discount'], 0, ',', '.') }}</dd>
                </div>
            @endif
            @if($checkoutData['voucher_discount'] > 0)
                <div class="payment-line">
                    <dt>Voucher Membership</dt>
                    <dd>−Rp {{ number_format($checkoutData['voucher_discount'], 0, ',', '.') }}</dd>
                </div>
            @endif
            <div class="payment-line border-t border-amber-600/20 pt-3">
                <dt class="font-bold">Total Pembayaran</dt>
                <dd class="payment-amount text-lg">Rp {{ number_format($checkoutData['total_bayar'], 0, ',', '.') }}</dd>
            </div>
        </dl>
    </section>

    @if ($paymentOrder['status'] === 'verified')
        <a class="mt-5 inline-block text-sm font-semibold underline" href="{{ route('customer.transaction.success', $paymentOrder['id']) }}">Lihat Detail Pesanan</a>
    @else
        <a class="mt-5 inline-block text-sm font-semibold underline" href="{{ route('customer.profile.index') }}">Kembali ke Profil</a>
    @endif
</div>
@endsection

@push('scripts')
@if(!empty($midtrans['clientKey']) && $midtrans['canStart'])
    <script defer src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="{{ $midtrans['clientKey'] }}"></script>
@endif
<script>
    (() => {
        const countdown = document.getElementById('countdown_timer');
        const payButton = document.getElementById('start-midtrans-payment');
        const statusButton = document.getElementById('check-midtrans-payment');
        const message = document.getElementById('midtrans-payment-message');
        const deadline = Number(countdown?.dataset.deadline);
        if (countdown) {
            function tick() {
                const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                if (seconds === 0) {
                    countdown.textContent = 'Tenggat pembayaran tercapai';
                    if (payButton) payButton.disabled = true;
                    return;
                }
                countdown.textContent = [Math.floor(seconds / 3600), Math.floor(seconds / 60) % 60, seconds % 60]
                    .map(value => String(value).padStart(2, '0')).join(':');
                setTimeout(tick, 1000);
            }
            tick();
        }
        if (!statusButton) return;

        async function requestPayment(url) {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ order_id: @json($paymentOrder['id']) }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message ?? 'Pembayaran tidak dapat dihubungi. Silakan coba lagi.');
            return data;
        }

        async function checkPayment() {
            if (statusButton.disabled) return;
            statusButton.disabled = true;
            message.textContent = 'Memeriksa status pembayaran…';
            try {
                const result = await requestPayment(@json(route('customer.payment.midtrans.status')));
                if (result.payment_status !== 'pending') {
                    window.location.reload();
                } else {
                    message.textContent = 'Midtrans masih menunggu pembayaran.';
                }
            } catch (error) {
                message.textContent = error.message;
            } finally {
                statusButton.disabled = false;
            }
        }

        statusButton.addEventListener('click', checkPayment);
        payButton?.addEventListener('click', async () => {
            if (Date.now() >= deadline) return;
            if (typeof window.snap?.pay !== 'function') {
                message.textContent = 'Halaman pembayaran Midtrans belum termuat. Muat ulang halaman dan coba lagi.';
                return;
            }
            payButton.disabled = true;
            message.textContent = 'Membuka pembayaran…';
            const enablePayment = () => { payButton.disabled = Date.now() >= deadline; };
            try {
                const result = await requestPayment(@json(route('customer.payment.midtrans.start')));
                statusButton.hidden = false;
                message.textContent = '';
                window.snap.pay(result.snap_token, {
                    onSuccess: () => { enablePayment(); checkPayment(); },
                    onPending: () => { enablePayment(); checkPayment(); },
                    onError: () => {
                        enablePayment();
                        message.textContent = 'Pembayaran belum berhasil. Silakan cek status pembayaran atau coba lagi.';
                    },
                    onClose: enablePayment,
                });
            } catch (error) {
                enablePayment();
                message.textContent = error.message;
            }
        });
    })();
</script>
@endpush
