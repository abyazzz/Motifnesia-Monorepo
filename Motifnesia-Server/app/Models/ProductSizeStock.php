<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductSizeStock extends Model
{
    use HasFactory;

    protected $fillable = [
        'produk_id',
        'ukuran',
        'jenis_lengan',
        'sku',
        'stok',
        'reserved_qty',
        'low_stock_threshold',
    ];

    protected $casts = [
        'stok' => 'integer',
        'reserved_qty' => 'integer',
        'low_stock_threshold' => 'integer',
    ];

    protected $hidden = ['reserved_qty'];

    public function produk()
    {
        return $this->belongsTo(Produk::class, 'produk_id');
    }
}
