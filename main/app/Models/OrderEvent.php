<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderEvent extends Model
{
    use BelongsToPartner;

    const UPDATED_AT = null;
}
