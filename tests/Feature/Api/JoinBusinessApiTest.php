<?php

namespace Tests\Feature\Api;

use App\Classes\Api\UserCls;
use App\Classes\Api\UserSubscriptionsCls;
use App\Models\Business;
use App\Models\Employee;
use App\Models\Plans;
use App\Models\User;
use App\Models\UserSubscriptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class JoinBusinessApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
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

    protected function makeActiveBusiness(array $overrides = []): Business
    {
        $plan = Plans::where('plan_slug', 'pro_annual')->first();

        return Business::create(array_merge([
            'name' => 'Acme Corp',
            'email' => 'acme_' . uniqid() . '@example.com',
            'status' => 1,
            'plan_id' => $plan->id,
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addYear(),
            'user_quota' => 5,
            'analyses_quota' => 100,
            'questions_quota' => 500,
        ], $overrides));
    }

    /** @test */
    public function it_requires_authentication_and_valid_business_code()
    {
        $this->postJson('/api/user/join-business', ['business_code' => 'BUS-123456'])
            ->assertStatus(401);

        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $userCls = app(UserCls::class);
        $missing = $userCls->JoinBusiness([]);
        $this->assertNotEquals(200, $missing['code']);

        $invalid = $userCls->JoinBusiness(['business_code' => 'BUS-NOPE']);
        $this->assertNotEquals(200, $invalid['code']);
    }

    /** @test */
    public function it_blocks_joining_business_with_expired_subscription()
    {
        $business = $this->makeActiveBusiness([
            'subscription_start_date' => now()->subYear(),
            'subscription_end_date' => now()->subDay(),
        ]);

        $user = $this->makeUser();
        $this->actingAs($user, 'api');

        $res = app(UserCls::class)->JoinBusiness(['business_code' => $business->business_code]);
        $this->assertEquals(403, $res['code']);
        $this->assertEquals('BUSINESS_SUBSCRIPTION_INACTIVE', $res['error_code']);
        $this->assertNull($user->fresh()->business_id);
    }

    /** @test */
    public function it_auto_approves_whitelisted_employee_and_cancels_free_trial()
    {
        $business = $this->makeActiveBusiness();
        $user = $this->makeUser(['email' => 'employee@acme.com']);

        Employee::create([
            'business_id' => $business->id,
            'name' => 'Whitelisted Employee',
            'email' => 'Employee@Acme.com',
        ]);

        // Give user an active free trial first
        $trial = Plans::where('plan_slug', 'free_trial')->first();
        $freeSub = UserSubscriptions::create([
            'user_id' => $user->id,
            'plan_id' => $trial->id,
            'purchase_from' => 'free',
            'subscription_start_date' => now()->subDay(),
            'subscription_end_date' => now()->addDays(29),
            'analyses_quota' => 3,
            'questions_quota' => 20,
            'status' => 1,
        ]);

        $this->actingAs($user, 'api');
        $res = app(UserCls::class)->JoinBusiness(['business_code' => $business->business_code]);

        $this->assertEquals(200, $res['code']);
        $this->assertFalse($res['data']['is_pending']);
        $this->assertFalse($res['data']['has_active_individual_subscription']);
        $this->assertEquals($business->id, $user->fresh()->business_id);
        $this->assertEquals('active', $user->fresh()->status);

        // Free trial row cancelled
        $this->assertEquals(0, $freeSub->fresh()->status);

        // Current plan endpoint immediately returns business pooled quotas
        $planRes = app(UserSubscriptionsCls::class)->GetUserCurrentPlan([]);
        $this->assertTrue($planRes['data']['is_business_user']);
        $this->assertEquals(100, $planRes['data']['analyses_quota']);
    }

    /** @test */
    public function it_sets_non_employee_to_pending_and_revokes_token_and_enforces_quota()
    {
        $business = $this->makeActiveBusiness(['user_quota' => 1]);

        // 1st non-employee joins -> pending, token revoked
        $user1 = $this->makeUser(['api_token' => 'secret_token_1']);
        $this->actingAs($user1, 'api');

        $res1 = app(UserCls::class)->JoinBusiness(['business_code' => $business->business_code]);
        $this->assertEquals(200, $res1['code']);
        $this->assertTrue($res1['data']['is_pending']);
        $this->assertEquals('pending', $user1->fresh()->status);
        $this->assertNull($user1->fresh()->api_token);

        // Fill the 1 seat with an active user, then 2nd non-employee should be blocked by full quota
        $user1->update(['status' => 'active']);
        $user2 = $this->makeUser();
        $this->actingAs($user2, 'api');

        $res2 = app(UserCls::class)->JoinBusiness(['business_code' => $business->business_code]);
        $this->assertNotEquals(200, $res2['code']);
        $this->assertNull($user2->fresh()->business_id);
    }

    /** @test */
    public function it_prevents_joining_a_second_business_when_already_in_one()
    {
        $biz1 = $this->makeActiveBusiness();
        $biz2 = $this->makeActiveBusiness();

        $user = $this->makeUser(['business_id' => $biz1->id]);
        $this->actingAs($user, 'api');

        $same = app(UserCls::class)->JoinBusiness(['business_code' => $biz1->business_code]);
        $this->assertEquals(200, $same['code']);

        $other = app(UserCls::class)->JoinBusiness(['business_code' => $biz2->business_code]);
        $this->assertNotEquals(200, $other['code']);
        $this->assertEquals($biz1->id, $user->fresh()->business_id);
    }
}

