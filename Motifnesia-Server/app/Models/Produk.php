<?php

namespace App\Models;

use App\Support\AssetUrl;
use App\Support\ProductVariant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Produk extends Model
{
    use HasFactory;

    protected $table = 'produk';

    protected $fillable = [
        'nama_produk',
        'harga',
        'material',
        'proses',
        'sku',
        'tags',
        'ukuran',
        'kategori',
        'gender',
        'jenis_lengan',
        'terjual',
        'is_active',
        'archived_at',
        'deskripsi',
        'diskon_persen',
        'harga_diskon',
        'filosofi_motif',
    ];

    protected $appends = ['gambar', 'stok', 'variant_stocks'];

    protected $with = ['coverPhoto', 'sizeStocks'];

    protected $hidden = ['coverPhoto'];

    protected $casts = [
        'harga' => 'decimal:2',
        'harga_diskon' => 'decimal:2',
        'terjual' => 'integer',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
        'diskon_persen' => 'integer',
    ];
    
    /**
     * Relasi ke OrderReview
     */
    public function reviews()
    {
        return $this->hasMany(OrderReview::class, 'produk_id');
    }

    public function sizeStocks()
    {
        return $this->hasMany(ProductSizeStock::class, 'produk_id');
    }

    public function coverPhoto()
    {
        return $this->belongsTo(ProductPhoto::class, 'id_gambar_produk');
    }

    public function photos()
    {
        return $this->hasMany(ProductPhoto::class, 'produk_id')->orderBy('id');
    }

    public function getGambarAttribute(): ?string
    {
        return $this->coverPhoto?->path;
    }

    public function photoGallery(): array
    {
        return $this->photos->map(fn (ProductPhoto $photo) => [
            'id' => $photo->id,
            'url' => AssetUrl::product($photo->path),
        ])->all();
    }

    public function warehouseStocks()
    {
        return $this->hasMany(WarehouseStock::class, 'produk_id');
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class, 'produk_id');
    }

    public function activeSizeStocks()
    {
        return $this->sizeStocks()->where('stok', '>', 0);
    }

    public function getStokAttribute(): int
    {
        return (int) $this->sizeStocks->sum('stok');
    }

    public function getVariantStocksAttribute(): array
    {
        $stocks = [];
        foreach ($this->sizeStocks as $stock) {
            $stocks[$stock->jenis_lengan][$stock->ukuran] = $stock->stok;
        }

        return $stocks;
    }

    public function totalsBySize(): array
    {
        return $this->sizeStocks->groupBy('ukuran')->map(fn ($stocks) => (int) $stocks->sum('stok'))->all();
    }

    public function sleeveForSize(?string $size): ?string
    {
        $sleeves = $this->sizeStocks->where('ukuran', strtoupper(trim((string) $size)))
            ->pluck('jenis_lengan')->unique();

        return $sleeves->count() === 1 ? $sleeves->first() : null;
    }

    public function stockForSize(?string $size, ?string $sleeve = null): int
    {
        $size = strtoupper(trim((string) $size));
        $sleeve = $sleeve === null ? $this->sleeveForSize($size) : ProductVariant::sleeve($sleeve);

        return (int) ($this->variant_stocks[$sleeve][$size] ?? 0);
    }

    public function getImageUrlAttribute(): string
    {
        return AssetUrl::product($this->gambar);
    }
}
