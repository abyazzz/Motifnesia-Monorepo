@props(['originalTotal', 'total', 'memberPrice' => false, 'editable' => false])

<div class="text-right whitespace-nowrap" style="flex-shrink:0;">
    @if($editable || $originalTotal > $total)
        <div data-item-price-comparison style="color:var(--customer-muted);font-size:.82rem;" @if($originalTotal <= $total) hidden @endif>
            <span class="sr-only">Total sebelum diskon</span>
            <del data-original-item-total>Rp {{ number_format($originalTotal, 0, ',', '.') }}</del>
        </div>
    @endif
    <span class="sr-only">{{ $memberPrice ? 'Total harga member' : 'Total item' }}</span>
    <div data-item-total style="font-weight:700;color:{{ $memberPrice ? '#22c55e' : '#c9a84c' }};">
        Rp {{ number_format($total, 0, ',', '.') }}
    </div>
</div>
