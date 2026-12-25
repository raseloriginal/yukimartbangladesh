<?php

use App\Http\Middleware\DropPrefetched;
use App\Http\Middleware\EnglishDigits;
use App\Http\Middleware\ForgetDbUser;
use App\Http\Middleware\Role;
use App\Http\Middleware\Shop;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(EnglishDigits::class);
        $middleware->web(prepend: [ForgetDbUser::class]);
        // A new password logs out that person's other phones.
        $middleware->web(append: [AuthenticateSession::class, DropPrefetched::class]);
        $middleware->alias(['role' => Role::class, 'shop' => Shop::class]);
        // A page of a panel, opened without a login, asks for the login of that panel.
        $middleware->redirectGuestsTo(fn () => route('login', panel() ?? 'partner'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson());
    })->create();
