<?php

namespace App\Http\Middleware;

use App\Support\DbUser;
use Closure;
use Illuminate\Http\Request;

/** Start every request as nobody, so a reused connection never keeps the last person's access. */
class ForgetDbUser
{
    public function handle(Request $request, Closure $next)
    {
        DbUser::set(null);

        return $next($request);
    }
}
