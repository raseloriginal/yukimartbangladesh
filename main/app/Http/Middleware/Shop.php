<?php

namespace App\Http\Middleware;

use App\Models\Partner;
use App\Support\DbUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;

/** Finds the shop from its link. From here on the database shows only that shop's catalogue. */
class Shop
{
    public function handle(Request $request, Closure $next)
    {
        // A phone keyboard may type the first letter as a capital.
        $slug = strtolower($request->route('slug'));
        DbUser::visitor($slug);
        $shop = Partner::select('id', 'name', 'phone', 'slug', 'free_delivery_min')->first() ?? abort(404);

        app()->instance('shop', $shop);
        View::share('shop', $shop);
        URL::defaults(['slug' => $slug]);
        $request->route()->forgetParameter('slug');

        return $next($request);
    }
}
