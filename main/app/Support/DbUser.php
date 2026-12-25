<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Tells PostgreSQL who is asking. Row Level Security reads this setting. */
final class DbUser
{
    public static function set(?int $id): void
    {
        DB::select("SELECT set_config('app.user_id', ?, false)", [(string) $id]);
    }
}
