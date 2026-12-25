<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Tells PostgreSQL who is asking. Row Level Security reads these settings. */
final class DbUser
{
    public static function set(?int $id): void
    {
        DB::select("SELECT set_config('app.user_id', ?, false), set_config('app.shop', '', false)", [(string) $id]);
    }

    /** A visitor of the customer website. Nobody is logged in there, not even a partner looking at it. */
    public static function visitor(): void
    {
        DB::select("SELECT set_config('app.user_id', '', false), set_config('app.shop', '1', false)");
    }
}
