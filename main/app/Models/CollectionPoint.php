<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CollectionPoint extends Model
{
    use BelongsToPartner;

    protected $casts = ['active' => 'boolean', 'lat' => 'float', 'lng' => 'float'];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'supplier_products', 'point_id', 'product_id')->withPivot('cost_price');
    }

    public function login(): HasOne
    {
        return $this->hasOne(User::class, 'point_id');
    }
}
