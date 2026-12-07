<div class="space-y-3 rounded-xl p-4" style="background:var(--customer-surface-2)">
    <h3 class="font-semibold">Pilih Penyelesaian Retur</h3>
    <p class="text-sm">
        @if($variants->isEmpty())
            Varian asli dan produk lain dengan harga yang sama sedang tidak tersedia. Lanjutkan dengan pengembalian dana.
        @else
            Varian asli sedang tidak tersedia. Pilih produk lain dengan harga per item yang sama atau ajukan pengembalian dana.
        @endif
    </p>
    <div class="flex flex-wrap gap-2">
        @if($variants->isNotEmpty())
        <button type="button" aria-haspopup="dialog" data-return-options onclick="this.nextElementSibling.showModal()"
                class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-900 hover:bg-amber-300">
            Pilih Produk Lain dengan Harga Sama
        </button>
        <dialog aria-labelledby="return-options-{{ $return->id }}" class="rounded-xl border p-4 backdrop:bg-black/70"
                style="width:min(94vw,620px);max-height:85vh;color:var(--customer-text);background:var(--customer-surface);border-color:var(--customer-border)">
            <header class="mb-3 flex items-center justify-between gap-2">
                <h4 id="return-options-{{ $return->id }}" class="font-bold">Produk dengan Harga yang Sama</h4>
                <form method="dialog"><button autofocus class="rounded-lg px-3 py-2 hover:bg-amber-500/10">Tutup</button></form>
            </header>
                <form method="POST" action="{{ route('customer.returns.choose', $return->id) }}" class="space-y-3">
                    @csrf
                    <input type="hidden" name="decision" value="exchange">
                    <fieldset class="space-y-2">
                        <legend class="text-sm">Pilih varian pengganti untuk {{ $return->orderItem->qty }} pcs.</legend>
                        @foreach($variants->groupBy('produk_id') as $productVariants)
                            @php($product = $productVariants->first()->produk)
                            <div class="rounded-lg border p-3" style="border-color:var(--customer-border)">
                                <div class="mb-2 flex items-center gap-3">
                                    <img src="{{ $product->image_url }}" alt="" class="h-12 w-12 rounded object-cover">
                                    <span class="font-semibold">{{ $product->nama_produk }} · Rp {{ number_format($return->orderItem->harga, 0, ',', '.') }} / pcs</span>
                                </div>
                                <div class="flex flex-wrap gap-x-4 gap-y-2">
                                    @foreach($productVariants as $variant)
                                        <label class="text-sm">
                                            <input type="radio" name="variant_id" value="{{ $variant->id }}" required>
                                            Lengan {{ ucfirst($variant->jenis_lengan) }} · {{ $variant->ukuran }}
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </fieldset>
                    <button class="rounded-lg bg-amber-400 px-4 py-2 text-sm font-bold text-slate-900 hover:bg-amber-300">Ajukan Penukaran</button>
                </form>
        </dialog>
        @endif
        <form method="POST" action="{{ route('customer.returns.choose', $return->id) }}" onsubmit="return confirm('Pilih pengembalian dana untuk retur ini?')">
            @csrf
            <input type="hidden" name="decision" value="refund">
            <button class="rounded-lg border border-current px-4 py-2 text-sm font-semibold hover:bg-amber-500/10">Pilih Pengembalian Dana</button>
        </form>
    </div>
</div>
