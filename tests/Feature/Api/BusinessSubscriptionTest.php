<?php

namespace Tests\Feature\Api;

use App\Classes\Api\ClientCaseCls;
use App\Classes\Api\UserSubscriptionsCls;
use App\Jobs\GeneratePlanJob;
use App\Models\Business;
use App\Models\ClientCase;
use App\Models\Plans;
use App\Models\User;
use App\Repositories\Admin\BusinessRepository;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BusinessSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected QuotaService $quotaService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quotaService = app(QuotaService::class);
        $this->seed(\Database\Seeders\PlansSeeder::class);
        Config::set('pricing.phase', 'post_launch');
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
    public function it_shares_business_plan_expiry_and_pooled_quotas_across_all_company_users()
    {
        Queue::fake();

        $plan = Plans::where('plan_slug', 'pro_annual')->first();
        $startDate = now()->subDays(5)->startOfDay();
        $endDate = now()->addDays(360)->endOfDay();

        $business = Business::create([
            'name' => 'Acme Bank',
            'email' => 'acme_' . uniqid() . '@example.com',
            'status' => 1,
            'plan_id' => $plan->id,
            'subscription_start_date' => $startDate,
            'subscription_end_date' => $endDate,
            'user_quota' => 25,
            'is_pilot' => true,
            'analyses_quota' => 50,
            'analyses_used' => 0,
            'questions_quota' => 200,
            'questions_used' => 0,
            'payment_mode' => 'bank_transfer',
        ]);

        $userA = $this->makeUser(['business_id' => $business->id]);
        $userB = $this->makeUser(['business_id' => $business->id]);

        $subCls = app(UserSubscriptionsCls::class);

        // Both users see the exact same business plan, slug, expiry, and pooled quotas
        $this->actingAs($userA, 'api');
        $resA = $subCls->GetUserCurrentPlan([]);
        $this->assertEquals(200, $resA['code']);
        $this->assertEmpty($resA['plans']);
        $this->assertTrue($resA['data']['is_subscribed']);
        $this->assertTrue($resA['data']['is_business_user']);
        $this->assertFalse($resA['data']['is_first_time_user']);
        $this->assertTrue($resA['data']['is_pilot']);
        $this->assertEquals('business', $resA['data']['scope']);
        $this->assertEquals('pro_annual', $resA['data']['plan_slug']);
        $this->assertEquals(50, $resA['data']['analyses_quota']);
        $this->assertEquals(50, $resA['data']['analyses_remaining']);
        $this->assertEquals(200, $resA['data']['questions_quota']);
        $this->assertEquals(200, $resA['data']['questions_remaining']);
        $this->assertEquals($endDate->format('Y-m-d H:i:s'), $resA['data']['subscription_end_date']);

        // User A generates a plan -> pooled analyses_used becomes 1 for BOTH users
        $caseA = ClientCase::create([
            'user_id' => $userA->id,
            'client_alias' => 'Client A',
            'case_reference' => 'CASE-' . uniqid(),
            'context_overview' => 'ctx',
            'ai_analysis' => ['summary' => 'ok'],
        ]);
        $caseCls = app(ClientCaseCls::class);
        $planGen = $caseCls->GeneratePlan(['case_id' => $caseA->id]);
        $this->assertEquals(200, $planGen['code']);
        Queue::assertPushed(GeneratePlanJob::class);

        // User B asks a question -> pooled questions_used becomes 1 for BOTH users
        $this->actingAs($userB, 'api');
        $qRes = $this->quotaService->consumeQuestion($userB);
        $this->assertTrue($qRes['allowed']);
        $this->assertEquals('business_base', $qRes['source']);

        $resB = $subCls->GetUserCurrentPlan([]);
        $this->assertEquals(1, $resB['data']['analyses_used']);
        $this->assertEquals(49, $resB['data']['analyses_remaining']);
        $this->assertEquals(1, $resB['data']['questions_used']);
        $this->assertEquals(199, $resB['data']['questions_remaining']);
    }

    /** @test */
    public function it_reports_expired_business_subscription_and_blocks_individual_iap()
    {
        $plan = Plans::where('plan_slug', 'pro_annual')->first();
        $endDate = now()->subDays(2)->format('Y-m-d H:i:s');

        $business = Business::create([
            'name' => 'Expired Corp',
            'email' => 'exp_' . uniqid() . '@example.com',
            'status' => 1,
            'plan_id' => $plan->id,
            'subscription_start_date' => now()->subYear(),
            'subscription_end_date' => $endDate,
            'user_quota' => 10,
            'analyses_quota' => 50,
            'analyses_used' => 10,
            'questions_quota' => 100,
            'questions_used' => 20,
        ]);

        $user = $this->makeUser(['business_id' => $business->id]);
        $this->actingAs($user, 'api');

        $subCls = app(UserSubscriptionsCls::class);
        $res = $subCls->GetUserCurrentPlan([]);

        $this->assertEquals(200, $res['code']);
        $this->assertFalse($res['data']['is_subscribed']);
        $this->assertEquals(0, $res['data']['status']);
        $this->assertEquals('Expired', $res['data']['status_text']);
        $this->assertEquals(0, $res['data']['days_remaining']);
        $this->assertEquals('pro_annual', $res['data']['plan_slug']);
        $this->assertEquals($endDate, $res['data']['subscription_end_date']);
        $this->assertEmpty($res['plans']);

        // Business user cannot buy individual IAP or claim free trial
        $iapRes = $subCls->CompletePayment(['plan_id' => $plan->id]);
        $this->assertEquals(403, $iapRes['code']);
        $this->assertEquals('BUSINESS_MANAGED_SUBSCRIPTION', $iapRes['error_code']);
    }

    /** @test */
    public function admin_repository_saves_business_pooled_quotas_and_preserves_usage_unless_reset()
    {
        $plan = Plans::where('plan_slug', 'pro_annual')->first();
        $repo = app(BusinessRepository::class);

        $email = 'b2b_' . uniqid() . '@example.com';
        $business = $repo->StoreBusiness(
            'B2B Org',
            $email,
            null,
            'Zurich',
            1,
            0,
            [
                'plan_id' => $plan->id,
                'subscription_start_date' => now()->format('Y-m-d'),
                'subscription_end_date' => now()->addYear()->format('Y-m-d'),
                'user_quota' => 15,
                'analyses_quota' => 300,
                'questions_quota' => 1500,
                'recharge_analyses_total' => 20,
                'recharge_questions_total' => 100,
                'is_pilot' => true,
                'payment_mode' => 'bank_transfer',
            ]
        );

        $this->assertNotNull($business);
        $this->assertEquals(300, $business->analyses_quota);
        $this->assertEquals(1500, $business->questions_quota);
        $this->assertEquals(20, $business->recharge_analyses_total);
        $this->assertEquals(100, $business->recharge_questions_total);
        $this->assertTrue($business->is_pilot);

        // Simulate usage, then edit without reset_usage -> usage must be preserved
        $business->update(['analyses_used' => 12, 'questions_used' => 40]);

        $repo->StoreBusiness(
            'B2B Org Updated',
            $email,
            null,
            'Geneva',
            1,
            $business->id,
            [
                'plan_id' => $plan->id,
                'subscription_start_date' => now()->format('Y-m-d'),
                'subscription_end_date' => now()->addYear()->format('Y-m-d'),
                'user_quota' => 20,
                'analyses_quota' => 300,
                'questions_quota' => 1500,
                'is_pilot' => false,
                'reset_usage' => false,
            ]
        );

        $business->refresh();
        $this->assertEquals(12, $business->analyses_used);
        $this->assertEquals(40, $business->questions_used);
        $this->assertFalse($business->is_pilot);

        // Edit WITH reset_usage = true -> usage resets to 0
        $repo->StoreBusiness(
            'B2B Org Renewed',
            $email,
            null,
            'Geneva',
            1,
            $business->id,
            [
                'plan_id' => $plan->id,
                'subscription_start_date' => now()->format('Y-m-d'),
                'subscription_end_date' => now()->addYears(2)->format('Y-m-d'),
                'user_quota' => 20,
                'analyses_quota' => 300,
                'questions_quota' => 1500,
                'reset_usage' => true,
            ]
        );

        $business->refresh();
        $this->assertEquals(0, $business->analyses_used);
        $this->assertEquals(0, $business->questions_used);
    }
}

