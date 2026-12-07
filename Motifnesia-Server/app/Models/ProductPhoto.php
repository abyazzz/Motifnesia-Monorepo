<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductPhoto extends Model
{
    protected $table = 'gambar_produk';

    public $timestamps = false;

    protected $fillable = ['path'];
}
