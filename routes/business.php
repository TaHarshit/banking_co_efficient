<?php

use App\Http\Controllers\Business\BankManagerController;
use App\Http\Controllers\Business\BusinessAuthController;
use App\Http\Controllers\Business\BusinessDashboardController;
use App\Http\Controllers\Business\EmployeeController;
use App\Http\Controllers\Business\QuestionController;
use App\Http\Controllers\Business\SectionController;
use App\Http\Controllers\Business\SkillAssessmentExamController;
use App\Http\Controllers\Business\SkillAssessmentExamTemplateController;
use App\Http\Controllers\Business\SkillAssessmentQuestionController;
use App\Http\Controllers\Business\SkillAssessmentSectionController;
use App\Http\Controllers\Business\UserApprovalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Business Routes
|--------------------------------------------------------------------------
|
| Here is where you can register business routes for your application.
|
*/

// Language Switching Route for Business
Route::get('/locale/{locale}', function ($locale) {
    $supportedLocales = array_keys(config('localization.available_locales', ['en' => []]));
    if (in_array($locale, $supportedLocales)) {
        session(['locale' => $locale]);
    }

    return redirect()->back();
})->name('business.locale.switch');

// Public routes (no authentication required)
Route::controller(BusinessAuthController::class)->group(function () {
    Route::GET('/login', function () {
        return redirect()->route('business.login');
    });
    Route::POST('/login', 'Login')->middleware('throttle:login');
    Route::GET('/forgot-password', 'ShowForgotForm')->name('business.password.request');
    Route::POST('/forgot-password', 'SendResetLink')->middleware('throttle:password-reset')->name('business.password.email');
    Route::GET('/setup-password/{token}', 'ShowPasswordSetupForm')->name('business.password.setup');
    Route::POST('/setup-password', 'SetupPassword')->middleware('throttle:password-reset')->name('business.password.setup.submit');
    Route::GET('/manager/setup-password/{token}', 'ShowManagerPasswordSetupForm')->name('business.manager.password.setup');
    Route::POST('/manager/setup-password', 'SetupManagerPassword')->middleware('throttle:password-reset')->name('business.manager.password.setup.submit');
    Route::POST('/leave-impersonate', 'LeaveImpersonate')->name('business.leave_impersonate');
});

// Protected routes (authentication required)
Route::middleware(['business.auth'])->group(function () {
    Route::controller(\App\Http\Controllers\MfaController::class)->group(function () {
        Route::GET('/mfa/setup', 'showSetup')->name('business.mfa.setup');
        Route::POST('/mfa/setup', 'confirmSetup')->middleware('throttle:mfa')->name('business.mfa.setup.confirm');
        Route::POST('/mfa/skip', 'skipSetup')->name('business.mfa.setup.skip');
        Route::GET('/mfa/verify', 'showVerify')->name('business.mfa.verify');
        Route::POST('/mfa/verify', 'verify')->middleware('throttle:mfa')->name('business.mfa.verify.submit');
        Route::POST('/mfa/email-otp', 'sendEmailOtp')->middleware('throttle:mfa')->name('business.mfa.email_otp');
    });
    Route::controller(BusinessAuthController::class)->group(function () {
        Route::POST('/logout', 'Logout')->name('business.logout');
    });

    // Skill Assessment - Exam Results (Accessible to Bank Admin and Bank Manager)
    Route::controller(SkillAssessmentExamController::class)->group(function () {
        Route::GET('/skill-assessment/exam-results', 'ManageExams')->name('business.skill-assessment.exam-results');
        Route::GET('/skill-assessment/exam-results/view/{id}', 'ViewExam')->name('business.skill-assessment.exam-results.view');
        Route::POST('/skill-assessment/exam-results/score-answer', 'ScoreAnswer')->name('business.skill-assessment.exam-results.score');
    });

    // Routes restricted to Bank Administrators only
    Route::middleware(['business.admin_only'])->group(function () {
        Route::controller(BusinessDashboardController::class)->group(function () {
            Route::GET('/dashboard', 'Dashboard')->name('business.dashboard');
            Route::GET('/profile', 'Profile')->name('business.profile');
            Route::POST('/profile/update', 'UpdateProfile')->name('business.profile.update');
        });

        // Bank Managers Management
        Route::controller(BankManagerController::class)->group(function () {
            Route::GET('/managers', 'Index')->name('business.managers');
            Route::POST('/managers/store', 'Store')->name('business.managers.store');
            Route::POST('/managers/update/{id}', 'Update')->name('business.managers.update');
            Route::POST('/managers/send-reset-link/{id}', 'SendResetLink')->name('business.managers.send_reset_link');
            Route::POST('/managers/reset-mfa/{id}', 'ResetMfa')->name('business.managers.reset_mfa');
            Route::POST('/managers/status', 'ChangeStatus')->name('business.managers.status');
            Route::POST('/managers/delete/{id}', 'Delete')->name('business.managers.delete');
            Route::GET('/managers/{id}/assignments', 'GetAssignments')->name('business.managers.assignments');
            Route::POST('/managers/{id}/assignments', 'SyncAssignments')->name('business.managers.assignments.sync');
        });

        // Employee Management
        Route::controller(EmployeeController::class)->group(function () {
            Route::GET('/employees', 'Index')->name('business.employees');
            Route::GET('/employees/create', 'Create')->name('business.employees.create');
            Route::POST('/employees/store', 'Store')->name('business.employees.store');
            Route::GET('/employees/edit/{id}', 'Edit')->name('business.employees.edit');
            Route::POST('/employees/update/{id}', 'Update')->name('business.employees.update');
            Route::POST('/employees/delete/{id}', 'Delete')->name('business.employees.delete');
            Route::GET('/employees/import', 'ImportForm')->name('business.employees.import');
            Route::POST('/employees/import', 'Import')->name('business.employees.import.process');
        });

        // User Management & Approval
        Route::controller(UserApprovalController::class)->group(function () {
            Route::GET('/users', 'AllUsers')->name('business.users');
            Route::POST('/users/bulk-action', 'BulkAction')->name('business.users.bulkaction');
            Route::GET('/users/pending', 'PendingUsers')->name('business.users.pending');
            Route::POST('/users/approve/{id}', 'Approve')->name('business.users.approve');
            Route::POST('/users/reject/{id}', 'Reject')->name('business.users.reject');
            Route::POST('/users/remove/{id}', 'Remove')->name('business.users.remove');
        });

        // Personalized Experience - Section Management
        Route::controller(SectionController::class)->group(function () {
            Route::GET('/sections', 'Index')->name('business.sections');
            Route::GET('/sections/create', 'Create')->name('business.sections.create');
            Route::POST('/sections/store', 'Store')->name('business.sections.store');
            Route::GET('/sections/edit/{id}', 'Edit')->name('business.sections.edit');
            Route::POST('/sections/delete/{id}', 'Delete')->name('business.sections.delete');
            Route::POST('/sections/order', 'UpdateOrder')->name('business.sections.order');
            Route::POST('/sections/status', 'ChangeStatus')->name('business.sections.status');
        });

        // Personalized Experience - Question Management
        Route::controller(QuestionController::class)->group(function () {
            Route::GET('/sections/{sectionId}/questions', 'Index')->name('business.questions');
            Route::GET('/sections/{sectionId}/questions/create', 'Create')->name('business.questions.create');
            Route::POST('/sections/{sectionId}/questions/store', 'Store')->name('business.questions.store');
            Route::GET('/sections/{sectionId}/questions/edit/{id}', 'Edit')->name('business.questions.edit');
            Route::POST('/sections/{sectionId}/questions/delete/{id}', 'Delete')->name('business.questions.delete');
            Route::POST('/questions/order', 'UpdateOrder')->name('business.questions.order');
            Route::POST('/questions/status', 'ChangeStatus')->name('business.questions.status');
            Route::GET('/sections/{sectionId}/questions/export', 'Export')->name('business.questions.export');
            Route::POST('/sections/{sectionId}/questions/import', 'Import')->name('business.questions.import');
            Route::GET('/questions/download-example', 'DownloadExample')->name('business.questions.download-example');
            Route::POST('/sections/{sectionId}/questions/delete-all', 'DeleteAll')->name('business.questions.delete-all');
        });

        // Skill Assessment - Exam Management
        Route::controller(SkillAssessmentExamTemplateController::class)->group(function () {
            Route::GET('/skill-assessment/exams', 'ManageExamTemplates')->name('business.skill-assessment.exams');
            Route::GET('/skill-assessment/exams/create', 'CreateExamTemplate')->name('business.skill-assessment.exams.create');
            Route::POST('/skill-assessment/exams/store', 'StoreExamTemplate')->name('business.skill-assessment.exams.store');
            Route::GET('/skill-assessment/exams/edit/{id}', 'UpdateExamTemplate')->name('business.skill-assessment.exams.edit');
            Route::POST('/skill-assessment/exams/delete/{id}', 'DeleteExamTemplate')->name('business.skill-assessment.exams.delete');
            Route::POST('/skill-assessment/exams/status', 'ChangeStatus')->name('business.skill-assessment.exams.status');
        });

        // Skill Assessment - Section Management
        Route::controller(SkillAssessmentSectionController::class)->group(function () {
            Route::GET('/skill-assessment/sections', 'Index')->name('business.skill-assessment.sections');
            Route::GET('/skill-assessment/sections/create', 'Create')->name('business.skill-assessment.sections.create');
            Route::POST('/skill-assessment/sections/store', 'Store')->name('business.skill-assessment.sections.store');
            Route::GET('/skill-assessment/sections/edit/{id}', 'Edit')->name('business.skill-assessment.sections.edit');
            Route::POST('/skill-assessment/sections/delete/{id}', 'Delete')->name('business.skill-assessment.sections.delete');
            Route::POST('/skill-assessment/sections/status', 'ChangeStatus')->name('business.skill-assessment.sections.status');
        });

        // Skill Assessment - Question Management
        Route::controller(SkillAssessmentQuestionController::class)->group(function () {
            Route::GET('/skill-assessment/sections/{sectionId}/questions', 'Index')->name('business.skill-assessment.questions');
            Route::GET('/skill-assessment/sections/{sectionId}/questions/create', 'Create')->name('business.skill-assessment.questions.create');
            Route::POST('/skill-assessment/sections/{sectionId}/questions/store', 'Store')->name('business.skill-assessment.questions.store');
            Route::GET('/skill-assessment/sections/{sectionId}/questions/edit/{id}', 'Edit')->name('business.skill-assessment.questions.edit');
            Route::POST('/skill-assessment/sections/{sectionId}/questions/delete/{id}', 'Delete')->name('business.skill-assessment.questions.delete');
            Route::POST('/skill-assessment/questions/status', 'ChangeStatus')->name('business.skill-assessment.questions.status');
            Route::GET('/skill-assessment/sections/{sectionId}/questions/export', 'Export')->name('business.skill-assessment.questions.export');
            Route::POST('/skill-assessment/sections/{sectionId}/questions/import', 'Import')->name('business.skill-assessment.questions.import');
            Route::GET('/skill-assessment/questions/download-example', 'DownloadExample')->name('business.skill-assessment.questions.download-example');
            Route::POST('/skill-assessment/sections/{sectionId}/questions/delete-all', 'DeleteAll')->name('business.skill-assessment.questions.delete-all');
        });

        // Contact Us Management
        Route::controller(\App\Http\Controllers\Business\ContactUsController::class)->group(function () {
            Route::GET('/contacts', 'Index')->name('business.contacts');
            Route::POST('/contacts/send', 'Send')->name('business.contacts.send');
            Route::GET('/contacts/view/{id}', 'ViewContact')->name('business.contacts.view');
            Route::POST('/contacts/reply/{id}', 'Reply')->name('business.contacts.reply');
            Route::POST('/contacts/delete/{id}', 'Delete')->name('business.contacts.delete');
        });

        // Business Policies
        Route::controller(\App\Http\Controllers\Business\BusinessPolicyController::class)->group(function () {
            Route::GET('/policies', 'index')->name('business.policies.index');
            Route::POST('/policies/message', 'updateMessage')->name('business.policies.message.update');
            Route::GET('/policies/create', 'create')->name('business.policies.create');
            Route::POST('/policies/store', 'store')->name('business.policies.store');
            Route::GET('/policies/edit/{id}', 'edit')->name('business.policies.edit');
            Route::POST('/policies/update/{id}', 'update')->name('business.policies.update');
            Route::POST('/policies/delete/{id}', 'destroy')->name('business.policies.destroy');
            Route::POST('/policies/import', 'import')->name('business.policies.import');
        });

        // Business Activity Logs
        Route::controller(\App\Http\Controllers\Business\BusinessActivityLogController::class)->group(function () {
            Route::GET('/activity-logs', 'index')->name('business.activity_logs.index');
        });

        // Business Settings / Privacy Policy
        Route::controller(\App\Http\Controllers\Business\BusinessSettingController::class)->group(function () {
            Route::GET('/privacy-policy', 'privacyPolicy')->name('business.privacy_policy');
            Route::POST('/privacy-policy', 'updatePrivacyPolicy')->name('business.privacy_policy.update');
        });
    });
});
