<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use BelongsToPartner;

    protected $hidden = ['password'];

    protected $casts = ['password' => 'hashed', 'active' => 'boolean'];

    protected $rememberTokenName = '';

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function canUseApp(): bool
    {
        return $this->active && ($this->role === 'admin' || $this->partner?->active);
    }

    public function isPartner(): bool
    {
        return $this->role === 'partner';
    }
}
