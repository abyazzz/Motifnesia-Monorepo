<?php

namespace App\Services;

use App\Models\Produk;
use App\Support\AssetUrl;
use App\Support\ProductVariant;
use Illuminate\Validation\ValidationException;

class ProductService
{
    /**
     * Calculate discounted price
     * 
     * @param float $originalPrice
     * @param int $discountPercent
     * @return float
     */
    public function calculateDiscountedPrice(float $originalPrice, int $discountPercent): float
    {
        if ($discountPercent < 0 || $discountPercent > 100) {
            return $originalPrice;
        }
        
        return $originalPrice - ($originalPrice * ($discountPercent / 100));
    }
    
    /**
     * Prepare product data untuk create/update
     * 
     * @param array $data
     * @return array
     */
    public function prepareProductData(array $data): array
    {
        $hargaAsli = $data['price'];
        $diskonPersen = $data['diskon_persen'] ?? 0;
        $hargaDiskon = $this->calculateDiscountedPrice($hargaAsli, $diskonPersen);
        
        $productData = [
            'nama_produk'   => $data['name'],
            'deskripsi'     => $data['description'],
            'harga'         => $hargaAsli,
            'kategori'      => $data['category'],
            'gender'        => $this->normalizeGenderCategory($data['category'] ?? null),
            'material'      => $data['material'] ?? null,
            'proses'        => $data['process'] ?? null,
            'sku'           => $data['sku'] ?? null,
            'tags'          => $data['tags'] ?? null,
            'ukuran'        => $data['ukuran'] ?? null,
            'jenis_lengan'  => $data['jenis_lengan'] ?? null,
            'diskon_persen' => $diskonPersen,
            'harga_diskon'  => $hargaDiskon,
            'filosofi_motif' => $data['filosofi_motif'] ?? null,
        ];
        
        return $productData;
    }

    public function normalizeGenderCategory(?string $category): ?string
    {
        $category = trim((string) $category);

        foreach (['Pria', 'Wanita', 'Anak-anak'] as $gender) {
            if (strcasecmp($category, $gender) === 0) {
                return $gender;
            }
        }

        return null;
    }

    public static function variantStockRules(): array
    {
        return [
            'variant_stocks' => 'nullable|array:pendek,panjang',
            'variant_stocks.*' => 'required|array:S,M,L,XL',
            'variant_stocks.*.*' => 'nullable|integer|min:0|max:1000000',
        ];
    }

    public function normalizeVariantStocks(array $data): array
    {
        if (! empty($data['variant_stocks'])) {
            return array_map(fn (array $sizes) => array_map('intval', $sizes), $data['variant_stocks']);
        }

        $sleeve = ProductVariant::sleeve($data['jenis_lengan'] ?? null) ?? 'pendek';
        $stocks = array_intersect_key($data['size_stocks'] ?? [], array_flip(ProductVariant::SIZES));
        if ($stocks !== []) {
            return [$sleeve => array_map('intval', $stocks)];
        }

        $sizes = array_values(array_intersect(
            array_unique(array_map('trim', explode(',', strtoupper($data['ukuran'] ?? '')))),
            ProductVariant::SIZES,
        )) ?: ['M'];
        $total = (int) ($data['stock'] ?? 0);
        $stocks = [];
        foreach ($sizes as $index => $size) {
            $stocks[$size] = intdiv($total, count($sizes)) + (int) ($index < $total % count($sizes));
        }

        return [$sleeve => $stocks];
    }

    public function initializeVariantStocks(Produk $product, array $stocks): void
    {
        foreach ($stocks as $sleeve => $sizes) {
            foreach ($sizes as $size => $qty) {
                $variant = ['jenis_lengan' => $sleeve, 'ukuran' => $size, 'stok' => $qty];
                $product->sizeStocks()->create($variant + ['sku' => ProductVariant::sku($product->sku, $sleeve, $size)]);
                $product->warehouseStocks()->create($variant);
            }
        }
        $product->unsetRelation('sizeStocks');
    }

    public function validateStockUnchanged(Produk $product, array $data): void
    {
        $message = 'Ubah stok melalui pengadaan dan stock opname.';
        if (isset($data['stock']) && (int) $data['stock'] !== $product->stok) {
            throw ValidationException::withMessages(['stock' => $message]);
        }
        $totals = $product->totalsBySize();
        foreach ($data['size_stocks'] ?? [] as $size => $qty) {
            if ($qty !== null && (int) $qty !== ($totals[$size] ?? 0)) {
                throw ValidationException::withMessages(['size_stocks.'.$size => $message]);
            }
        }
        foreach ($data['variant_stocks'] ?? [] as $sleeve => $sizes) {
            foreach ($sizes as $size => $qty) {
                if ($qty !== null && (int) $qty !== $product->stockForSize($size, $sleeve)) {
                    throw ValidationException::withMessages(['variant_stocks.'.$sleeve.'.'.$size => $message]);
                }
            }
        }
    }

    public function updateVariantSkus(Produk $product): void
    {
        if ($product->wasChanged('sku')) {
            foreach ($product->sizeStocks as $variant) {
                $variant->update(['sku' => ProductVariant::sku($product->sku, $variant->jenis_lengan, $variant->ukuran)]);
            }
        }
    }

    /**
     * Get product with calculated rating
     * 
     * @param Produk $product
     * @return array
     */
    public function formatProductWithRating(Produk $product): array
    {
        $avgRating = $product->reviews()
            ->where('moderation_status', 'approved')
            ->avg('rating') ?? 5.0;
        return [
            'id'            => $product->id,
            'nama'          => $product->nama_produk ?? '',
            'harga'         => $product->harga ?? 0,
            'harga_diskon'  => $product->harga_diskon ?? $product->harga ?? 0,
            'diskon_persen' => $product->diskon_persen ?? 0,
            'gambar'        => $product->gambar ?? '',
            'deskripsi'     => $product->deskripsi ?? '',
            'stok'          => $product->stok ?? 0,
            'size_stocks'   => $product->totalsBySize(),
            'variant_stocks' => $product->variant_stocks,
            'terjual'       => $product->terjual ?? 0,
            'rating'        => round($avgRating, 1),
            'gambar_url'    => AssetUrl::product($product->gambar),
        ];
    }
}
