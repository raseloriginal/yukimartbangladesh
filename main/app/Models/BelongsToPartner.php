<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** New rows get the signed-in user's partner_id. Reading is limited by Row Level Security. */
trait BelongsToPartner
{
    protected static function bootBelongsToPartner(): void
    {
        static::creating(function (Model $model) {
            $model->partner_id ??= auth()->user()?->partner_id;
        });
    }
}
