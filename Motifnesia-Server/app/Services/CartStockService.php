<?php

namespace App\Services;

use App\Models\Produk;
use App\Models\ShoppingCard;
use App\Support\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartStockService
{
    public function add(int $userId, Produk $product, string $size, ?string $sleeve, int $qty): ShoppingCard
    {
        $size = strtoupper(trim($size));

        return DB::transaction(function () use ($userId, $product, $size, $sleeve, $qty) {
            $product = Produk::where('is_active', true)->lockForUpdate()->findOrFail($product->id);
            $sleeve = $sleeve === null ? $product->sleeveForSize($size) : ProductVariant::sleeve($sleeve);
            if ($sleeve === null) {
                throw ValidationException::withMessages(['jenis_lengan' => 'Pilih jenis lengan dan ukuran produk.']);
            }

            $key = ['user_id' => $userId, 'product_id' => $product->id, 'ukuran' => $size, 'jenis_lengan' => $sleeve];
            $items = ShoppingCard::where($key)->orderBy('id')->lockForUpdate()->get();
            if ($issue = $this->stockIssue($product, $size, $sleeve, $items->sum('qty') + $qty)) {
                throw ValidationException::withMessages(['qty' => $issue]);
            }

            $item = $items->first() ?? new ShoppingCard($key);
            $item->qty = (int) $item->qty + $qty;
            $item->save();

            return $item;
        }, 3);
    }

    public function changeQuantity(ShoppingCard $item, int $qty): void
    {
        DB::transaction(function () use ($item, $qty) {
            $product = Produk::where('is_active', true)->lockForUpdate()->findOrFail($item->product_id);
            $items = ShoppingCard::where([
                'user_id' => $item->user_id, 'product_id' => $item->product_id,
                'ukuran' => $item->ukuran, 'jenis_lengan' => $item->jenis_lengan,
            ])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $current = $items->get($item->id);
            if (! $current) {
                throw ValidationException::withMessages(['cart_id' => 'Item keranjang sudah berubah.']);
            }
            $otherQty = $items->sum('qty') - $current->qty;
            if ($issue = $this->stockIssue($product, $current->ukuran, $current->jenis_lengan, $otherQty + $qty)) {
                throw ValidationException::withMessages(['qty' => $issue]);
            }

            $current->update(['qty' => $qty]);
        }, 3);
    }

    public function changeVariant(ShoppingCard $item, string $sleeve, string $size): array
    {
        return DB::transaction(function () use ($item, $sleeve, $size) {
            $product = Produk::where('is_active', true)->lockForUpdate()->findOrFail($item->product_id);
            $items = ShoppingCard::where('user_id', $item->user_id)
                ->where('product_id', $product->id)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $current = $items->get($item->id);
            if (! $current) {
                throw ValidationException::withMessages(['cart_id' => 'Item keranjang sudah berubah.']);
            }

            $duplicates = $items->except($current->id)
                ->where('jenis_lengan', $sleeve)->where('ukuran', $size);
            $qty = $current->qty + $duplicates->sum('qty');
            if ($issue = $this->stockIssue($product, $size, $sleeve, $qty)) {
                throw ValidationException::withMessages(['ukuran' => $issue]);
            }

            ShoppingCard::whereKey($duplicates->modelKeys())->delete();
            $current->update(['jenis_lengan' => $sleeve, 'ukuran' => $size, 'qty' => $qty]);

            return $duplicates->modelKeys();
        }, 3);
    }

    public function checkoutIssue(iterable $items): ?string
    {
        $requested = [];
        foreach ($items as $item) {
            if (! $item->produk?->is_active) {
                return 'Ada produk di keranjang yang sudah tidak tersedia.';
            }

            $key = $item->product_id.'|'.$item->jenis_lengan.'|'.$item->ukuran;
            $requested[$key]['item'] = $item;
            $requested[$key]['qty'] = ($requested[$key]['qty'] ?? 0) + $item->qty;
        }

        foreach ($requested as ['item' => $item, 'qty' => $qty]) {
            if ($issue = $this->stockIssue($item->produk, (string) $item->ukuran, $item->jenis_lengan, $qty)) {
                return $issue;
            }
        }

        return null;
    }

    private function stockIssue(Produk $product, string $size, string $sleeve, int $qty): ?string
    {
        $available = $product->stockForSize($size, $sleeve);
        $label = ProductVariant::SLEEVES[$sleeve] ?? $sleeve;

        return $qty > $available
            ? 'Stok '.$product->nama_produk.' '.$label.' ukuran '.$size.' tidak mencukupi. Stok tersedia: '.$available.'.'
            : null;
    }
}
