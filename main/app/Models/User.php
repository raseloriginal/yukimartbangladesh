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

    /** The panel this person works in, as in its address: /partner. */
    public function panel(): string
    {
        return ['admin' => 'admin', 'delivery_man' => 'delivery', 'supplier' => 'supplier'][$this->role] ?? 'partner';
    }

    /** The first page of that panel. */
    public function home(): string
    {
        return route(['admin' => 'admin.partners', 'delivery' => 'trips.mine', 'supplier' => 'supplier', 'partner' => 'orders'][$this->panel()]);
    }

    public function isPartner(): bool
    {
        return $this->role === 'partner';
    }
}
