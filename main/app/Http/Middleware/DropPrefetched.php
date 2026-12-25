<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** A page the browser fetched ahead of a tap is out of date once something was saved. Tells the browser to throw it away. */
class DropPrefetched
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! $request->isMethodSafe()) {
            $response->headers->set('Clear-Site-Data', '"prefetchCache"');
        }

        return $response;
    }
}
