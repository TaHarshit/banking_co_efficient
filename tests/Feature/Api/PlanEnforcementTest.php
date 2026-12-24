<?php

namespace Tests\Feature\Api;

use App\Classes\Api\UserSubscriptionsCls;
use App\Models\AiJob;
use App\Models\Business;
use App\Models\ClientCase;
use App\Models\Plans;
use App\Models\User;
use App\Models\UserSubscriptions;
use App\Services\QuotaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlanEnforcementTest extends TestCase
{
    use RefreshDatabase;

    protected QuotaService $quotaService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->quotaService = app(QuotaService::class);
        $this->seed(\Database\Seeders\PlansSeeder::class);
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
    public function it_seeds_exact_store_product_ids_and_v2_quotas()
    {
        $monthly = Plans::where('plan_slug', 'pro_monthly')->first();
        $yearly = Plans::where('plan_slug', 'pro_annual')->first();
        $recharge = Plans::where('plan_slug', 'recharge')->first();
        $launch = Plans::where('plan_slug', 'launch')->first();
        $trial = Plans::where('plan_slug', 'free_trial')->first();

        $this->assertNotNull($monthly);
        $this->assertEquals('com.negomaster.monthly', $monthly->ios_product_id);
        $this->assertEquals('com.negomaster.monthly', $monthly->android_product_id);
        $this->assertEquals(8, $monthly->analyses_quota);
        $this->assertEquals(42, $monthly->questions_quota);

        $this->assertNotNull($yearly);
        $this->assertEquals('com.negomaster.yearly', $yearly->ios_product_id);
        $this->assertEquals(100, $yearly->analyses_quota);
        $this->assertEquals(500, $yearly->questions_quota);

        $this->assertNotNull($recharge);
        $this->assertEquals('com.negomaster.singleanaysis', $recharge->ios_product_id);
        $this->assertTrue($recharge->isRecharge());
        $this->assertEquals(10, $recharge->analyses_quota);
        $this->assertEquals(50, $recharge->questions_quota);

        $this->assertNull($launch->analyses_quota);
        $this->assertNull($launch->questions_quota);

        $this->assertEquals(3, $trial->analyses_quota);
        $this->assertEquals(20, $trial->questions_quota);
    }

    /** @test */
    public function it_allows_unlimited_access_during_launch_and_restricts_post_launch()
    {
        $user = $this->makeUser();

        Config::set('pricing.phase', 'launch');
        $this->assertTrue($user->isUnlimited());
        $this->assertTrue($user->canRunAnalysis());
        $this->assertTrue($user->canAskQuestion());
        $this->assertTrue($user->canExportCasePdf());
        $this->assertTrue($user->canExportSummaryPdf());
        $this->assertTrue($this->quotaService->consumeAnalysis($user)['allowed']);
        $this->assertTrue($this->quotaService->consumeQuestion($user)['allowed']);

        $launchSummary = $this->quotaService->getSummary($user);
        $this->assertEquals('launch', $launchSummary['scope']);
        $this->assertNull($launchSummary['analyses_remaining']);
        $this->assertNull($launchSummary['questions_remaining']);
        $this->assertTrue($launchSummary['is_unlimited']);

        Config::set('pricing.phase', 'post_launch');
        $this->assertFalse($user->isUnlimited());
        $this->assertFalse($user->canRunAnalysis());
        $this->assertFalse($user->canAskQuestion());
        $this->assertFalse($user->canExportCasePdf());
        $this->assertFalse($user->canExportSummaryPdf());
        $this->assertFalse($this->quotaService->consumeAnalysis($user)['allowed']);
        $this->assertEquals('NO_ACTIVE_SUBSCRIPTION', $this->quotaService->consumeAnalysis($user)['error_code']);

        // Free trial allows PDF export post-launch
        $trial = Plans::where('plan_slug', 'free_trial')->first();
        UserSubscriptions::create([
            'user_id' => $user->id,
            'plan_id' => $trial->id,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addDays(29),
            'analyses_quota' => 3,
            'questions_quota' => 20,
            'status' => 1,
        ]);

        $this->assertTrue($user->canExportCasePdf());
        $this->assertTrue($user->canExportSummaryPdf());
    }

    /** @test */
    public function it_enforces_monthly_quotas_and_blocks_recharge()
    {
        Config::set('pricing.phase', 'post_launch');
        $user = $this->makeUser();
        $monthly = Plans::where('plan_slug', 'pro_monthly')->first();

        $sub = UserSubscriptions::create([
            'user_id' => $user->id,
            'plan_id' => $monthly->id,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addDays(29),
            'analyses_quota' => 8,
            'analyses_used' => 7,
            'questions_quota' => 42,
            'questions_used' => 42,
            'status' => 1,
        ]);

        $summary = $this->quotaService->getSummary($user);
        $this->assertFalse($summary['can_buy_recharge']);
        $this->assertTrue($summary['low_analyses_alert']); // 1 left <= floor(8 * 0.1) min 1
        $this->assertTrue($summary['low_questions_alert']); // 0 left

        // Last analysis succeeds
        $res1 = $this->quotaService->consumeAnalysis($user);
        $this->assertTrue($res1['allowed']);
        $this->assertEquals('user_base', $res1['source']);

        // 9th analysis fails with can_buy_recharge = false
        $res2 = $this->quotaService->consumeAnalysis($user);
        $this->assertFalse($res2['allowed']);
        $this->assertEquals('ANALYSES_QUOTA_EXCEEDED', $res2['error_code']);
        $this->assertFalse($res2['can_buy_recharge']);

        // Questions exhausted
        $qRes = $this->quotaService->consumeQuestion($user);
        $this->assertFalse($qRes['allowed']);
        $this->assertEquals('QUESTIONS_QUOTA_EXCEEDED', $qRes['error_code']);
    }

    /** @test */
    public function it_allows_recharge_for_annual_users_consumes_base_first_and_refunds_exact_bucket()
    {
        $user = $this->makeUser();
        $yearly = Plans::where('plan_slug', 'pro_annual')->first();
        $recharge = Plans::where('plan_slug', 'recharge')->first();

        $sub = UserSubscriptions::create([
            'user_id' => $user->id,
            'plan_id' => $yearly->id,
            'subscription_start_date' => now()->subDays(10),
            'subscription_end_date' => now()->addDays(355),
            'analyses_quota' => 100,
            'analyses_used' => 99,
            'questions_quota' => 500,
            'questions_used' => 500,
            'status' => 1,
        ]);

        $repo = app(\App\Repositories\Api\UserSubscriptionsRepository::class);
        $repo->applyRechargeToSubscription($user, $sub, $recharge, [
            'transaction_id' => 'tx_recharge_' . uniqid(),
            'purchase_from' => '0',
        ]);

        $sub->refresh();
        $this->assertEquals(10, $sub->recharge_analyses_total);
        $this->assertEquals(50, $sub->recharge_questions_total);

        // Consumes base (100th) first
        $first = $this->quotaService->consumeAnalysis($user);
        $this->assertTrue($first['allowed']);
        $this->assertEquals('user_base', $first['source']);

        // Next consumes recharge
        $second = $this->quotaService->consumeAnalysis($user);
        $this->assertTrue($second['allowed']);
        $this->assertEquals('user_recharge', $second['source']);

        $case = ClientCase::create([
            'user_id' => $user->id,
            'client_alias' => 'Test Client',
            'case_reference' => 'REF-' . uniqid(),
            'context_overview' => 'ctx',
        ]);

        $aiJob = AiJob::create([
            'user_id' => $user->id,
            'case_id' => $case->id,
            'job_type' => 'analyze_case',
            'status' => 'failed',
            'attempts' => 1,
            'quota_source' => $second['source'],
            'quota_subscription_id' => $second['subscription_id'],
        ]);

        // Refund twice — should only decrement ONCE
        $this->quotaService->refundAnalysis($aiJob->quota_subscription_id, null, $aiJob->quota_source, $aiJob);
        $this->quotaService->refundAnalysis($aiJob->quota_subscription_id, null, $aiJob->quota_source, $aiJob);

        $sub->refresh();
        $this->assertEquals(0, $sub->recharge_analyses_used);
        $this->assertEquals(100, $sub->analyses_used);
    }

    /** @test */
    public function it_supports_pooled_business_organization_credits_and_refunds()
    {
        $suffix = uniqid();
        $business = Business::create([
            'name' => 'Org ' . $suffix,
            'email' => "org_{$suffix}@example.com",
            'status' => 1,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addYear(),
            'user_quota' => 5,
            'analyses_quota' => 2,
            'analyses_used' => 0,
            'questions_quota' => 1,
            'questions_used' => 0,
        ]);

        $emp1 = $this->makeUser(['business_id' => $business->id]);
        $emp2 = $this->makeUser(['business_id' => $business->id]);

        $a1 = $this->quotaService->consumeAnalysis($emp1);
        $a2 = $this->quotaService->consumeAnalysis($emp2);
        $a3 = $this->quotaService->consumeAnalysis($emp1);

        $this->assertTrue($a1['allowed']);
        $this->assertEquals('business_base', $a1['source']);
        $this->assertEquals($business->id, $a1['business_id']);
        $this->assertTrue($a2['allowed']);
        $this->assertFalse($a3['allowed']);
        $this->assertEquals('BUSINESS_ANALYSES_QUOTA_EXCEEDED', $a3['error_code']);

        // Refund 1 analysis back to business pool
        $this->quotaService->refundAnalysis(null, $business->id, 'business_base');
        $business->refresh();
        $this->assertEquals(1, $business->analyses_used);
    }

    /** @test */
    public function it_fails_closed_for_unverified_android_purchases()
    {
        Http::fake([
            '*' => Http::response(['error' => 'unauthorized'], 401),
        ]);

        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $svc = app(UserSubscriptionsCls::class);
        $resp = $svc->CompletePayment([
            'purchase_token' => 'fake_token_' . uniqid(),
            'product_id' => 'com.negomaster.yearly',
        ]);

        $this->assertNotEquals(200, $resp['code']);
        $this->assertNull($this->quotaService->getActiveSubscription($user));
    }

    /** @test */
    public function it_prevents_double_crediting_and_cross_account_receipt_reuse()
    {
        Config::set('services.apple_iap.password', 'test_secret');
        Config::set('services.apple_iap.sandbox_url', 'https://sandbox.itunes.apple.com/verifyReceipt');
        Config::set('app.env', 'testing');

        $txId = 'apple_tx_' . uniqid();
        $user1 = $this->makeUser();
        $user2 = $this->makeUser();

        $yearly = Plans::where('plan_slug', 'pro_annual')->first();
        UserSubscriptions::create([
            'user_id' => $user1->id,
            'plan_id' => $yearly->id,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addYear(),
            'analyses_quota' => 100,
            'questions_quota' => 500,
            'status' => 1,
        ]);

        Http::fake([
            'sandbox.itunes.apple.com/verifyReceipt' => Http::response([
                'status' => 0,
                'receipt' => [
                    'in_app' => [
                        [
                            'product_id' => 'com.negomaster.singleanaysis',
                            'transaction_id' => $txId,
                            'original_transaction_id' => $txId,
                            'purchase_date_ms' => (string) (now()->timestamp * 1000),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $svc = app(UserSubscriptionsCls::class);

        $this->actingAs($user1, 'api');
        $first = $svc->CompletePayment(['receipt_id' => 'receipt_1']);
        $this->assertEquals(200, $first['code']);
        $this->assertEquals(10, $this->quotaService->getSummary($user1)['recharge_analyses_total']);

        // Replay by same user: idempotent, NO extra credits
        $replay = $svc->CompletePayment(['receipt_id' => 'receipt_1']);
        $this->assertEquals(200, $replay['code']);
        $this->assertEquals(10, $this->quotaService->getSummary($user1)['recharge_analyses_total']);

        // Replay by another user: rejected
        $this->actingAs($user2, 'api');
        $stolen = $svc->CompletePayment(['receipt_id' => 'receipt_1']);
        $this->assertEquals(422, $stolen['code']);
        $this->assertEquals('RECEIPT_ALREADY_USED', $stolen['error_code']);
    }
}
