<?php

namespace Tests\Feature;

use App\Models\BankManager;
use App\Models\Business;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BusinessRememberMePrivilegeTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveBank(): Business
    {
        return Business::create([
            'name' => 'Zurich Capital Bank',
            'email' => 'admin@zurichbank.example',
            'password' => 'BankAdminPass123!',
            'business_code' => 'ZCB001',
            'status' => 1,
        ]);
    }

    private function createActiveManager(Business $bank): BankManager
    {
        return BankManager::create([
            'business_id' => $bank->id,
            'name' => 'Manager One',
            'email' => 'manager@zurichbank.example',
            'password' => Hash::make('ManagerPass123!'),
            'department' => 'Credit',
            'status' => 1,
        ]);
    }

    public function test_bank_manager_login_with_remember_me_sets_manager_recaller_and_never_grants_admin_rights(): void
    {
        $bank = $this->createActiveBank();
        $manager = $this->createActiveManager($bank);

        $response = $this->post('/login', [
            'email' => $manager->email,
            'password' => 'ManagerPass123!',
            'remember_me' => '1',
        ]);

        $response->assertRedirect(route('business.skill-assessment.exam-results'));
        $this->assertFalse(Auth::guard('business')->check());
        $this->assertTrue(Auth::guard('business_manager')->check());
        $this->assertSame($manager->id, Auth::guard('business_manager')->id());
        $this->assertSame('manager', session('business_role'));

        $this->assertNotNull($manager->fresh()->remember_token);
        $this->assertNull($bank->fresh()->remember_token);

        $managerRecaller = Auth::guard('business_manager')->getRecallerName();
        $cookie = $response->getCookie($managerRecaller, false);
        $this->assertNotNull($cookie);

        // Manager can complete MFA setup on their own BankManager model without touching Bank Admin's MFA
        $totp = new TotpService;
        $this->get(route('business.skill-assessment.exam-results'))
            ->assertRedirect(route('business.mfa.setup'));

        $this->get(route('business.mfa.setup'))->assertOk();
        $secret = session('mfa_pending_secret_business');
        $this->assertNotEmpty($secret);

        $this->post(route('business.mfa.setup.confirm'), ['code' => $totp->getCode($secret)])
            ->assertRedirect(route('business.skill-assessment.exam-results'));

        $this->assertNotNull($manager->fresh()->mfa_enabled_at);
        $this->assertNull($bank->fresh()->mfa_enabled_at);

        // Simulate expired session / new browser session with only the Remember Me cookie
        $this->flushSession();
        Auth::forgetGuards();

        $this->withUnencryptedCookie($managerRecaller, $cookie->getValue())
            ->get(route('business.skill-assessment.exam-results'))
            ->assertRedirect(route('business.mfa.verify'));

        $this->assertTrue(Auth::guard('business_manager')->check());
        $this->assertTrue(Auth::guard('business_manager')->viaRemember());
        $this->assertFalse(Auth::guard('business')->check());
        $this->assertSame('manager', session('business_role'));
        $this->assertSame($manager->id, session('manager_id'));

        // Even when restored via Remember Me, manager cannot access admin-only routes
        $this->withUnencryptedCookie($managerRecaller, $cookie->getValue())
            ->get(route('business.dashboard'))
            ->assertRedirect(route('business.mfa.verify'));

        // Verify MFA and confirm admin-only routes remain blocked
        $this->withUnencryptedCookie($managerRecaller, $cookie->getValue())
            ->post(route('business.mfa.verify.submit'), ['code' => $totp->getCode($secret)])
            ->assertRedirect(route('business.skill-assessment.exam-results'));

        $this->get(route('business.dashboard'))
            ->assertRedirect(route('business.skill-assessment.exam-results'));
        $this->get(route('business.employees'))
            ->assertRedirect(route('business.skill-assessment.exam-results'));
        $this->get(route('business.managers'))
            ->assertRedirect(route('business.skill-assessment.exam-results'));
        $this->getJson(route('business.employees'))
            ->assertStatus(403);
    }

    public function test_bank_admin_login_with_remember_me_succeeds_without_remember_token_column(): void
    {
        $bank = $this->createActiveBank();

        $response = $this->post('/login', [
            'email' => $bank->email,
            'password' => 'BankAdminPass123!',
            'remember_me' => '1',
        ]);

        $response->assertRedirect(route('business.dashboard'));
        $this->assertTrue(Auth::guard('business')->check());
        $this->assertFalse(Auth::guard('business_manager')->check());
        $this->assertSame('admin', session('business_role'));
    }

    public function test_unroled_business_guard_session_without_remember_cookie_is_rejected_fail_closed(): void
    {
        $bank = $this->createActiveBank();

        // Simulate a broken/partial session where business guard is set (not viaRemember) and business_role is null
        $this->actingAs($bank, 'business')
            ->withSession([
                'mfa_verified_business' => true,
                'business_role' => null,
            ])
            ->get(route('business.dashboard'))
            ->assertRedirect(route('business.login'));

        $this->assertFalse(Auth::guard('business')->check());

        // Also cannot reach MFA setup to enroll a device on the Bank Admin account
        $this->actingAs($bank, 'business')
            ->withSession(['business_role' => null])
            ->get(route('business.mfa.setup'))
            ->assertRedirect(route('business.login'));

        $this->assertFalse(Auth::guard('business')->check());
    }

    public function test_business_login_view_retains_remember_me_checkbox(): void
    {
        $this->get(route('business.login'))
            ->assertOk()
            ->assertSee('name="remember_me"', false);
    }

    public function test_super_admin_impersonation_sets_explicit_admin_role_and_works(): void
    {
        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
        ]);
        $bank = $this->createActiveBank();

        $this->actingAs($admin, 'web')
            ->withSession(['mfa_verified_admin' => true])
            ->post('/admin/business/login-as/'.$bank->id)
            ->assertRedirect(route('business.dashboard'));

        $this->assertTrue(Auth::guard('business')->check());
        $this->assertSame('admin', session('business_role'));

        $this->get(route('business.dashboard'))->assertOk();
    }
}
