<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('contacto', function (Request $request) {
            $perMinute = (int) config('contacto.rate_limit_per_minute', 5);

            return Limit::perMinute($perMinute)->by($request->ip());
        });

        RateLimiter::for('admin-login', function (Request $request) {
            $key = $request->ip().'|'.(string) $request->input('username');

            return Limit::perMinute(10)->by($key);
        });
    }
}
