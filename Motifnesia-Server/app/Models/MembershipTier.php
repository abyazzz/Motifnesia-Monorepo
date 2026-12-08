<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipTier extends Model
{
    public const CODES = ['bronze', 'silver', 'gold'];

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['name', 'minimum_spending', 'discount_percent', 'rupiah_per_point', 'points_multiplier'];

    protected $casts = [
        'minimum_spending' => 'integer', 'discount_percent' => 'integer',
        'rupiah_per_point' => 'integer', 'points_multiplier' => 'float',
    ];
}
