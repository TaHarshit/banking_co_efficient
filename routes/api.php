<?php

use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\ClientCaseController;
use App\Http\Controllers\Api\ContactUsController;
use App\Http\Controllers\Api\NotificationsController;
use App\Http\Controllers\Api\PdfQuestionController;
use App\Http\Controllers\Api\PersonalizedExperienceController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\UserSubscriptionsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::POST('contact_us', [\App\Http\Controllers\Api\ContactUsController::class, 'Submit'])
    ->middleware('throttle:contact-us')
    ->name('contactus');
Route::POST('webhooks/apple-notifications', [\App\Http\Controllers\Api\AppleWebhookController::class, 'handle'])->name('webhooks.apple-notifications');
Route::POST('webhooks/stripe-coaching', [\App\Http\Controllers\Web\CoachingPaymentController::class, 'webhook'])->name('webhooks.stripe-coaching');

Route::middleware(['basicFilter'])->group(function () {
    Route::controller(UserController::class)->group(function () {
        Route::POST('user/signup', 'SignUp')->middleware('throttle:login');
        Route::POST('user/login', 'Login')->middleware('throttle:login');
        Route::GET('/setting', 'GetSetting');
        Route::POST('user/forgot_password', 'ForgotPassword')->middleware('throttle:password-reset');
        Route::POST('email/subscribe', 'subscribe')->middleware('throttle:contact-us');
        Route::POST('email/unsubscribe', 'unsubscribe')->middleware('throttle:contact-us');
    });

    Route::controller(ContactUsController::class)->group(function () {
        Route::POST('contact_us/submit', 'Submit')->middleware('throttle:contact-us');
    });

    Route::middleware(['auth:api', 'active.api_user'])->group(function () {
        Route::controller(UserController::class)->group(function () {
            Route::POST('user/get_profile', 'GetProfile');
            Route::POST('user/get_status', 'GetStatus');
            Route::POST('user/complete_profile', 'CompleteProfile');
            Route::POST('user/profile_image_update', 'UpdateProfileImages');
            Route::POST('user/change_password', 'ChangePassword');
            Route::POST('user/join-business', 'JoinBusiness');
            Route::GET('user/export-data', 'ExportData');
            Route::POST('user/delete_account', 'DeleteAccount');
            Route::POST('user/logout', 'Logout');
        });

        Route::controller(NotificationsController::class)->group(function () {
            Route::GET('notifications/get', 'GetNotifications');
        });

        // Personalized Experience - All endpoints require authentication
        Route::controller(PersonalizedExperienceController::class)->group(function () {
            Route::GET('experience/sections', 'GetSections');
            Route::POST('experience/submit', 'SubmitResponses');
            Route::GET('experience/responses', 'GetResponses');
            Route::GET('experience/status', 'GetStatus');
            Route::POST('experience/consent', 'UpdateConsent');
        });

        // Skill Assessment - All endpoints require authentication
        Route::controller(\App\Http\Controllers\Api\SkillAssessmentController::class)->group(function () {
            Route::GET('skill-assessment/exams', 'getExams');
            Route::GET('skill-assessment/sections/{exam_template_id}', 'getSections');
            Route::POST('skill-assessment/start/{exam_template_id}', 'startExam');
            Route::POST('skill-assessment/submit/{exam_id}', 'submitExam');
            Route::GET('skill-assessment/result/{exam_id}', 'getResult');
            Route::GET('skill-assessment/history', 'getHistory');
        });

        Route::controller(PdfQuestionController::class)->group(function () {
            Route::POST('pdf/ask', 'ask')->middleware('throttle:ai-actions');
            Route::GET('pdf/history', 'getHistory');
            Route::GET('pdf/status', 'status');

            // Chat Sessions Management
            Route::POST('pdf/sessions/list', 'getSessions');
            Route::POST('pdf/sessions/create', 'createSession');
            Route::POST('pdf/sessions/rename', 'renameSession');
            Route::POST('pdf/sessions/delete', 'deleteSession');
        });

        // Client & Client Case Management
        Route::controller(ClientCaseController::class)->group(function () {
            Route::get('clients', 'getClientsList');
            Route::post('clients', 'saveClient');
            Route::delete('clients/{id}', 'deleteClient');
            Route::post('clients/delete/{id?}', 'deleteClient');
            Route::post('delete-client/{id?}', 'deleteClient');
            Route::post('client-cases', 'store');
            Route::get('client-cases', 'index');
            Route::get('client-cases/clients', 'clients');
            Route::match(['get', 'post'], 'client-cases/check-client-id', 'checkClientId');
            Route::match(['get', 'post'], 'client-cases/summary', 'summarizeClientCases')->middleware('throttle:ai-actions');
            Route::match(['get', 'post'], 'client-cases/export-summary', 'exportSummaryPdf');
            Route::match(['get', 'post'], 'client-cases/summary/export-pdf', 'exportSummaryPdf');
            Route::get('client-cases/{id}', 'show');
            Route::post('delete-client-cases/{id}', 'destroy');
            Route::get('client-cases/{id}/export-plan', 'exportPlan');
            Route::get('case-study-sections', 'caseStudySections');
        });

        // AI Case Analysis and Plan Generation (async queue-based)
        // POST endpoints return a job_id immediately; poll GET ai/job-status/{job_id} for results.
        Route::controller(ClientCaseController::class)->group(function () {
            Route::post('ai/analyze-case', 'analyzeCase')->middleware('throttle:ai-actions');
            Route::post('ai/generate-plan', 'generatePlan')->middleware('throttle:ai-actions');
            Route::get('ai/job-status/{job_id}', 'getAiJobStatus');
            Route::post('ai/rate-plan', 'ratePlan');
            Route::match(['get', 'post'], 'ai/client-cases-summary', 'summarizeClientCases')->middleware('throttle:ai-actions');
            Route::match(['get', 'post'], 'ai/export-summary', 'exportSummaryPdf');
            Route::match(['get', 'post'], 'ai/client-cases-summary/export-pdf', 'exportSummaryPdf');
        });

        Route::controller(UserSubscriptionsController::class)->group(function () {
            Route::POST('transactions/init-payment', 'InitPayment');
            Route::POST('transactions/complete-payment', 'CompletePayment');
            Route::match(['get', 'post'], 'transactions/get_user_current_plan', 'GetUserCurrentPlan');
        });

        // Secure Book PDF Access & Watermark Metadata
        Route::controller(BookController::class)->group(function () {
            Route::POST('book/secure-access', 'getSecureAccess');
            Route::GET('book/details', 'details');
        });

        // Online Coaching & Webinars
        Route::prefix('coaching')->controller(\App\Http\Controllers\Api\CoachingController::class)->group(function () {
            Route::GET('/home', 'home');
            Route::GET('/available-slots', 'availableSlots');
            Route::GET('/request-options', 'requestOptions');
            Route::POST('/requests', 'storeRequest');
            Route::GET('/requests/{id}', 'showRequest');
            Route::POST('/requests/{id}/accept', 'acceptSlot');
            Route::POST('/requests/{id}/suggest-time', 'suggestAnotherTime');
            Route::POST('/bookings/{id}/checkout', 'initCheckout');
            Route::GET('/bookings/{id}/status', 'bookingStatus');
            Route::POST('/bookings/{id}/cancel', 'cancelBooking');
            Route::GET('/seminars/{id}', 'showSeminar');
            Route::POST('/seminars/{id}/reserve', 'reserveSeminar');
            Route::GET('/bookings/{id}/calendar.ics', 'downloadIcs');
        });

    });

    // Temporary Signed Streaming URL for Book PDF (Protected by URL signature & session token)
    Route::GET('book/stream/{token}', [BookController::class, 'stream'])->name('api.book.stream');
});
