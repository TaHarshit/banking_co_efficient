<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\AiJob;
use App\Models\Business;
use App\Models\ChatHistory;
use App\Models\ChatSession;
use App\Models\Client;
use App\Models\ClientCase;
use App\Models\Coach;
use App\Models\CoachingBooking;
use App\Models\CoachingPayment;
use App\Models\CoachingRequest;
use App\Models\ContactUs;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\Plans;
use App\Models\Question;
use App\Models\Section;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamAnswer;
use App\Models\SkillAssessmentExamTemplate;
use App\Models\SkillAssessmentQuestion;
use App\Models\SkillAssessmentSection;
use App\Models\User;
use App\Models\UserResponse;
use App\Models\UserSubscriptions;
use App\Repositories\Admin\BusinessRepository;
use App\Repositories\Admin\UserRepository as AdminUserRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GdprComplianceTest extends TestCase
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

    public function test_signup_records_privacy_policy_consent_and_blocks_rejection(): void
    {
        $rejected = $this->withHeaders($this->apiHeaders())->postJson('/api/user/signup', [
            'name' => 'NoConsent',
            'username' => 'noconsent_1',
            'email' => 'noconsent@example.com',
            'password' => 'StrongPass#123',
            'device_token' => 'dev-1',
            'platform' => 'IOS',
            'privacy_policy_accepted' => false,
        ]);
        $this->assertNotEquals(200, $rejected->status());
        $this->assertDatabaseMissing('users', ['email' => 'noconsent@example.com']);

        $accepted = $this->withHeaders($this->apiHeaders())->postJson('/api/user/signup', [
            'name' => 'Consent User',
            'username' => 'consent_user_1',
            'email' => 'consent@example.com',
            'password' => 'StrongPass#123',
            'device_token' => 'dev-2',
            'platform' => 'IOS',
            'privacy_policy_accepted' => true,
            'privacy_policy_version' => 'v2',
        ]);
        $accepted->assertStatus(200);

        $user = User::where('email', 'consent@example.com')->firstOrFail();
        $this->assertNotNull($user->privacy_policy_accepted_at);
        $this->assertSame('v2', $user->privacy_policy_version);
    }

    protected function seedFullUserFootprint(Business $business, User $user): array
    {
        Employee::create([
            'business_id' => $business->id,
            'name' => $user->name,
            'email' => $user->email,
        ]);

        $client = Client::create([
            'user_id' => $user->id,
            'client_id' => 'CLI-GDPR-1',
            'client_alias' => 'Acme Alias',
            'notes' => 'Confidential client note',
        ]);

        $case = ClientCase::create([
            'user_id' => $user->id,
            'client_id' => 'CLI-GDPR-1',
            'case_reference' => 'CASE-GDPR-1',
            'client_alias' => 'Acme Alias',
            'context_overview' => 'Negotiation overview',
            'case_details' => 'Detailed case facts',
        ]);

        AiJob::create([
            'user_id' => $user->id,
            'case_id' => $case->id,
            'job_type' => 'analyze_case',
            'status' => 'completed',
            'result' => ['summary' => 'Secret AI analysis'],
        ]);

        $chatSession = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'My Private Strategy Chat',
        ]);

        ChatHistory::create([
            'user_id' => $user->id,
            'chat_session_id' => $chatSession->id,
            'question' => 'What BATNA should I use?',
            'answer' => 'Anchor high.',
        ]);

        $section = Section::create([
            'title_en' => 'Profile',
            'title_fr' => 'Profil',
            'order' => 1,
            'is_active' => true,
        ]);
        $question = Question::create([
            'section_id' => $section->id,
            'question_type' => Question::TYPE_TEXT_INPUT,
            'question_text_en' => 'Experience?',
            'question_text_fr' => 'Expérience ?',
            'order' => 1,
            'is_active' => true,
        ]);
        UserResponse::create([
            'user_id' => $user->id,
            'question_id' => $question->id,
            'response_type' => 'text',
            'response_value' => '10 years',
        ]);

        $template = SkillAssessmentExamTemplate::create(['title' => 'GDPR Exam', 'is_active' => true]);
        $saSection = SkillAssessmentSection::create([
            'skill_assessment_exam_template_id' => $template->id,
            'title' => 'S1',
            'order' => 1,
            'is_active' => true,
        ]);
        $saQuestion = SkillAssessmentQuestion::create([
            'skill_assessment_section_id' => $saSection->id,
            'question_type' => 'open_text',
            'question_text' => 'Explain your pitch',
            'order' => 1,
            'is_active' => true,
        ]);
        $exam = SkillAssessmentExam::create([
            'user_id' => $user->id,
            'skill_assessment_exam_template_id' => $template->id,
            'status' => 'completed',
        ]);
        SkillAssessmentExamAnswer::create([
            'skill_assessment_exam_id' => $exam->id,
            'skill_assessment_question_id' => $saQuestion->id,
            'text_answer' => 'Collaborative value creation',
            'score' => 8,
        ]);

        Notification::create([
            'user_id' => $user->id,
            'title' => 'Alert',
            'message' => 'Personal alert',
        ]);

        DB::table('book_access_logs')->insert([
            'user_id' => $user->id,
            'book_id' => 1,
            'document_id' => 'doc-1',
            'access_token' => 'secret-book-token-'.uniqid(),
            'platform' => 'IOS',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('launch_usage_counters')->insert([
            'user_id' => $user->id,
            'usage_date' => now()->toDateString(),
            'analyses_used' => 2,
            'questions_used' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ContactUs::create([
            'name' => $user->name,
            'email' => $user->email,
            'subject' => 'Help Request',
            'message' => 'Support message body',
            'status' => 'pending',
        ]);

        $plan = Plans::create([
            'name' => 'Enterprise Individual',
            'price' => 49.00,
            'validity' => 1,
            'validity_type' => 'month',
            'type' => 'monthly',
            'status' => 1,
        ]);
        $subscription = UserSubscriptions::create([
            'user_id' => $user->id,
            'business_id' => $business->id,
            'user_name' => 'Marie Curie',
            'user_email' => $user->email,
            'plan_id' => $plan->id,
            'receipt_id' => 'apple-receipt-secret',
            'purchase_token' => 'apple-purchase-token-secret',
            'transaction_id' => 'tx_unique_'.uniqid(),
            'original_transaction_id' => 'orig_tx_1',
            'amount' => 49.00,
            'payment_status' => 'paid',
            'status' => 1,
            'raw_response' => '{"signedPayload":"secret-jws"}',
        ]);

        $coach = Coach::create([
            'name' => 'Coach One',
            'email' => 'coach@example.com',
            'is_active' => true,
        ]);

        $request = CoachingRequest::create([
            'user_id' => $user->id,
            'topic_title' => 'Salary Negotiation',
            'format' => 'one_to_one',
            'notes' => 'Private coaching request notes',
            'coach_id' => $coach->id,
            'is_paid' => true,
            'price_chf' => 150.00,
            'status' => 'confirmed',
        ]);

        $paidBooking = CoachingBooking::create([
            'user_id' => $user->id,
            'coaching_request_id' => $request->id,
            'coach_id' => $coach->id,
            'starts_at' => now()->addDays(2),
            'ends_at' => now()->addDays(2)->addMinutes(45),
            'amount_chf' => 150.00,
            'payment_status' => 'paid',
            'booking_status' => 'confirmed',
        ]);

        $paidPayment = CoachingPayment::create([
            'coaching_booking_id' => $paidBooking->id,
            'user_id' => $user->id,
            'stripe_checkout_session_id' => 'cs_paid_'.uniqid(),
            'stripe_payment_intent_id' => 'pi_paid_1',
            'amount_chf' => 150.00,
            'currency' => 'CHF',
            'status' => 'paid',
            'checkout_url' => 'https://checkout.stripe.com/secret-session',
            'paid_at' => now(),
            'raw_payload' => ['customer_email' => $user->email],
        ]);

        $unpaidBooking = CoachingBooking::create([
            'user_id' => $user->id,
            'coaching_request_id' => $request->id,
            'coach_id' => $coach->id,
            'starts_at' => now()->addDays(3),
            'ends_at' => now()->addDays(3)->addMinutes(45),
            'amount_chf' => 150.00,
            'payment_status' => 'pending',
            'booking_status' => 'held',
        ]);

        $unpaidPayment = CoachingPayment::create([
            'coaching_booking_id' => $unpaidBooking->id,
            'user_id' => $user->id,
            'stripe_checkout_session_id' => 'cs_unpaid_'.uniqid(),
            'amount_chf' => 150.00,
            'currency' => 'CHF',
            'status' => 'pending',
            'checkout_url' => 'https://checkout.stripe.com/pending',
        ]);

        return compact('subscription', 'paidBooking', 'paidPayment', 'unpaidBooking', 'unpaidPayment', 'case', 'exam');
    }

    public function test_gdpr_export_data_returns_complete_portability_bundle_without_secrets(): void
    {
        $business = Business::create([
            'name' => 'Swiss Bank',
            'email' => 'swiss@example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'SWISS1',
            'status' => 1,
        ]);
        $user = User::create([
            'user_type' => '2',
            'name' => 'Marie',
            'surname' => 'Curie',
            'username' => 'marie_curie',
            'email' => 'marie@example.com',
            'password' => Hash::make('StrongPass#123'),
            'business_id' => $business->id,
            'status' => 'active',
        ]);
        $user->forceFill([
            'mfa_secret' => 'SECRET_TOTP_SEED',
            'privacy_policy_accepted_at' => now(),
            'privacy_policy_version' => 'v1',
        ])->save();
        $this->seedFullUserFootprint($business, $user);

        $token = $this->issueToken($user);
        $resp = $this->withHeaders($this->apiHeaders($token))->getJson('/api/user/export-data');

        $resp->assertStatus(200);
        $data = $resp->json('data');

        $this->assertSame('marie@example.com', $data['profile']['email']);
        $this->assertSame('v1', $data['consents']['privacy_policy_version']);
        $this->assertCount(1, $data['clients']);
        $this->assertCount(1, $data['client_cases']);
        $this->assertCount(1, $data['chat_sessions']);
        $this->assertCount(1, $data['chat_sessions'][0]['messages']);
        $this->assertCount(1, $data['questionnaire_responses']);
        $this->assertCount(1, $data['skill_assessment_exams']);
        $this->assertCount(1, $data['skill_assessment_exams'][0]['answers']);
        $this->assertCount(1, $data['coaching_requests']);
        $this->assertCount(2, $data['coaching_bookings']);
        $this->assertCount(1, $data['subscriptions']);
        $this->assertCount(1, $data['book_access_logs']);

        // Secrets & raw gateway tokens must NOT be leaked in export payload
        $json = $resp->getContent();
        $this->assertStringNotContainsString('SECRET_TOTP_SEED', $json);
        $this->assertStringNotContainsString('apple-receipt-secret', $json);
        $this->assertStringNotContainsString('apple-purchase-token-secret', $json);
        $this->assertStringNotContainsString('secret-jws', $json);
        $this->assertStringNotContainsString('secret-book-token', $json);
    }

    public function test_gdpr_self_delete_account_purges_pii_and_retains_anonymized_financial_records(): void
    {
        Storage::fake('local');
        Storage::put('public/profile_image/marie.jpg', 'img-bytes');

        $business = Business::create([
            'name' => 'Swiss Bank',
            'email' => 'swiss2@example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'SWISS2',
            'status' => 1,
        ]);
        $user = User::create([
            'user_type' => '2',
            'name' => 'Marie',
            'surname' => 'Curie',
            'username' => 'marie_curie_2',
            'email' => 'marie.curie@example.com',
            'phone_no' => '+41791234567',
            'profile_image' => 'marie.jpg',
            'password' => Hash::make('StrongPass#123'),
            'business_id' => $business->id,
            'status' => 'active',
        ]);
        $user->forceFill([
            'mfa_secret' => 'SECRET_TOTP',
            'privacy_policy_accepted_at' => now(),
            'privacy_policy_version' => 'v1',
        ])->save();

        AdminActivityLog::create([
            'module' => 'User',
            'action' => 'Update',
            'module_id' => $user->id,
            'description' => 'Updated Marie Curie (marie.curie@example.com, +41791234567)',
            'data' => ['email' => 'marie.curie@example.com', 'phone' => '+41791234567'],
        ]);

        $seeded = $this->seedFullUserFootprint($business, $user);

        $token = $this->issueToken($user);
        $resp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/delete_account');
        $resp->assertStatus(200);

        // Operational tables & PII purged
        $this->assertFalse(Storage::exists('public/profile_image/marie.jpg'));
        $this->assertDatabaseMissing('employees', ['email' => 'marie.curie@example.com']);
        $this->assertDatabaseMissing('clients', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('client_cases', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('ai_jobs', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('chat_sessions', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('chat_histories', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('user_responses', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('skill_assessment_exams', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('skill_assessment_exam_answers', ['skill_assessment_exam_id' => $seeded['exam']->id]);
        $this->assertDatabaseMissing('notifications', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('book_access_logs', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('launch_usage_counters', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('contact_us', ['email' => 'marie.curie@example.com']);
        $this->assertDatabaseMissing('coaching_requests', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);

        // Unpaid booking & payment deleted
        $this->assertDatabaseMissing('coaching_bookings', ['id' => $seeded['unpaidBooking']->id]);
        $this->assertDatabaseMissing('coaching_payments', ['id' => $seeded['unpaidPayment']->id]);

        // Paid coaching booking & payment retained WITHOUT PII under GDPR Art. 17(3)(b)
        $paidBooking = CoachingBooking::find($seeded['paidBooking']->id);
        $this->assertNotNull($paidBooking);
        $this->assertNull($paidBooking->user_id);
        $this->assertNull($paidBooking->coaching_request_id);
        $this->assertEquals('150.00', number_format((float) $paidBooking->amount_chf, 2, '.', ''));

        $paidPayment = CoachingPayment::find($seeded['paidPayment']->id);
        $this->assertNotNull($paidPayment);
        $this->assertNull($paidPayment->user_id);
        $this->assertNull($paidPayment->checkout_url);
        $this->assertNull($paidPayment->raw_payload);
        $this->assertEquals('150.00', number_format((float) $paidPayment->amount_chf, 2, '.', ''));

        // Paid subscription financial ledger retained WITHOUT PII
        $sub = UserSubscriptions::find($seeded['subscription']->id);
        $this->assertNotNull($sub);
        $this->assertNull($sub->user_id);
        $this->assertNull($sub->user_name);
        $this->assertNull($sub->user_email);
        $this->assertNull($sub->receipt_id);
        $this->assertNull($sub->purchase_token);
        $this->assertNull($sub->transaction_id);
        $this->assertNull($sub->original_transaction_id);
        $this->assertNull($sub->raw_response);
        $this->assertEquals('49.00', number_format((float) $sub->amount, 2, '.', ''));

        // Activity log scrubbed of PII
        $log = AdminActivityLog::firstOrFail();
        $this->assertStringNotContainsString('Marie Curie', $log->description);
        $this->assertStringNotContainsString('marie.curie@example.com', $log->description);
        $this->assertStringNotContainsString('+41791234567', $log->description);

        // User row anonymized and old bearer token rejected
        $freshUser = $user->fresh();
        $this->assertSame('deleted', $freshUser->status);
        $this->assertStringEndsWith('@deleted.local', $freshUser->email);
        $this->assertNull($freshUser->mfa_secret);
        $this->assertNull($freshUser->phone_no);
        $this->assertNull($freshUser->privacy_policy_accepted_at);

        $afterResp = $this->withHeaders($this->apiHeaders($token))->postJson('/api/user/get_profile');
        $this->assertContains($afterResp->status(), [401, 403]);
    }

    public function test_admin_delete_user_and_delete_business_anonymize_records(): void
    {
        $business = Business::create([
            'name' => 'Secret Boutique Bank',
            'email' => 'boutique@example.com',
            'contact_email' => 'privacy@boutique.example.com',
            'password' => Hash::make('BankPass#123'),
            'business_code' => 'BOUT01',
            'status' => 1,
        ]);
        $user = User::create([
            'user_type' => '2',
            'name' => 'Jean',
            'surname' => 'Dupont',
            'username' => 'jean_dupont',
            'email' => 'jean.dupont@example.com',
            'password' => Hash::make('StrongPass#123'),
            'business_id' => $business->id,
            'status' => 'active',
        ]);
        $seeded = $this->seedFullUserFootprint($business, $user);

        app(AdminUserRepository::class)->deleteUser($user->id);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('client_cases', ['id' => $seeded['case']->id]);
        $this->assertNotNull(CoachingPayment::find($seeded['paidPayment']->id));

        AdminActivityLog::create([
            'module' => 'Business',
            'action' => 'Update',
            'module_id' => $business->id,
            'description' => 'Updated Secret Boutique Bank (boutique@example.com)',
        ]);
        app(BusinessRepository::class)->DeleteBusiness($business->id);
        $this->assertDatabaseMissing('businesses', ['id' => $business->id]);
        $this->assertStringNotContainsString(
            'Secret Boutique Bank',
            AdminActivityLog::where('module', 'Business')->where('action', 'Update')->firstOrFail()->description
        );
    }

    public function test_recursive_log_purge_and_retention_pruning(): void
    {
        $testDir = storage_path('logs/gdpr-test-nested');
        File::ensureDirectoryExists($testDir);
        $oldFile = $testDir.'/old.log';
        $freshFile = $testDir.'/fresh.log';
        File::put($oldFile, 'old');
        File::put($freshFile, 'fresh');
        touch($oldFile, now()->subDays(45)->getTimestamp());

        DB::table('book_access_logs')->insert([
            [
                'book_id' => 1,
                'document_id' => 'doc-old',
                'access_token' => 'old-tok-1',
                'created_at' => now()->subDays(120),
                'updated_at' => now()->subDays(120),
            ],
            [
                'book_id' => 1,
                'document_id' => 'doc-new',
                'access_token' => 'new-tok-1',
                'created_at' => now()->subDays(5),
                'updated_at' => now()->subDays(5),
            ],
        ]);

        $oldContact = ContactUs::create([
            'name' => 'Old Contact',
            'email' => 'oldc@example.com',
            'subject' => 'Old',
            'message' => 'Old msg',
        ]);
        ContactUs::where('id', $oldContact->id)->update([
            'created_at' => now()->subDays(200),
            'updated_at' => now()->subDays(200),
        ]);
        ContactUs::create([
            'name' => 'New Contact',
            'email' => 'newc@example.com',
            'subject' => 'New',
            'message' => 'New msg',
        ]);

        $this->artisan('logs:purge-expired')->assertExitCode(0);
        $this->artisan('retention:prune-data')->assertExitCode(0);

        $this->assertFileDoesNotExist($oldFile);
        $this->assertFileExists($freshFile);
        $this->assertDatabaseMissing('book_access_logs', ['document_id' => 'doc-old']);
        $this->assertDatabaseHas('book_access_logs', ['document_id' => 'doc-new']);
        $this->assertDatabaseMissing('contact_us', ['email' => 'oldc@example.com']);
        $this->assertDatabaseHas('contact_us', ['email' => 'newc@example.com']);

        File::deleteDirectory($testDir);
    }
}
