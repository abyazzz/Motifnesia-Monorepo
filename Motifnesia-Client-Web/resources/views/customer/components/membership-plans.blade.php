<section class="glass-card my-6 space-y-4 p-5" style="color:var(--customer-text)">
    <h2 class="font-serif text-xl font-semibold">Level membership gratis</h2>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach($tiers as $tier)
            <div class="rounded-xl border p-3" style="border-color:var(--customer-border)">
                <h3 class="font-semibold">{{ $tier->name }}</h3>
                <p class="text-sm">Mulai Rp{{ number_format($tier->minimum_spending, 0, ',', '.') }} total belanja</p>
                <p class="text-sm">Diskon {{ $tier->discount_percent }}% · poin {{ $tier->points_multiplier }}×</p>
                <p class="text-sm">1 poin dasar per Rp{{ number_format($tier->rupiah_per_point, 0, ',', '.') }} belanja bersih</p>
            </div>
        @endforeach
    </div>

    @if($plans->isNotEmpty() || $purchases->isNotEmpty())
        <h2 class="pt-3 font-serif text-xl font-semibold">Paket membership berbayar</h2>
        @if($activePurchase)
            <p>Paket {{ $activePurchase->plan_name }} aktif sampai {{ $activePurchase->ends_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB · tambahan diskon {{ $activePurchase->discount_percent }}%.</p>
        @endif
        @if($pendingPurchase)
            <a class="inline-block rounded-lg bg-amber-400 px-4 py-2 font-semibold text-slate-900" href="{{ route('customer.membership.payment', $pendingPurchase->id) }}">Lanjutkan Pembayaran Paket</a>
        @endif
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach($plans as $plan)
                <div class="space-y-2 rounded-xl border p-4" style="border-color:var(--customer-border)">
                    <h3 class="font-semibold">{{ $plan->name }}</h3>
                    <p>Rp{{ number_format($plan->price, 0, ',', '.') }} untuk {{ $plan->duration_days }} hari</p>
                    <p class="text-sm">Tambahan diskon {{ $plan->discount_percent }}% di atas diskon level.</p>
                    @if($user->isMemberActive() && ! $pendingPurchase && (! $activePurchase || $activePurchase->membership_plan_id === $plan->id))
                        <form class="flex flex-wrap items-end gap-2" method="POST" action="{{ route('customer.membership.buy', $plan->id) }}">
                            @csrf
                            <label class="text-sm">Metode pembayaran
                                <select name="payment_channel" class="block rounded-lg border p-2" style="background:var(--customer-surface);border-color:var(--customer-border)" required>
                                    <option value="other_qris">QRIS</option>
                                    <option value="echannel">Mandiri Bill Payment</option>
                                </select>
                            </label>
                            <button class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-semibold text-slate-900">{{ $activePurchase ? 'Perpanjang Paket' : 'Beli Paket' }}</button>
                        </form>
                    @elseif(! $user->isMemberActive())
                        <p class="text-sm">Aktifkan membership gratis untuk membeli paket.</p>
                    @elseif($activePurchase && $activePurchase->membership_plan_id !== $plan->id)
                        <p class="text-sm">Paket ini dapat dipilih setelah paket yang sedang aktif berakhir.</p>
                    @endif
                </div>
            @endforeach
        </div>
        @if($purchases->isNotEmpty())
            <details class="rounded-xl border p-3" style="border-color:var(--customer-border)">
                <summary class="cursor-pointer">Riwayat Pembayaran Paket</summary>
                <ul class="mt-2 space-y-2">
                    @foreach($purchases as $purchase)
                        <li><a class="underline" href="{{ route('customer.membership.payment', $purchase->id) }}">{{ $purchase->plan_name }} · {{ $purchase->order_number }}</a></li>
                    @endforeach
                </ul>
            </details>
        @endif
    @endif
</section>
