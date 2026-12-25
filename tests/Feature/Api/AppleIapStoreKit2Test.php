<?php

namespace Tests\Feature\Api;

use App\Classes\Api\ClientCaseCls;
use App\Classes\Api\UserSubscriptionsCls;
use App\Jobs\AnalyzeCaseJob;
use App\Jobs\GeneratePlanJob;
use App\Models\ClientCase;
use App\Models\Plans;
use App\Models\User;
use App\Models\UserSubscriptions;
use App\Services\AppleAppStoreService;
use App\Services\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Readdle\AppStoreServerAPI\ResponseBodyV2;
use Tests\TestCase;

class AppleIapStoreKit2Test extends TestCase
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
    public function it_activates_subscription_with_storekit2_signed_transaction()
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $txId = '2000000999001';
        $origTxId = '2000000999000';

        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('verifySignedTransaction')
            ->once()
            ->with('fake.jws.token')
            ->andReturn([
                'ok' => true,
                'message' => 'Verified.',
                'transaction' => [
                    'product_id' => 'com.negomaster.monthly',
                    'transaction_id' => $txId,
                    'original_transaction_id' => $origTxId,
                    'start_date' => now()->subMinute(),
                    'end_date' => now()->addMonth(),
                    'revocation_date' => null,
                    'environment' => 'sandbox',
                    'type' => 'Auto-Renewable Subscription',
                    'bundle_id' => 'com.negomaster.app',
                ],
                'raw_body' => '{"transactionId":"2000000999001"}',
            ]);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $svc = app(UserSubscriptionsCls::class);
        $resp = $svc->CompletePayment([
            'signed_transaction' => 'fake.jws.token',
        ]);

        $this->assertEquals(200, $resp['code']);
        $this->assertTrue($resp['data']['is_subscribed']);

        $sub = UserSubscriptions::where('transaction_id', $txId)->first();
        $this->assertNotNull($sub);
        $this->assertEquals($user->id, $sub->user_id);
        $this->assertEquals($origTxId, $sub->original_transaction_id);
        $this->assertEquals('sandbox', $sub->environment);
        $this->assertEquals(1, $sub->status);
    }

    /** @test */
    public function it_activates_subscription_via_transaction_id_and_blocks_cross_account_reuse()
    {
        $user1 = $this->makeUser();
        $user2 = $this->makeUser();

        $txId = '2000000888001';
        $origTxId = '2000000888000';

        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('getTransactionInfo')
            ->twice()
            ->with($txId)
            ->andReturn([
                'ok' => true,
                'message' => 'Verified.',
                'environment' => 'production',
                'transaction' => [
                    'product_id' => 'com.negomaster.yearly',
                    'transaction_id' => $txId,
                    'original_transaction_id' => $origTxId,
                    'start_date' => now()->subMinute(),
                    'end_date' => now()->addYear(),
                    'revocation_date' => null,
                    'environment' => 'production',
                ],
                'raw_body' => '{"transactionId":"2000000888001"}',
            ]);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $svc = app(UserSubscriptionsCls::class);

        $this->actingAs($user1, 'api');
        $first = $svc->CompletePayment(['transaction_id' => $txId]);
        $this->assertEquals(200, $first['code']);
        $this->assertTrue($first['data']['is_subscribed']);

        // Second user attempting to reuse same transaction_id must be rejected
        $this->actingAs($user2, 'api');
        $stolen = $svc->CompletePayment(['transaction_id' => $txId]);
        $this->assertEquals(422, $stolen['code']);
        $this->assertEquals('RECEIPT_ALREADY_USED', $stolen['error_code']);
    }

    /** @test */
    public function it_rejects_revoked_storekit2_transactions()
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('verifySignedTransaction')
            ->once()
            ->andReturn([
                'ok' => true,
                'transaction' => [
                    'product_id' => 'com.negomaster.monthly',
                    'transaction_id' => '2000000777001',
                    'original_transaction_id' => '2000000777000',
                    'start_date' => now()->subDays(5),
                    'end_date' => now()->addDays(25),
                    'revocation_date' => now()->subDay(),
                    'environment' => 'sandbox',
                ],
                'raw_body' => '{}',
            ]);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $svc = app(UserSubscriptionsCls::class);
        $resp = $svc->CompletePayment(['signed_transaction' => 'revoked.jws.token']);

        $this->assertNotEquals(200, $resp['code']);
        $this->assertNull($this->quotaService->getActiveSubscription($user));
    }

    /** @test */
    public function it_does_not_misroute_free_plan_id_with_transaction_id_to_free_enrollment()
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $trial = Plans::where('plan_slug', 'free_trial')->first();

        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('getTransactionInfo')
            ->once()
            ->with('2000000666001')
            ->andReturn([
                'ok' => false,
                'message' => 'Apple transaction verification failed.',
                'transaction' => null,
            ]);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $svc = app(UserSubscriptionsCls::class);
        $resp = $svc->CompletePayment([
            'plan_id' => $trial->id,
            'transaction_id' => '2000000666001',
        ]);

        $this->assertNotEquals(200, $resp['code']);
        $this->assertNull($this->quotaService->getActiveSubscription($user));
    }

    /** @test */
    public function it_enforces_annual_requirement_for_storekit2_recharge_pack()
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('verifySignedTransaction')
            ->once()
            ->andReturn([
                'ok' => true,
                'transaction' => [
                    'product_id' => 'com.negomaster.singleanaysis',
                    'transaction_id' => '2000000555001',
                    'original_transaction_id' => '2000000555001',
                    'start_date' => now(),
                    'end_date' => null,
                    'revocation_date' => null,
                    'environment' => 'sandbox',
                ],
                'raw_body' => '{}',
            ]);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $svc = app(UserSubscriptionsCls::class);
        $resp = $svc->CompletePayment(['signed_transaction' => 'recharge.jws.token']);

        $this->assertEquals(403, $resp['code']);
        $this->assertEquals('RECHARGE_REQUIRES_ANNUAL', $resp['error_code']);
    }

    /** @test */
    public function it_keeps_legacy_receipt_id_fallback_working()
    {
        Config::set('services.apple_iap.password', 'test_secret');
        Config::set('services.apple_iap.sandbox_url', 'https://sandbox.itunes.apple.com/verifyReceipt');
        Config::set('app.env', 'testing');

        $txId = 'legacy_tx_' . uniqid();
        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        Http::fake([
            'sandbox.itunes.apple.com/verifyReceipt' => Http::response([
                'status' => 0,
                'latest_receipt_info' => [
                    [
                        'product_id' => 'com.negomaster.monthly',
                        'transaction_id' => $txId,
                        'original_transaction_id' => $txId,
                        'purchase_date_ms' => (string) (now()->subMinute()->timestamp * 1000),
                        'expires_date_ms' => (string) (now()->addMonth()->timestamp * 1000),
                    ],
                ],
            ], 200),
        ]);

        $svc = app(UserSubscriptionsCls::class);
        $resp = $svc->CompletePayment(['receipt_id' => 'legacy_receipt_base64']);

        $this->assertEquals(200, $resp['code']);
        $this->assertTrue($resp['data']['is_subscribed']);
    }

    /** @test */
    public function webhook_v2_rejects_missing_or_invalid_payload()
    {
        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('verifyAndDecodeNotificationV2')
            ->once()
            ->with('bad.payload')
            ->andReturn([
                'ok' => false,
                'message' => 'Invalid App Store Server Notification signature.',
                'notification' => null,
            ]);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $this->postJson('/api/webhooks/apple-notifications', [])
            ->assertStatus(400);

        $this->postJson('/api/webhooks/apple-notifications', ['signedPayload' => 'bad.payload'])
            ->assertStatus(403);
    }

    /** @test */
    public function webhook_v2_handles_test_renewal_expiration_and_refund()
    {
        $user = $this->makeUser();
        $monthly = Plans::where('plan_slug', 'pro_monthly')->first();
        $origTxId = '3000000111000';
        $initialTxId = '3000000111001';
        $renewTxId = '3000000111002';

        UserSubscriptions::create([
            'user_id' => $user->id,
            'plan_id' => $monthly->id,
            'transaction_id' => $initialTxId,
            'original_transaction_id' => $origTxId,
            'purchase_from' => '0',
            'environment' => 'sandbox',
            'subscription_start_date' => now()->subMonth(),
            'subscription_end_date' => now()->subMinute(),
            'analyses_quota' => 8,
            'questions_quota' => 42,
            'status' => 1,
            'payment_status' => 'completed',
        ]);

        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('verifyAndDecodeNotificationV2')
            ->andReturnUsing(function (string $payload) use ($origTxId, $initialTxId, $renewTxId) {
                return match ($payload) {
                    'test.jws' => [
                        'ok' => true,
                        'notification' => [
                            'notification_type' => ResponseBodyV2::NOTIFICATION_TYPE__TEST,
                            'subtype' => null,
                            'notification_uuid' => 'uuid-test',
                            'environment' => 'sandbox',
                            'transaction' => null,
                        ],
                    ],
                    'renew.jws' => [
                        'ok' => true,
                        'notification' => [
                            'notification_type' => ResponseBodyV2::NOTIFICATION_TYPE__DID_RENEW,
                            'subtype' => null,
                            'notification_uuid' => 'uuid-renew',
                            'environment' => 'sandbox',
                            'raw_body' => '{}',
                            'transaction' => [
                                'product_id' => 'com.negomaster.monthly',
                                'transaction_id' => $renewTxId,
                                'original_transaction_id' => $origTxId,
                                'start_date' => now(),
                                'end_date' => now()->addMonth(),
                                'revocation_date' => null,
                            ],
                        ],
                    ],
                    'refund.jws' => [
                        'ok' => true,
                        'notification' => [
                            'notification_type' => ResponseBodyV2::NOTIFICATION_TYPE__REFUND,
                            'subtype' => null,
                            'notification_uuid' => 'uuid-refund',
                            'environment' => 'sandbox',
                            'transaction' => [
                                'product_id' => 'com.negomaster.monthly',
                                'transaction_id' => $renewTxId,
                                'original_transaction_id' => $origTxId,
                                'revocation_date' => now(),
                            ],
                        ],
                    ],
                    'expired.jws' => [
                        'ok' => true,
                        'notification' => [
                            'notification_type' => ResponseBodyV2::NOTIFICATION_TYPE__EXPIRED,
                            'subtype' => 'VOLUNTARY',
                            'notification_uuid' => 'uuid-expired',
                            'environment' => 'sandbox',
                            'transaction' => [
                                'product_id' => 'com.negomaster.monthly',
                                'transaction_id' => $initialTxId,
                                'original_transaction_id' => $origTxId,
                            ],
                        ],
                    ],
                };
            });
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        // 1. TEST notification
        $this->postJson('/api/webhooks/apple-notifications', ['signedPayload' => 'test.jws'])
            ->assertStatus(200);

        // 2. DID_RENEW creates a new period (and second delivery is idempotent)
        $this->postJson('/api/webhooks/apple-notifications', ['signedPayload' => 'renew.jws'])
            ->assertStatus(200);
        $this->postJson('/api/webhooks/apple-notifications', ['signedPayload' => 'renew.jws'])
            ->assertStatus(200);

        $this->assertEquals(1, UserSubscriptions::where('transaction_id', $renewTxId)->count());

        // 3. REFUND deactivates that transaction and sets payment_status = refunded
        $this->postJson('/api/webhooks/apple-notifications', ['signedPayload' => 'refund.jws'])
            ->assertStatus(200);

        $refunded = UserSubscriptions::where('transaction_id', $renewTxId)->first();
        $this->assertEquals(0, $refunded->status);
        $this->assertEquals('refunded', $refunded->payment_status);

        // 4. EXPIRED deactivates remaining active subscription for original_transaction_id
        $this->postJson('/api/webhooks/apple-notifications', ['signedPayload' => 'expired.jws'])
            ->assertStatus(200);

        $this->assertEquals(0, UserSubscriptions::where('transaction_id', $initialTxId)->first()->status);
    }

    /** @test */
    public function it_deducts_credits_on_generate_plan_every_time_and_not_on_analyze_case()
    {
        Queue::fake();

        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $monthly = Plans::where('plan_slug', 'pro_monthly')->first();
        $sub = UserSubscriptions::create([
            'user_id' => $user->id,
            'plan_id' => $monthly->id,
            'subscription_start_date' => now()->subMinute(),
            'subscription_end_date' => now()->addMonth(),
            'analyses_quota' => 8,
            'analyses_used' => 0,
            'questions_quota' => 42,
            'questions_used' => 0,
            'status' => 1,
            'payment_status' => 'completed',
        ]);

        $clientCase = ClientCase::create([
            'user_id' => $user->id,
            'client_alias' => 'Acme',
            'case_reference' => 'CASE-' . uniqid(),
            'context_overview' => 'Negotiation overview',
            'ai_analysis' => ['summary' => 'Existing summary'],
        ]);

        $caseCls = app(ClientCaseCls::class);

        // AnalyzeCase must NOT deduct credits
        $analyzeResp = $caseCls->AnalyzeCase(['case_id' => $clientCase->id]);
        $this->assertEquals(200, $analyzeResp['code']);
        $sub->refresh();
        $this->assertEquals(0, $sub->analyses_used);
        Queue::assertPushed(AnalyzeCaseJob::class);

        // First GeneratePlan deducts 1 credit
        $planResp1 = $caseCls->GeneratePlan(['case_id' => $clientCase->id]);
        $this->assertEquals(200, $planResp1['code']);
        $sub->refresh();
        $this->assertEquals(1, $sub->analyses_used);
        $this->assertEquals(7, $planResp1['analyses_remaining']);

        // Second GeneratePlan on the SAME case deducts another credit
        $planResp2 = $caseCls->GeneratePlan(['case_id' => $clientCase->id]);
        $this->assertEquals(200, $planResp2['code']);
        $sub->refresh();
        $this->assertEquals(2, $sub->analyses_used);
        $this->assertEquals(6, $planResp2['analyses_remaining']);
        Queue::assertPushed(GeneratePlanJob::class, 2);
    }

    /** @test */
    public function it_cancels_free_plan_on_pro_upgrade_and_tracks_is_first_time_user()
    {
        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $svc = app(UserSubscriptionsCls::class);

        // Brand-new user is first-time and can see free plans
        $before = $svc->GetUserCurrentPlan([]);
        $this->assertEquals(200, $before['code']);
        $this->assertTrue($before['data']['is_first_time_user']);
        $this->assertTrue($before['plans']->contains(fn ($p) => $p->isFree()));

        // Activate free trial (30 days remaining)
        $trial = Plans::where('plan_slug', 'free_trial')->first();
        $trialResp = $svc->CompletePayment(['plan_id' => $trial->id]);
        $this->assertEquals(200, $trialResp['code']);
        $freeSub = UserSubscriptions::where('user_id', $user->id)->where('plan_id', $trial->id)->first();
        $this->assertEquals(1, $freeSub->status);

        // Upgrade to Pro Monthly (even with shorter Sandbox 5-minute end date!)
        $mockApple = Mockery::mock(AppleAppStoreService::class);
        $mockApple->shouldReceive('verifySignedTransaction')
            ->once()
            ->andReturn([
                'ok' => true,
                'transaction' => [
                    'product_id' => 'com.negomaster.monthly',
                    'transaction_id' => '2000000444001',
                    'original_transaction_id' => '2000000444000',
                    'start_date' => now()->subSeconds(5),
                    'end_date' => now()->addMinutes(5),
                    'revocation_date' => null,
                    'environment' => 'sandbox',
                ],
                'raw_body' => '{}',
            ]);
        $mockApple->shouldReceive('isConfiguredForServerApi')->andReturn(false);
        $this->app->instance(AppleAppStoreService::class, $mockApple);

        $svc = app(UserSubscriptionsCls::class);
        $upgrade = $svc->CompletePayment(['signed_transaction' => 'upgrade.jws.token']);
        $this->assertEquals(200, $upgrade['code']);

        // Free trial row MUST be cancelled immediately
        $freeSub->refresh();
        $this->assertEquals(0, $freeSub->status);

        // Current plan MUST return Pro Monthly (not the cancelled free trial!)
        $current = $svc->GetUserCurrentPlan([]);
        $this->assertEquals('pro_monthly', $current['data']['plan_slug']);
        $this->assertFalse($current['data']['is_first_time_user']);
        $this->assertFalse($current['plans']->contains(fn ($p) => $p->isFree()));

        // Direct Pro user also cannot claim free trial afterwards
        $user2 = $this->makeUser();
        $this->actingAs($user2, 'api');
        $monthly = Plans::where('plan_slug', 'pro_monthly')->first();
        UserSubscriptions::create([
            'user_id' => $user2->id,
            'plan_id' => $monthly->id,
            'subscription_start_date' => now()->subMinute(),
            'subscription_end_date' => now()->addMonth(),
            'analyses_quota' => 8,
            'questions_quota' => 42,
            'status' => 1,
            'payment_status' => 'completed',
        ]);

        $blockedFree = $svc->CompletePayment(['plan_id' => $trial->id]);
        $this->assertEquals(403, $blockedFree['code']);
        $this->assertEquals('TRIAL_ALREADY_USED', $blockedFree['error_code']);
    }
}
