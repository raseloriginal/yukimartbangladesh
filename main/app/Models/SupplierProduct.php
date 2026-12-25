<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierProduct extends Model
{
    use BelongsToPartner;

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;
}
