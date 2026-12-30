<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A product in the admin's list. What a partner sells of it, and at which price, is a Product. */
class Catalogue extends Model
{
    protected $table = 'catalogue';

    protected $casts = ['active' => 'boolean', 'per_order' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function photoUrl(): ?string
    {
        return Product::photoLink($this->photo);
    }
}
