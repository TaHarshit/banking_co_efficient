<?php

namespace Tests\Feature\Api;

use App\Models\AiJob;
use App\Models\Business;
use App\Models\ClientCase;
use App\Models\LaunchUsageCounter;
use App\Models\Plans;
use App\Models\User;
use App\Models\UserSubscriptions;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class LaunchSafeguardTest extends TestCase
{
    use RefreshDatabase;

    protected QuotaService $quotaService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quotaService = app(QuotaService::class);
        $this->seed(\Database\Seeders\PlansSeeder::class);
        Config::set('pricing.phase', 'launch');
        Config::set('pricing.launch_safeguard.enabled', false);
        Config::set('pricing.launch_safeguard.auto_trigger_daily_analyses', 0);
    }

    protected function makeUser(array $overrides = []): User
    {
        $suffix = uniqid();

        return User::create(array_merge([
            'name' => 'Test User ' . $suffix,
            'username' => 'user_' . $suffix,
            'email' => "user_{$suffix}@example.com",
            'password' => bcrypt('password'),
            'status' => 'active',
            'user_type' => 2,
        ], $overrides));
    }

    /** @test */
    public function it_remains_unlimited_during_launch_when_safeguard_is_disabled()
    {
        $user = $this->makeUser();

        $summary = $this->quotaService->getSummary($user);
        $this->assertTrue($summary['is_unlimited']);
        $this->assertNull($summary['analyses_remaining']);
        $this->assertNull($summary['questions_remaining']);

        $res = $this->quotaService->consumeAnalysis($user);
        $this->assertTrue($res['allowed']);
        $this->assertEquals('none', $res['source']);
    }

    /** @test */
    public function it_enforces_per_user_daily_and_total_caps_and_refunds_on_failure()
    {
        Config::set('pricing.launch_safeguard.enabled', true);
        Config::set('pricing.launch_safeguard.per_user_daily_analyses', 2);
        Config::set('pricing.launch_safeguard.per_user_total_analyses', 5);
        Config::set('pricing.launch_safeguard.global_daily_analyses', 100);

        $user = $this->makeUser();

        $summaryBefore = $this->quotaService->getSummary($user);
        $this->assertFalse($summaryBefore['is_unlimited']);
        $this->assertEquals(2, $summaryBefore['analyses_remaining']);

        // 1st and 2nd succeed
        $r1 = $this->quotaService->consumeAnalysis($user);
        $r2 = $this->quotaService->consumeAnalysis($user);
        $this->assertTrue($r1['allowed']);
        $this->assertEquals('launch_safeguard', $r1['source']);
        $this->assertTrue($r2['allowed']);

        // 3rd blocked by per-user daily limit
        $r3 = $this->quotaService->consumeAnalysis($user);
        $this->assertFalse($r3['allowed']);
        $this->assertEquals('LAUNCH_FAIR_USE_LIMIT', $r3['error_code']);

        // Refund 1 failed AiJob -> user gets 1 slot back
        $case = ClientCase::create([
            'user_id' => $user->id,
            'client_alias' => 'Client',
            'case_reference' => 'CASE-' . uniqid(),
            'context_overview' => 'ctx',
        ]);
        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'case_id' => $case->id,
            'job_type' => 'generate_plan',
            'status' => 'failed',
            'attempts' => 1,
            'quota_source' => 'launch_safeguard',
        ]);
        $this->quotaService->refundAnalysis(null, null, 'launch_safeguard', $aiJob);

        $summaryAfterRefund = $this->quotaService->getSummary($user);
        $this->assertEquals(1, $summaryAfterRefund['analyses_remaining']);

        $r4 = $this->quotaService->consumeAnalysis($user);
        $this->assertTrue($r4['allowed']);
    }

    /** @test */
    public function it_stops_free_launch_users_at_global_budget_while_paid_and_business_users_keep_working()
    {
        Config::set('pricing.launch_safeguard.enabled', true);
        Config::set('pricing.launch_safeguard.per_user_daily_analyses', 10);
        Config::set('pricing.launch_safeguard.per_user_total_analyses', 50);
        Config::set('pricing.launch_safeguard.global_daily_analyses', 2);

        $freeUser1 = $this->makeUser();
        $freeUser2 = $this->makeUser();
        $freeUser3 = $this->makeUser();

        // Exhaust global daily budget (2)
        $this->assertTrue($this->quotaService->consumeAnalysis($freeUser1)['allowed']);
        $this->assertTrue($this->quotaService->consumeAnalysis($freeUser2)['allowed']);

        // 3rd free Launch user hits global capacity circuit breaker
        $blocked = $this->quotaService->consumeAnalysis($freeUser3);
        $this->assertFalse($blocked['allowed']);
        $this->assertEquals('LAUNCH_CAPACITY_REACHED', $blocked['error_code']);

        // Paid Pro user is NOT blocked by Launch global budget
        $proUser = $this->makeUser();
        $monthly = Plans::where('plan_slug', 'pro_monthly')->first();
        UserSubscriptions::create([
            'user_id' => $proUser->id,
            'plan_id' => $monthly->id,
            'subscription_start_date' => now()->subMinute(),
            'subscription_end_date' => now()->addMonth(),
            'analyses_quota' => 8,
            'questions_quota' => 42,
            'status' => 1,
        ]);
        $proRes = $this->quotaService->consumeAnalysis($proUser);
        $this->assertTrue($proRes['allowed']);
        $this->assertEquals('user_base', $proRes['source']);

        // Business user is NOT blocked by Launch global budget
        $business = Business::create([
            'name' => 'Org',
            'email' => 'org_' . uniqid() . '@example.com',
            'status' => 1,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addYear(),
            'analyses_quota' => 10,
            'questions_quota' => 50,
        ]);
        $bizUser = $this->makeUser(['business_id' => $business->id]);
        $bizRes = $this->quotaService->consumeAnalysis($bizUser);
        $this->assertTrue($bizRes['allowed']);
        $this->assertEquals('business_base', $bizRes['source']);
    }

    /** @test */
    public function it_auto_triggers_safeguard_when_global_daily_threshold_is_reached()
    {
        Config::set('pricing.launch_safeguard.enabled', false);
        Config::set('pricing.launch_safeguard.auto_trigger_daily_analyses', 2);
        Config::set('pricing.launch_safeguard.per_user_daily_analyses', 1);
        Config::set('pricing.launch_safeguard.per_user_total_analyses', 5);
        Config::set('pricing.launch_safeguard.global_daily_analyses', 100);

        $u1 = $this->makeUser();
        $u2 = $this->makeUser();
        $u3 = $this->makeUser();

        // First 2 calls run before threshold is reached -> source = none
        $r1 = $this->quotaService->consumeAnalysis($u1);
        $r2 = $this->quotaService->consumeAnalysis($u2);
        $this->assertEquals('none', $r1['source']);
        $this->assertEquals('none', $r2['source']);
        $this->assertTrue($this->quotaService->isLaunchSafeguardActive());

        // Subsequent calls automatically enforce Launch Safeguard
        $r3 = $this->quotaService->consumeAnalysis($u3);
        $this->assertTrue($r3['allowed']);
        $this->assertEquals('launch_safeguard', $r3['source']);

        $r4 = $this->quotaService->consumeAnalysis($u3);
        $this->assertFalse($r4['allowed']);
        $this->assertEquals('LAUNCH_FAIR_USE_LIMIT', $r4['error_code']);
    }
}

