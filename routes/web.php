<?php

use App\Http\Controllers\Api\UserController as ApiUserController;
use App\Http\Controllers\Business\BusinessAuthController;
use Illuminate\Support\Facades\Route;

// Root URL: Business Login
Route::controller(BusinessAuthController::class)->group(function () {
    Route::GET('/', 'ShowLoginForm')->name('business.login');
    Route::POST('/login', 'Login')->middleware('throttle:login')->name('business.login.submit');
    Route::POST('/', 'Login')->middleware('throttle:login');
});

// Redirect /business to dashboard if authenticated, or login
Route::get('/business', function () {
    syncRememberedBusinessSession();

    if (auth()->guard('business_manager')->check()) {
        return redirect()->route('business.skill-assessment.exam-results');
    }

    if (auth()->guard('business')->check()) {
        if (session('business_role') === 'manager') {
            return redirect()->route('business.skill-assessment.exam-results');
        }

        if (session('business_role') === 'admin') {
            return redirect()->route('business.dashboard');
        }
    }

    return redirect()->route('business.login');
});

// Mobile User Password Reset Web Views (CSRF protected)
Route::GET('user/reset_password/{token}', [ApiUserController::class, 'ResetPassword'])->name('password.reset');
Route::POST('user/update_password', [ApiUserController::class, 'UpdatePassword'])
    ->middleware('throttle:password-reset')
    ->name('updatepassword');

// Coaching Stripe Checkout Web Landing Pages
Route::controller(\App\Http\Controllers\Web\CoachingPaymentController::class)->prefix('coaching/payment')->name('coaching.payment.')->group(function () {
    Route::GET('/success', 'success')->name('success');
    Route::GET('/cancel', 'cancel')->name('cancel');
});

// Include business routes with prefix
Route::prefix('business')->group(base_path('routes/business.php'));
