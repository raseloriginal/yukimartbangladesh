<?php

namespace App\Providers;

use App\Support\UserProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::unguard(); // controllers pass only validated fields
        Model::shouldBeStrict(! $this->app->isProduction());
        TrustProxies::at(array_filter(array_map('trim', explode(',', config('app.trusted_proxies')))));
        Auth::provider('yukimart', fn ($app, $config) => new UserProvider($app['hash'], $config['model']));
    }
}
