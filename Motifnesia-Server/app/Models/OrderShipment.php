<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderShipment extends Model
{
    public const PHONE_PATTERN = '/\A\+?[0-9][0-9 ()-]{6,23}\z/';

    protected $fillable = [
        'recipient_name', 'recipient_phone', 'address', 'carrier', 'service',
        'tracking_number', 'notes', 'photo_path', 'dispatched_at', 'dispatched_by',
    ];

    protected $hidden = ['photo_path'];

    protected $casts = ['dispatched_at' => 'datetime'];

    public function dispatcher()
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }
}
