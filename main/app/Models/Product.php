<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use BelongsToPartner;

    protected $casts = ['active' => 'boolean'];

    public function costs(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function photoUrl(): ?string
    {
        return match (true) {
            ! $this->photo => null,
            str_starts_with($this->photo, '/images/') => $this->photo,   // sample pictures
            default => Storage::disk('public')->url($this->photo),
        };
    }
}
