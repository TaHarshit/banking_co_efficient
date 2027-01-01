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

        RateLimiter::for('login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinute(10)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('mfa', function (Request $request) {
            $actorKey = auth()->id() ?: auth()->guard('business')->id() ?: auth()->guard('business_manager')->id() ?: $request->ip();

            return Limit::perMinute(10)->by((string) $actorKey.'|'.$request->ip());
        });

        RateLimiter::for('password-reset', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));

            return Limit::perMinutes(15, 5)->by($email.'|'.$request->ip());
        });

        RateLimiter::for('contact-us', function (Request $request) {
            return Limit::perMinutes(10, 10)->by($request->ip());
        });
    }
}
