<?php

use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\ContactUsController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\DistributorsController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\QuotationController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\PostController;
use App\Http\Controllers\Admin\ReceptionController;
use App\Http\Controllers\Admin\UserSubController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\BusinessController;
use App\Http\Controllers\Admin\PdfController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::controller(UserController::class)->group(function () {
    Route::GET('/', 'index')->name('login');
    Route::GET('/login', 'index')->name('admin.login');
    Route::POST('/user/sign-in', 'Signin')->name('signin');
    Route::GET('/error/404', 'Error404')->name('error404');
});

// Language Switching Route
Route::get('/locale/{locale}', function ($locale) {
    $supportedLocales = array_keys(config('localization.available_locales', ['en' => []]));
    if (in_array($locale, $supportedLocales)) {
        session(['locale' => $locale]);
    }
    return redirect()->back();
})->name('locale.switch');

Route::group(['middleware' => ['auth', 'admin.auth']], function () {

    Route::controller(\App\Http\Controllers\MfaController::class)->group(function () {
        Route::GET('/mfa/setup', 'showSetup')->name('admin.mfa.setup');
        Route::POST('/mfa/setup', 'confirmSetup')->name('admin.mfa.setup.confirm');
        Route::POST('/mfa/skip', 'skipSetup')->name('admin.mfa.setup.skip');
        Route::GET('/mfa/verify', 'showVerify')->name('admin.mfa.verify');
        Route::POST('/mfa/verify', 'verify')->name('admin.mfa.verify.submit');
        Route::POST('/mfa/email-otp', 'sendEmailOtp')->name('admin.mfa.email_otp');
    });

    Route::controller(UserController::class)->group(function () {
        Route::GET('/dashboard/index', 'Dashboard')->name('dashboard');
        Route::GET('/user/logout', 'Logout')->name('logout');
        Route::GET('/user/setting', [UserController::class, 'EditProfile'])->name('setting');
        Route::POST('/update-profile', [UserController::class, 'updateProfile'])->name('updateprofile');

        Route::GET('/user/index', 'ManageUsers')->name('manageusers');
        Route::GET('/user/export', 'ExportUsers')->name('exportusers');
        Route::GET('/user/create', 'CreateUser')->name('createuser');
        Route::GET('/user/update/{id}', 'UpdateUser')->name('updateuser');
        Route::GET('/user/delete/{id}', 'DeleteUser')->name('deleteuser');
        Route::POST('/user/bulk-action', 'BulkAction')->name('user.bulkaction');
        Route::POST('/user/store', 'StoreUser')->name('storeuser');
        Route::POST('/user/send-reset-link/{id}', 'SendResetLink')->name('admin.users.send_reset_link');
        Route::POST('/user/reset-mfa/{id}', 'ResetMfa')->name('admin.users.reset_mfa');
        Route::POST('user/change-status', 'ChangeStatus')->name('changeuserstatus');
    });

    Route::controller(SettingsController::class)->group(function () {
        Route::GET('/settings/{id}', 'Index')->name('addeditsetting');
        Route::POST('/settings/store', 'StoreSetting')->name('storesettings');
    });

    // Personalized Experience - Sections
    Route::controller(SectionController::class)->group(function () {
        Route::GET('/sections/index', 'ManageSections')->name('managesections');
        Route::GET('/sections/create', 'CreateSection')->name('createsection');
        Route::GET('/sections/update/{id}', 'UpdateSection')->name('updatesection');
        Route::POST('/sections/store', 'StoreSection')->name('storesection');
        Route::GET('/sections/delete/{id}', 'DeleteSection')->name('deletesection');
        Route::POST('/sections/change-status', 'ChangeStatus')->name('changesectionstatus');
        Route::POST('/sections/update-order', 'UpdateOrder')->name('updatesectionorder');
    });

    // Personalized Experience - Questions
    Route::controller(QuestionController::class)->group(function () {
        Route::GET('/questions/index/{section_id}', 'ManageQuestions')->name('managequestions');
        Route::GET('/questions/create/{section_id}', 'CreateQuestion')->name('createquestion');
        Route::GET('/questions/update/{id}', 'UpdateQuestion')->name('updatequestion');
        Route::POST('/questions/store', 'StoreQuestion')->name('storequestion');
        Route::GET('/questions/delete/{id}', 'DeleteQuestion')->name('deletequestion');
        Route::POST('/questions/change-status', 'ChangeStatus')->name('changequestionstatus');
        Route::GET('/questions/export/{section_id}', 'ExportQuestions')->name('exportquestions');
        Route::match(['get', 'post'], '/questions/import', 'ImportQuestions')->name('importquestions');
        Route::GET('/questions/download-example', 'DownloadExample')->name('downloadexample');
        Route::GET('/questions/delete-all/{section_id}', 'DeleteAllQuestions')->name('deleteallquestions');
    });

    // Business Management
    Route::controller(BusinessController::class)->group(function () {
        Route::GET('/business/index', 'ManageBusinesses')->name('managebusinesses');
        Route::GET('/business/create', 'CreateBusiness')->name('createbusiness');
        Route::GET('/business/update/{id}', 'UpdateBusiness')->name('updatebusiness');
        Route::POST('/business/store', 'StoreBusiness')->name('storebusiness');
        Route::GET('/business/delete/{id}', 'DeleteBusiness')->name('deletebusiness');
        Route::POST('/business/change-status', 'ChangeStatus')->name('changebusinessstatus');
        Route::GET('/business/resend-invitation/{id}', 'ResendInvitation')->name('resendbusinessinvitation');
        Route::GET('/business/login-as/{id}', 'LoginAsBusiness')->name('loginasbusiness');
    });

    // Skill Assessment - Exam Templates
    Route::controller(\App\Http\Controllers\Admin\SkillAssessmentExamTemplateController::class)->group(function () {
        Route::GET('/skill-assessment/exam-templates/index', 'ManageExamTemplates')->name('manageskillassessmentexamtemplates');
        Route::GET('/skill-assessment/exam-templates/create', 'CreateExamTemplate')->name('createskillassessmentexamtemplate');
        Route::GET('/skill-assessment/exam-templates/update/{id}', 'UpdateExamTemplate')->name('updateskillassessmentexamtemplate');
        Route::POST('/skill-assessment/exam-templates/store', 'StoreExamTemplate')->name('storeskillassessmentexamtemplate');
        Route::GET('/skill-assessment/exam-templates/delete/{id}', 'DeleteExamTemplate')->name('deleteskillassessmentexamtemplate');
        Route::POST('/skill-assessment/exam-templates/change-status', 'ChangeStatus')->name('changeskillassessmentexamtemplatestatus');
    });

    // Skill Assessment - Sections
    Route::controller(\App\Http\Controllers\Admin\SkillAssessmentSectionController::class)->group(function () {
        Route::GET('/skill-assessment/sections/index', 'ManageSkillAssessmentSections')->name('manageskillassessmentsections');
        Route::GET('/skill-assessment/sections/create', 'CreateSkillAssessmentSection')->name('createskillassessmentsection');
        Route::GET('/skill-assessment/sections/update/{id}', 'UpdateSkillAssessmentSection')->name('updateskillassessmentsection');
        Route::POST('/skill-assessment/sections/store', 'StoreSkillAssessmentSection')->name('storeskillassessmentsection');
        Route::GET('/skill-assessment/sections/delete/{id}', 'DeleteSkillAssessmentSection')->name('deleteskillassessmentsection');
        Route::POST('/skill-assessment/sections/change-status', 'ChangeStatus')->name('changeskillassessmentsectionstatus');
        Route::POST('/skill-assessment/sections/update-order', 'UpdateOrder')->name('updateskillassessmentsectionorder');
    });

    // Skill Assessment - Questions
    Route::controller(\App\Http\Controllers\Admin\SkillAssessmentQuestionController::class)->group(function () {
        Route::GET('/skill-assessment/questions/index', 'ManageSkillAssessmentQuestions')->name('manageskillassessmentquestions');
        Route::GET('/skill-assessment/questions/create', 'CreateSkillAssessmentQuestion')->name('createskillassessmentquestion');
        Route::GET('/skill-assessment/questions/update/{id}', 'UpdateSkillAssessmentQuestion')->name('updateskillassessmentquestion');
        Route::POST('/skill-assessment/questions/store', 'StoreSkillAssessmentQuestion')->name('storeskillassessmentquestion');
        Route::GET('/skill-assessment/questions/delete/{id}', 'DeleteSkillAssessmentQuestion')->name('deleteskillassessmentquestion');
        Route::POST('/skill-assessment/questions/change-status', 'ChangeStatus')->name('changeskillassessmentquestionstatus');
        Route::GET('/skill-assessment/questions/export/{section_id}', 'ExportQuestions')->name('exportskillassessmentquestions');
        Route::POST('/skill-assessment/questions/import', 'ImportQuestions')->name('importskillassessmentquestions');
        Route::GET('/skill-assessment/questions/download-example', 'DownloadExample')->name('downloadskillassessmentquestionsexample');
        Route::GET('/skill-assessment/questions/delete-all/{section_id}', 'DeleteAllQuestions')->name('deleteallskillassessmentquestions');
    });

    // Skill Assessment - Exam Results (Admin View)
    Route::controller(\App\Http\Controllers\Admin\SkillAssessmentExamController::class)->group(function () {
        Route::GET('/skill-assessment/exam-results/index', 'ManageExams')->name('manageskillassessmentexams');
        Route::GET('/skill-assessment/exam-results/view/{id}', 'ViewExam')->name('viewskillassessmentexam');
        Route::POST('/skill-assessment/exam-results/score-answer', 'ScoreAnswer')->name('scoreskillassessmentanswer');
    });

    // Contact Us Management
    Route::controller(\App\Http\Controllers\Admin\ContactUsController::class)->group(function () {
        Route::GET('/contacts/index', 'ManageContacts')->name('managecontacts');
        Route::GET('/contacts/view/{id}', 'ViewContact')->name('viewcontact');
        Route::POST('/contacts/reply', 'ReplyContact')->name('replycontact');
        Route::GET('/contacts/delete/{id}', 'DeleteContact')->name('deletecontact');
    });

    // PDF Management
    Route::controller(PdfController::class)->group(function () {
        Route::GET('/pdf/manage', 'index')->name('admin.pdf.manage');
        Route::POST('/pdf/upload', 'upload')->name('admin.pdf.upload');
    });
    // Case Study Questions
    Route::controller(\App\Http\Controllers\Admin\CaseStudyQuestionController::class)->group(function () {
        Route::get('/case-study-questions', 'index')->name('admin.case_study_questions.index');
        Route::post('/case-study-questions/policy-sections', 'updatePolicySections')->name('admin.case_study_questions.policy_sections.update');
        Route::get('/case-study-questions/create', 'create')->name('admin.case_study_questions.create');
        Route::post('/case-study-questions', 'store')->name('admin.case_study_questions.store');
        Route::post('/case-study-questions/import', 'import')->name('admin.case_study_questions.import');
        Route::get('/case-study-questions/{question}/edit', 'edit')->name('admin.case_study_questions.edit');
        Route::post('/case-study-questions/{question}', 'update')->name('admin.case_study_questions.update');
        Route::get('/case-study-questions/{question}/delete', 'destroy')->name('admin.case_study_questions.destroy');
        // Admin Activity Logs
    Route::controller(\App\Http\Controllers\Admin\AdminActivityLogController::class)->group(function () {
        Route::GET('/activity-logs', 'index')->name('admin.activity_logs.index');
    });
});

    // Coaching & Webinars Scheduling
    Route::prefix('coaching')->name('admin.coaching.')->group(function () {
        Route::controller(\App\Http\Controllers\Admin\CoachingAvailabilityController::class)->group(function () {
            Route::GET('/availability', 'index')->name('availability');
            Route::POST('/availability/toggle-day', 'toggleDay')->name('availability.toggle');
            Route::GET('/availability/day-details', 'getDayDetails')->name('availability.day_details');
            Route::POST('/availability/day-settings', 'updateDaySettings')->name('availability.day_settings');
            Route::POST('/availability/toggle-slot', 'toggleSlot')->name('availability.toggle_slot');
            Route::POST('/availability/config', 'updateScheduleConfig')->name('availability.config');
            Route::POST('/availability/leave', 'storeLeave')->name('availability.leave.store');
            Route::DELETE('/availability/leave/{id}', 'deleteLeave')->name('availability.leave.delete');
            Route::POST('/availability/holiday', 'storeHoliday')->name('availability.holiday.store');
        });

        Route::controller(\App\Http\Controllers\Admin\CoachingSessionController::class)->group(function () {
            Route::GET('/sessions', 'index')->name('sessions.index');
            Route::GET('/sessions/create', 'create')->name('sessions.create');
            Route::POST('/sessions', 'store')->name('sessions.store');
            Route::GET('/sessions/{id}/edit', 'edit')->name('sessions.edit');
            Route::POST('/sessions/{id}', 'update')->name('sessions.update');
            Route::POST('/sessions/toggle-visibility', 'toggleVisibility')->name('sessions.toggle_visibility');
            Route::GET('/sessions/{id}/delete', 'destroy')->name('sessions.destroy');
        });

        Route::controller(\App\Http\Controllers\Admin\CoachingRequestController::class)->group(function () {
            Route::GET('/requests', 'index')->name('requests.index');
            Route::POST('/requests/{id}/propose', 'proposeSlot')->name('requests.propose');
            Route::POST('/requests/{id}/decline', 'decline')->name('requests.decline');
        });

        Route::controller(\App\Http\Controllers\Admin\CoachingAttendeeController::class)->group(function () {
            Route::GET('/attendees', 'index')->name('attendees.index');
            Route::GET('/attendees/export-csv', 'exportCsv')->name('attendees.export_csv');
        });
    });

});
