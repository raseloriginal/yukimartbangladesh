<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Usage: role:partner,staff. A switched-off person or partner is logged out at once. */
class Role
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        $user = $request->user();

        if (! $user->canUseApp()) {
            $panel = $user->panel();
            auth()->logout();
            $request->session()->invalidate();
            abort_if($request->expectsJson(), 401);

            return redirect()->route('login', $panel)->with('error', t('login.switched_off'));
        }

        abort_unless(in_array($user->role, $roles, true), 403);

        return $next($request);
    }
}
