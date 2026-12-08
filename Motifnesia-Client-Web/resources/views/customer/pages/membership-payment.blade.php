@extends('customer.layouts.mainLayout')

@section('container')
<div class="mx-auto max-w-xl px-4 pb-16 pt-28">
    <section class="glass-card space-y-4 rounded-2xl p-6" style="background:var(--customer-surface);color:var(--customer-text)">
        <a class="underline" href="{{ route('customer.membership.index') }}">Kembali ke Membership</a>
        <h1 class="text-2xl font-bold">Pembayaran {{ $purchase->plan_name }}</h1>
        <p>{{ $purchase->order_number }} · Rp{{ number_format($purchase->total_bayar, 0, ',', '.') }} · {{ $purchase->duration_days }} hari</p>
        <x-return-feedback />
        @if($purchase->payment_status === 'verified')
            <p role="status">Pembayaran berhasil. Paket berlaku {{ $purchase->starts_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} hingga {{ $purchase->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.</p>
        @elseif($purchase->payment_status === 'pending')
            <p>Menunggu pembayaran melalui {{ $purchase->midtrans_channel === 'echannel' ? 'Mandiri Bill Payment' : 'QRIS' }}.</p>
            <p>Bayar sebelum {{ $purchase->payment_deadline_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.</p>
            @if($gatewayReady && $purchase->payment_deadline_at->isFuture())
                <button id="pay-membership" type="button" class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-slate-900">Bayar Paket</button>
            @elseif(! $gatewayReady)
                <p>Pembayaran Midtrans Sandbox belum tersedia.</p>
            @endif
            <form id="membership-payment-refresh" method="POST" action="{{ route('customer.membership.payment.refresh', $purchase->id) }}">
                @csrf
                <button class="rounded-lg border border-current px-4 py-2">Cek Status Pembayaran</button>
            </form>
            <p id="membership-payment-error" role="alert" hidden></p>
        @elseif($purchase->payment_status === 'expired')
            <p>Pembayaran kedaluwarsa. Pilih paket lagi di halaman Membership.</p>
        @else
            <p>Pembayaran sedang ditinjau. Hubungi Kasir dengan nomor pembayaran di atas.</p>
        @endif
    </section>
</div>
@endsection

@if($gatewayReady && $purchase->payment_status === 'pending' && $purchase->payment_deadline_at->isFuture())
    @push('scripts')
        <script defer src="https://app.sandbox.midtrans.com/snap/snap.js" data-client-key="{{ $clientKey }}"></script>
        <script>
            const membershipPay = document.getElementById('pay-membership');
            const membershipError = document.getElementById('membership-payment-error');
            const refreshMembershipPayment = () => document.getElementById('membership-payment-refresh').requestSubmit();

            membershipPay.addEventListener('click', async () => {
                membershipPay.disabled = true;
                membershipError.hidden = true;
                try {
                    if (!window.snap?.pay) throw new Error('Checkout Midtrans belum dapat dimuat. Muat ulang halaman.');
                    const response = await fetch(@json(route('customer.membership.payment.start', $purchase->id)), {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                    });
                    const result = await response.json();
                    if (!response.ok) throw new Error(result.message || 'Pembayaran belum dapat dimulai.');
                    window.snap.pay(result.snap_token, {
                        onSuccess: refreshMembershipPayment,
                        onPending: refreshMembershipPayment,
                        onError: refreshMembershipPayment,
                        onClose: () => { membershipPay.disabled = false; },
                    });
                } catch (error) {
                    membershipError.textContent = error.message;
                    membershipError.hidden = false;
                    membershipPay.disabled = false;
                }
            });
        </script>
    @endpush
@endif
