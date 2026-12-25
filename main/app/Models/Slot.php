<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Slot extends Model
{
    use BelongsToPartner;

    protected $casts = ['active' => 'boolean'];

    /** PostgreSQL writes smallint[] as {0,1,2}. */
    protected function days(): Attribute
    {
        return Attribute::make(
            get: fn (string $value) => array_map(intval(...), explode(',', trim($value, '{}'))),
            set: fn (array $days) => '{'.implode(',', array_map(intval(...), $days)).'}',
        );
    }

    public function label(): string
    {
        return slot_label($this->name, $this->starts_at, $this->ends_at);
    }
}
