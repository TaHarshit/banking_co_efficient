<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ClientCaseController;
use App\Models\Book;
use App\Models\Business;
use App\Models\CaseStudyQuestion;
use App\Models\CaseStudyQuestionOption;
use App\Models\Plans;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamTemplate;
use App\Models\SkillAssessmentQuestion;
use App\Models\SkillAssessmentQuestionOption;
use App\Models\SkillAssessmentSection;
use App\Models\User;
use App\Models\UserSubscriptions;
use App\Repositories\Admin\UserRepository as AdminUserRepository;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use ReflectionMethod;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('enum.general.Apikey', 'TEST-API-KEY');
        Config::set('enum.general.Platform', 'IOS,WEB,ANDROID');
    }

    protected function apiHeaders(?string $bearer = null): array
    {
        $headers = [
            'api-key' => 'TEST-API-KEY',
            'platform' => 'IOS',
            'Accept' => 'application/json',
        ];

        if ($bearer !== null) {
            $headers['Authorization'] = 'Bearer '.$bearer;
        }

        return $headers;
    }

    protected function issueToken(User $user): string
    {
        $plain = \Illuminate\Support\Str::random(64);
        $user->forceFill(['api_token' => hash('sha256', $plain)])->save();

        return $plain;
    }

    protected function createUser(array $overrides = []): User
    {
        $suffix = uniqid();

        return User::create(array_merge([
            'user_type' => '2',
            'name' => 'Alice',
            'surname' => 'Trader',
            'username' => 'alice_'.$suffix,
            'email' => "alice_{$suffix}@example.com",
            'password' => Hash::make('StrongPass#123'),
            'status' => 'active',
        ], $overrides));
    }

    public function test_signup_rejects_weak_password_and_pending_user_receives_no_token(): void
    {
        Business::create([
            'name' => 'Quota Bank',
            'email' => 'quotabank@example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'QUOTA1',
            'status' => 1,
            'user_quota' => 5,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addMonth(),
        ]);

        // Weak password should fail validation
        $weakResp = $this->withHeaders($this->apiHeaders())->postJson('/api/user/signup', [
            'name' => 'Bob',
            'username' => 'bob_weak',
            'email' => 'bob.weak@example.com',
            'password' => '123456',
            'device_token' => 'dev-1',
            'platform' => 'IOS',
        ]);
        $this->assertNotEquals(200, $weakResp->status());

        // Pending signup (email not pre-added in employees table) must not receive API token
        $pendingResp = $this->withHeaders($this->apiHeaders())->postJson('/api/user/signup', [
            'name' => 'Pending User',
            'username' => 'pending_user_1',
            'email' => 'pending1@example.com',
            'password' => 'StrongPass#123',
            'device_token' => 'dev-2',
            'platform' => 'IOS',
            'business_code' => 'QUOTA1',
        ]);

        $pendingResp->assertStatus(200);
        $this->assertSame('pending', $pendingResp->json('data.status'));
        $this->assertNull($pendingResp->json('data.api_token'));

        $pendingUser = User::where('email', 'pending1@example.com')->firstOrFail();
        $this->assertNull($pendingUser->api_token);
        $this->assertSame(0, $pendingUser->tokens()->count());
    }

    public function test_get_profile_enforces_owner_only_and_logout_revokes_tokens(): void
    {
        $userA = $this->createUser(['email' => 'usera@example.com']);
        $userB = $this->createUser(['email' => 'userb@example.com']);

        $token = $this->issueToken($userA);

        // IDOR check: supplying another user's id returns only authenticated user A
        $profileResp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/get_profile', [
            'user_id' => $userB->id,
        ]);

        $profileResp->assertStatus(200);
        $this->assertSame($userA->id, $profileResp->json('data.id'));
        $this->assertSame('usera@example.com', $profileResp->json('data.email'));
        $this->assertArrayNotHasKey('api_token', $userA->fresh()->toArray());
        $this->assertArrayNotHasKey('device_token', $userA->fresh()->toArray());

        // Logout clears token and Sanctum personal_access_tokens
        $logoutResp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/logout');
        $logoutResp->assertStatus(200);

        $this->assertNull($userA->fresh()->api_token);
        $this->assertSame(0, $userA->fresh()->tokens()->count());
    }

    public function test_deactivated_user_api_token_is_immediately_rejected(): void
    {
        $user = $this->createUser();
        $token = $this->issueToken($user);

        $before = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/get_profile');
        $before->assertStatus(200);

        app(AdminUserRepository::class)->ChangeStatus($user->id, 'rejected');

        $resp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/get_profile');
        $this->assertContains($resp->status(), [401, 403]);
    }

    public function test_change_password_requires_correct_old_password_and_complexity(): void
    {
        $user = $this->createUser(['password' => Hash::make('OldPass#123')]);
        $token = $this->issueToken($user);

        $wrongOld = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/change_password', [
            'old_password' => 'WrongPass#123',
            'password' => 'NewStrong#123',
            'password_confirmation' => 'NewStrong#123',
        ]);
        $this->assertNotEquals(200, $wrongOld->status());

        $weakNew = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/change_password', [
            'old_password' => 'OldPass#123',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ]);
        $this->assertNotEquals(200, $weakNew->status());

        $good = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/change_password', [
            'old_password' => 'OldPass#123',
            'new_password' => 'NewStrong#123',
        ]);
        $good->assertStatus(200);
        $this->assertTrue(Hash::check('NewStrong#123', $user->fresh()->password));
    }

    public function test_forgot_password_does_not_enumerate_emails(): void
    {
        $existing = $this->createUser(['email' => 'known@example.com']);

        $knownResp = $this->withHeaders($this->apiHeaders())->postJson('/api/user/forgot_password', [
            'email' => $existing->email,
        ]);
        $unknownResp = $this->withHeaders($this->apiHeaders())->postJson('/api/user/forgot_password', [
            'email' => 'doesnotexist@example.com',
        ]);

        $this->assertSame($knownResp->status(), $unknownResp->status());
        $this->assertSame($knownResp->json('message'), $unknownResp->json('message'));
    }

    public function test_book_secure_access_allows_launch_phase_and_gates_post_launch_subscribers(): void
    {
        $book = Book::create([
            'title' => 'NegoMaster Book',
            'document_id' => 'book-doc-1',
            'file_path' => 'books/test.pdf',
            'is_active' => true,
        ]);

        $freeUser = $this->createUser();
        $token = $this->issueToken($freeUser);

        // 1. Launch phase: open to any authenticated user
        Config::set('pricing.phase', 'launch');
        $launchResp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/book/secure-access', [
            'document_id' => $book->document_id,
            'platform' => 'IOS',
        ]);
        $launchResp->assertStatus(200);

        // 2. Paid phase: free user without subscription is locked out (403 FEATURE_LOCKED)
        Config::set('pricing.phase', 'paid');
        $lockedResp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/book/secure-access', [
            'document_id' => $book->document_id,
            'platform' => 'IOS',
        ]);
        $lockedResp->assertStatus(403);
        $this->assertSame('FEATURE_LOCKED', $lockedResp->json('error_code'));

        // 3. Paid phase: active subscriber is allowed
        $plan = Plans::create([
            'name' => 'Pro Plan',
            'price' => 29.00,
            'validity' => 1,
            'validity_type' => 'month',
            'type' => 'monthly',
            'status' => 1,
        ]);
        UserSubscriptions::create([
            'user_id' => $freeUser->id,
            'plan_id' => $plan->id,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addMonth(),
            'payment_status' => 'paid',
            'status' => 1,
        ]);

        $paidResp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/book/secure-access', [
            'document_id' => $book->document_id,
            'platform' => 'IOS',
        ]);
        $paidResp->assertStatus(200);
    }

    public function test_skill_assessment_options_hide_answers_and_submit_exam_blocks_cheating(): void
    {
        $templateA = SkillAssessmentExamTemplate::create([
            'title' => 'Template A',
            'is_active' => true,
        ]);
        $templateB = SkillAssessmentExamTemplate::create([
            'title' => 'Template B',
            'is_active' => true,
        ]);

        $sectionA = SkillAssessmentSection::create([
            'skill_assessment_exam_template_id' => $templateA->id,
            'title' => 'Section A',
            'order' => 1,
            'is_active' => true,
        ]);
        $sectionB = SkillAssessmentSection::create([
            'skill_assessment_exam_template_id' => $templateB->id,
            'title' => 'Section B',
            'order' => 1,
            'is_active' => true,
        ]);

        $qA = SkillAssessmentQuestion::create([
            'skill_assessment_section_id' => $sectionA->id,
            'question_type' => 'radio',
            'question_text' => 'Q A',
            'order' => 1,
            'is_active' => true,
        ]);
        $optA1 = SkillAssessmentQuestionOption::create([
            'skill_assessment_question_id' => $qA->id,
            'option_text' => 'Opt A1',
            'is_correct' => true,
            'weightage' => 10,
            'order' => 1,
        ]);
        $optA2 = SkillAssessmentQuestionOption::create([
            'skill_assessment_question_id' => $qA->id,
            'option_text' => 'Opt A2',
            'is_correct' => false,
            'weightage' => 0,
            'order' => 2,
        ]);

        $qB = SkillAssessmentQuestion::create([
            'skill_assessment_section_id' => $sectionB->id,
            'question_type' => 'radio',
            'question_text' => 'Q B',
            'order' => 1,
            'is_active' => true,
        ]);
        $optB = SkillAssessmentQuestionOption::create([
            'skill_assessment_question_id' => $qB->id,
            'option_text' => 'Opt B',
            'is_correct' => true,
            'weightage' => 10,
            'order' => 1,
        ]);

        // Answer key fields must never be serialized
        $serialized = $optA1->toArray();
        $this->assertArrayNotHasKey('is_correct', $serialized);
        $this->assertArrayNotHasKey('weightage', $serialized);

        $user = $this->createUser();
        $token = $this->issueToken($user);

        $exam = SkillAssessmentExam::create([
            'user_id' => $user->id,
            'skill_assessment_exam_template_id' => $templateA->id,
            'status' => 'in_progress',
            'started_at' => now(),
        ]);

        // Cross-template question injection must fail 422
        $crossResp = $this->withHeaders($this->apiHeaders($token))->postJson("/api/skill-assessment/submit/{$exam->id}", [
            'answers' => [
                ['question_id' => $qB->id, 'selected_option_ids' => [$optB->id]],
            ],
        ]);
        $crossResp->assertStatus(422);

        // Selecting multiple options on a radio question must fail 422
        $multiRadioResp = $this->withHeaders($this->apiHeaders($token))->postJson("/api/skill-assessment/submit/{$exam->id}", [
            'answers' => [
                ['question_id' => $qA->id, 'selected_option_ids' => [$optA1->id, $optA2->id]],
            ],
        ]);
        $multiRadioResp->assertStatus(422);
    }

    public function test_business_tenant_isolation_blocks_cross_bank_assessment_and_case_study_enumeration(): void
    {
        $bankA = Business::create([
            'name' => 'Bank A',
            'email' => 'banka@example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'BANKA1',
            'status' => 1,
        ]);
        $bankB = Business::create([
            'name' => 'Bank B',
            'email' => 'bankb@example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'BANKB1',
            'status' => 1,
        ]);

        $templateA = SkillAssessmentExamTemplate::create([
            'business_id' => $bankA->id,
            'title' => 'Bank A Exam',
            'is_active' => true,
        ]);
        $sectionA = SkillAssessmentSection::create([
            'skill_assessment_exam_template_id' => $templateA->id,
            'business_id' => $bankA->id,
            'title' => 'Bank A Section',
            'order' => 1,
            'is_active' => true,
        ]);

        $bankASecretCaseQuestion = CaseStudyQuestion::create([
            'business_id' => $bankA->id,
            'section_name' => 'Secret Bank A Section',
            'section_name_en' => 'Secret Bank A Section',
            'section_name_fr' => 'Section Secrète',
            'question_en' => 'Bank A confidential question?',
            'question_fr' => 'Question confidentielle ?',
        ]);
        CaseStudyQuestionOption::create([
            'case_study_question_id' => $bankASecretCaseQuestion->id,
            'option_en' => 'Yes',
            'option_fr' => 'Oui',
        ]);

        // Unauthenticated numeric business_id header enumeration must not leak Bank A's case study section
        $user = $this->createUser(['business_id' => null]);
        $token = $this->issueToken($user);
        $caseStudyResp = $this->withHeaders(array_merge($this->apiHeaders($token), ['business-id' => (string) $bankA->id]))
            ->getJson('/api/case-study-sections?business_id='.$bankA->id);
        $caseStudyResp->assertStatus(200);
        $this->assertStringNotContainsString('Secret Bank A Section', $caseStudyResp->getContent());

        // Bank B session attempting to create a section under Bank A template or question under Bank A section is denied
        $mfaSecret = app(TotpService::class)->generateSecret();
        $bankB->update(['mfa_secret' => $mfaSecret, 'mfa_enabled_at' => now()]);

        $secResp = $this->actingAs($bankB, 'business')
            ->withSession(['mfa_verified_business' => $bankB->id, 'business_role' => 'admin'])
            ->post('/business/skill-assessment/sections/store', [
                'skill_assessment_exam_template_id' => $templateA->id,
                'title' => 'Injected Section',
                'order' => 1,
            ]);
        $this->assertNotEquals(0, count($secResp->headers->all()));
        $this->assertDatabaseMissing('skill_assessment_sections', ['title' => 'Injected Section']);

        $qResp = $this->actingAs($bankB, 'business')
            ->withSession(['mfa_verified_business' => $bankB->id, 'business_role' => 'admin'])
            ->post(route('business.skill-assessment.questions.store', $sectionA->id), [
                'question_type' => 'open_text',
                'question_text' => 'Cross-tenant injected question',
            ]);
        $qResp->assertRedirect(route('business.skill-assessment.sections'));
        $this->assertDatabaseMissing('skill_assessment_questions', ['question_text' => 'Cross-tenant injected question']);
    }

    public function test_coaching_webhook_fails_closed_when_secret_missing_and_cancel_requires_signature(): void
    {
        Config::set('services.stripe.webhook_secret', '');

        $webhookResp = $this->postJson('/api/webhooks/stripe-coaching', ['id' => 'evt_test']);
        $this->assertSame(500, $webhookResp->status());

        $unsignedCancel = $this->get('/coaching/payment/cancel?booking_id=1');
        $unsignedCancel->assertStatus(403);

        $signedUrl = URL::signedRoute('coaching.payment.cancel', ['booking_id' => 99999]);
        $signedCancel = $this->get($signedUrl);
        $signedCancel->assertStatus(200);
    }

    public function test_ssrf_and_traversal_blocked_in_normalize_image_source_and_csv_sanitized(): void
    {
        $controller = app(ClientCaseController::class);
        $method = new ReflectionMethod(ClientCaseController::class, 'normalizeImageSource');
        $method->setAccessible(true);

        $this->assertSame('', $method->invoke($controller, 'http://127.0.0.1/secret.png'));
        $this->assertSame('', $method->invoke($controller, 'http://169.254.169.254/latest/meta-data/'));
        $this->assertSame('', $method->invoke($controller, 'storage/../../.env'));
        $this->assertSame('', $method->invoke($controller, 'data:text/html;base64,PHNjcmlwdD4='));

        $this->assertSame("'=CMD(\"calc\")", sanitizeSpreadsheetCell('=CMD("calc")'));
        $this->assertSame("'+1+1", sanitizeSpreadsheetCell('+1+1'));
        $this->assertSame("'@SUM(A1)", sanitizeSpreadsheetCell('@SUM(A1)'));
        $this->assertSame('Safe Text', sanitizeSpreadsheetCell('Safe Text'));
    }

    public function test_state_changing_get_routes_and_debug_routes_are_blocked(): void
    {
        $admin = $this->createUser(['user_type' => '1', 'status' => 'active']);
        $business = Business::create([
            'name' => 'Method Bank',
            'email' => 'methodbank@example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'METH01',
            'status' => 1,
        ]);

        // Debug routes removed
        $this->get('/test-mail')->assertStatus(404);
        $this->get('/api/test-fcm-notification')->assertStatus(404);

        // State-changing Admin & Business GET routes must reject GET (405 Method Not Allowed)
        $this->actingAs($admin, 'web')
            ->withSession(['mfa_verified_admin' => $admin->id])
            ->get('/admin/user/delete/1')
            ->assertStatus(405);

        $this->actingAs($admin, 'web')
            ->withSession(['mfa_verified_admin' => $admin->id])
            ->get('/admin/business/login-as/'.$business->id)
            ->assertStatus(405);

        $this->actingAs($business, 'business')
            ->withSession(['mfa_verified_business' => $business->id, 'business_role' => 'admin'])
            ->get('/business/sections/delete/1')
            ->assertStatus(405);
    }

    public function test_email_otp_locks_after_five_failed_attempts_and_sensitive_files_absent(): void
    {
        $mfaSecret = app(TotpService::class)->generateSecret();
        $admin = $this->createUser([
            'user_type' => '1',
            'status' => 'active',
        ]);
        $admin->forceFill([
            'mfa_secret' => $mfaSecret,
            'mfa_enabled_at' => now(),
        ])->save();
        $realOtp = '654321';

        $this->actingAs($admin, 'web');

        for ($i = 0; $i < 5; $i++) {
            $req = $i === 0
                ? $this->withSession([
                    'mfa_email_otp_admin' => [
                        'hash' => Hash::make($realOtp),
                        'expires_at' => now()->addMinutes(10)->timestamp,
                        'sent_at' => time(),
                        'attempts' => 0,
                    ],
                ])
                : $this;

            $req->post('/admin/mfa/verify', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        // After 5 failures, the OTP must have been invalidated even if the real code is supplied
        $this->assertFalse(session()->has('mfa_email_otp_admin'));
        $this->post('/admin/mfa/verify', ['code' => $realOtp])
            ->assertSessionHasErrors('code');

        $this->assertFileDoesNotExist(public_path('check-queue.php'));
        $this->assertDirectoryDoesNotExist(base_path('api-log'));
        $this->assertDirectoryDoesNotExist(public_path('api-log'));
        $this->assertDirectoryDoesNotExist(public_path('public/api-log'));
        $this->assertFileDoesNotExist(base_path('pdf_service/.env'));
        $this->assertFileDoesNotExist(storage_path('certs/apple/SubscriptionKey_FJ64M36X23.p8'));

        // API logging must be completely disabled (no api-log folders or HTML logs created)
        \Illuminate\Support\Facades\Log::shouldReceive('channel')->never();
        addLog(request(), ['code' => 200, 'message' => 'ok']);
        get_response(request(), ['code' => 200, 'message' => 'ok']);
        $this->assertDirectoryDoesNotExist(base_path('api-log'));
        $this->assertDirectoryDoesNotExist(public_path('api-log'));

        $nginxConf = file_get_contents(base_path('docker-compose/nginx/laravel.conf'));
        $this->assertIsString($nginxConf);
        $this->assertStringContainsString('location ~* ^/(?:api-log|public/api-log)(?:/|$)', $nginxConf);

        $htaccess = file_get_contents(public_path('.htaccess'));
        $this->assertIsString($htaccess);
        $this->assertStringContainsString('RewriteRule ^(?:public/)?api-log(?:/|$) - [F,L,NC]', $htaccess);

        $serverPy = file_get_contents(base_path('pdf_service/api/server.py'));
        $this->assertIsString($serverPy);
        $this->assertStringContainsString('enforce_service_token', $serverPy);
        $this->assertStringContainsString('sanitize_chat_history', $serverPy);
        $this->assertStringContainsString('docs_url=None if APP_ENV == "production" else "/docs"', $serverPy);
    }
}
