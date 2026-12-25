<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerLedger extends Model
{
    use BelongsToPartner;

    protected $table = 'customer_ledger';

    const UPDATED_AT = null;
}
