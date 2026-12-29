<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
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
        Paginator::useBootstrapFive();

        RateLimiter::for('ai-actions', function (Request $request) {
            $maxPerMinute = max(1, (int) config('pricing.launch_safeguard.rate_limit_per_minute', 10));

            return Limit::perMinute($maxPerMinute)->by($request->user()?->id ?: $request->ip());
        });
    }
}
