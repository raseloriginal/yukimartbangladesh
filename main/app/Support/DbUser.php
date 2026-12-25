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

    /** A visitor of one shop's website. Nobody is logged in there, not even the partner looking at their own shop. */
    public static function visitor(string $slug): void
    {
        DB::select("SELECT set_config('app.user_id', '', false), set_config('app.shop', ?, false)", [$slug]);
    }
}
