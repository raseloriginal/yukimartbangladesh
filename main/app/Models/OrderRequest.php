<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An order from a place no partner serves yet. Only the admin sees it. */
class OrderRequest extends Model
{
    protected $table = 'requests';

    protected $casts = ['items' => 'array'];
}
