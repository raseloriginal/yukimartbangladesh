<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Partner extends Model
{
    protected $casts = ['active' => 'boolean'];

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class)->orderBy('id');
    }

    /** The partner's own login. */
    public function owner(): HasOne
    {
        return $this->hasOne(User::class)->where('role', 'partner');
    }

    /** The address customers use, also inside the QR code. */
    public function link(): string
    {
        return rtrim(config('app.url'), '/').'/'.$this->slug;
    }
}
