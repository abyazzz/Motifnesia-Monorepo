<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MetodePembayaran extends Model
{
    use HasFactory;

    public const MIDTRANS_MANDIRI = 'echannel';
    public const MIDTRANS_QRIS = 'other_qris';

    protected $table = 'metode_pembayaran';
    protected $fillable = ['nama_pembayaran', 'deskripsi_pembayaran'];

    public function scopeForCheckout(Builder $query, bool $midtrans): Builder
    {
        return $midtrans
            ? $query->whereIn('midtrans_channel', [self::MIDTRANS_MANDIRI, self::MIDTRANS_QRIS])
            : $query->whereNull('midtrans_channel');
    }
}
