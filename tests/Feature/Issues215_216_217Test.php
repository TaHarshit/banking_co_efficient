<?php

namespace Tests\Feature;

use App\Jobs\AnalyzeCaseJob;
use App\Jobs\GeneratePlanJob;
use App\Jobs\SummarizeCasesJob;
use App\Models\AdminActivityLog;
use App\Models\AiJob;
use App\Models\Business;
use App\Models\BusinessActivityLog;
use App\Models\ClientCase;
use App\Models\User;
use App\Repositories\Api\NotificationsRepository;
use App\Services\ActivityLogAnonymizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Issues215_216_217Test extends TestCase
{
    use RefreshDatabase;

    public function test_215_ai_jobs_do_not_send_internal_client_id_in_prompts_or_payloads(): void
    {
        Http::fake([
            '*/analyze-case' => Http::response([
                'ai_recommendations' => ['Rec 1'],
                'suggested_readings' => [],
                'ai_challenges' => ['Challenge 1'],
            ], 200),
            '*/generate-plan' => Http::response([
                'executive_summary' => 'Summary',
                'meeting_objectives' => ['Obj 1'],
                'action_plan' => ['phase_1' => ['title' => 'Phase 1', 'steps' => ['Step 1']]],
                'strategic_recommendations' => ['Strat 1'],
                'critical_success_factors' => ['CSF 1'],
                'plan_b' => ['Backup'],
            ], 200),
            '*/summarize-client-cases' => Http::response([
                'executive_summary' => 'Summary',
                'client_profile_and_evolution' => 'Steady',
                'total_cases_analyzed' => 1,
                'cases_overview' => [],
                'recurring_patterns_and_objections' => [],
                'client_red_flags' => [],
                'proven_strategies_and_successes' => [],
                'pitfalls_and_lessons_learned' => [],
                'strategic_recommendations_for_future' => [],
            ], 200),
        ]);

        $user = User::factory()->create(['status' => 'active']);
        $case = ClientCase::create([
            'user_id' => $user->id,
            'client_id' => 'CLI-1798309294',
            'client_alias' => 'Alpine Corp',
            'context_overview' => 'Credit renewal negotiation',
            'case_details' => ['amount' => '1M'],
            'ai_analysis' => ['ai_recommendations' => ['Rec 1']],
        ]);

        $notifications = $this->createMock(NotificationsRepository::class);

        $job1 = AiJob::create(['job_id' => 'job-analyze-215', 'user_id' => $user->id, 'case_id' => $case->id, 'job_type' => 'analyze_case', 'status' => 'pending']);
        (new AnalyzeCaseJob($job1->id, $case->id, $user->id, 'en'))->handle($notifications);

        $job2 = AiJob::create(['job_id' => 'job-plan-215', 'user_id' => $user->id, 'case_id' => $case->id, 'job_type' => 'generate_plan', 'status' => 'pending']);
        (new GeneratePlanJob($job2->id, $case->id, $user->id, null, null, 'en'))->handle($notifications);

        $job3 = AiJob::create(['job_id' => 'job-sum-215', 'user_id' => $user->id, 'case_id' => $case->id, 'job_type' => 'summarize_cases', 'status' => 'pending']);
        app()->call([new SummarizeCasesJob($job3->id, $user->id, 'CLI-1798309294', $case->id, 'en'), 'handle']);

        Http::assertSentCount(3);
        Http::assertSent(function ($request) {
            return ! str_contains($request->body(), 'CLI-1798309294')
                && ! array_key_exists('client_id', $request->data());
        });

        $serverPy = file_get_contents(base_path('pdf_service/api/server.py'));
        $this->assertStringNotContainsString('Client ID: {request.client_id', $serverPy);
    }

    public function test_216_business_activity_log_records_manager_name_and_real_forwarded_ip(): void
    {
        $business = Business::create([
            'name' => 'Test bank',
            'email' => 'testbank216@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'TB216',
            'status' => 1,
        ]);

        $manager = \App\Models\BankManager::create([
            'business_id' => $business->id,
            'name' => 'Alice Dupont',
            'email' => 'alice.dupont@example.com',
            'password' => Hash::make('ManagerPass123456!'),
            'status' => 1,
        ]);

        $this->actingAs($manager, 'business_manager')
            ->withSession([
                'business_role' => 'manager',
                'manager_id' => $manager->id,
                'manager_name' => 'Alice Dupont',
                'mfa_verified_business' => true,
            ])
            ->withServerVariables([
                'REMOTE_ADDR' => '172.18.0.1',
                'HTTP_X_FORWARDED_FOR' => '203.0.113.45',
            ])
            ->get(route('business.skill-assessment.exam-results'))
            ->assertOk();

        logBusinessActivity('Exam Results', 'View', 10, 'Viewed exam results', null, $business->id);

        $log = BusinessActivityLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($manager->id, $log->actor_id);
        $this->assertSame('Alice Dupont', $log->actor_name);
        $this->assertSame('203.0.113.45', $log->ip_address);
    }

    public function test_217_deleted_user_pii_is_anonymized_and_logs_older_than_30_days_are_pruned(): void
    {
        $business = Business::create([
            'name' => 'Retention Bank',
            'email' => 'retbank@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'RET217',
            'status' => 1,
        ]);

        $admin = User::factory()->create(['user_type' => '1', 'status' => 'active']);

        $adminLog = AdminActivityLog::create([
            'admin_id' => $admin->id,
            'module' => 'User',
            'action' => 'Update',
            'module_id' => 55,
            'description' => 'Updated User: Jean Martin (jean.martin@example.com)',
            'data' => ['name' => 'Jean Martin', 'email' => 'jean.martin@example.com'],
            'ip_address' => '198.51.100.1',
        ]);

        $bizLog = BusinessActivityLog::create([
            'business_id' => $business->id,
            'actor_id' => 55,
            'actor_name' => 'Jean Martin',
            'module' => 'Managers',
            'action' => 'Update',
            'module_id' => 55,
            'description' => 'Updated bank manager: Jean Martin (jean.martin@example.com)',
            'data' => ['email' => 'jean.martin@example.com'],
            'ip_address' => '198.51.100.1',
        ]);

        $anon = ActivityLogAnonymizer::anonymize('jean.martin@example.com', 'Jean Martin', 55, 55);

        $adminLog->refresh();
        $bizLog->refresh();

        $this->assertStringNotContainsString('Jean Martin', $adminLog->description);
        $this->assertStringNotContainsString('jean.martin@example.com', $adminLog->description);
        $this->assertStringContainsString($anon, $adminLog->description);
        $this->assertSame($anon, $adminLog->data['email']);

        $this->assertSame($anon, $bizLog->actor_name);
        $this->assertNull($bizLog->actor_id);
        $this->assertStringNotContainsString('jean.martin@example.com', $bizLog->description);

        // Create expired (31 days old) and fresh (5 days old) logs and prune
        $expiredAdmin = AdminActivityLog::create(['module' => 'Auth', 'action' => 'Login', 'description' => 'Old']);
        AdminActivityLog::where('id', $expiredAdmin->id)->update(['created_at' => now()->subDays(31)]);

        $expiredBiz = BusinessActivityLog::create(['business_id' => $business->id, 'module' => 'Auth', 'action' => 'Login', 'description' => 'Old']);
        BusinessActivityLog::where('id', $expiredBiz->id)->update(['created_at' => now()->subDays(31)]);

        Artisan::call('activity-logs:prune');

        $this->assertDatabaseMissing('admin_activity_logs', ['id' => $expiredAdmin->id]);
        $this->assertDatabaseMissing('business_activity_logs', ['id' => $expiredBiz->id]);
        $this->assertDatabaseHas('admin_activity_logs', ['id' => $adminLog->id]);
        $this->assertDatabaseHas('business_activity_logs', ['id' => $bizLog->id]);
    }
}
