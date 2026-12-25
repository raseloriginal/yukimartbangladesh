<?php

namespace App\Http\Middleware;

use App\Support\DbUser;
use Closure;
use Illuminate\Http\Request;

/** The customer website. From here on the database shows only what any visitor may see, whoever is logged in. */
class Shop
{
    public function handle(Request $request, Closure $next)
    {
        DbUser::visitor();

        return $next($request);
    }
}
