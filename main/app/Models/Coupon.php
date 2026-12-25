<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use BelongsToPartner;

    protected $casts = ['active' => 'boolean', 'expires_on' => 'date'];
}
