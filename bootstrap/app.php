<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->prefix('admin')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: ['127.0.0.1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']);

        $middleware->redirectGuestsTo(function (\Illuminate\Http\Request $request) {
            if ($request->is('admin*')) {
                return route('login');
            }

            return route('business.login');
        });

        $middleware->alias([
            'basicFilter' => \App\Http\Middleware\VerifyApiMiddleware::class,
            'active.api_user' => \App\Http\Middleware\EnsureApiUserActive::class,
            'business.auth' => \App\Http\Middleware\BusinessAuth::class,
            'admin.auth' => \App\Http\Middleware\AdminAuth::class,
            'business.admin_only' => \App\Http\Middleware\EnsureBankAdmin::class,
        ]);

        // Add SetLocale middleware to web group for language switching
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
