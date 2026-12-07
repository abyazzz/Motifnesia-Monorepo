<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserAddress extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'label',
        'recipient_name',
        'phone_number',
        'address_line',
        'city',
        'province',
        'postal_code',
        'notes',
        'is_primary',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
    ];

    public function shippingLabel(): string
    {
        return implode(', ', array_filter([
            $this->recipient_name,
            $this->phone_number,
            $this->destinationAddress(),
        ]));
    }

    public function destinationAddress(): string
    {
        return implode(', ', array_filter([
            $this->address_line,
            trim($this->city.', '.$this->province.' '.$this->postal_code),
            $this->notes,
        ]));
    }

    // Relasi ke User
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
