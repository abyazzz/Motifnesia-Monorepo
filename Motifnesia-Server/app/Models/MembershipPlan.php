<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipPlan extends Model
{
    protected $fillable = ['name', 'price', 'duration_days', 'discount_percent', 'is_active'];

    protected $casts = ['price' => 'integer', 'duration_days' => 'integer', 'discount_percent' => 'integer', 'is_active' => 'boolean'];
}
