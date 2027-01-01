<?php

namespace Tests\Feature;

use App\Models\BankManager;
use App\Models\Business;
use App\Models\User;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TotpMfaTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_service_generates_and_verifies_codes(): void
    {
        $totp = new TotpService;
        $secret = $totp->generateSecret();

        $this->assertSame(32, strlen($secret));
        $uri = $totp->getOtpAuthUri('NegoMaster', 'admin@example.com', $secret);
        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString("secret={$secret}", $uri);

        $code = $totp->getCode($secret);
        $this->assertTrue($totp->verifyCode($secret, $code));
        $this->assertFalse($totp->verifyCode($secret, '000000'));
    }

    public function test_super_admin_must_setup_and_verify_totp_mfa(): void
    {
        $totp = new TotpService;
        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
        ]);

        // Redirected to MFA setup when not configured
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertRedirect(route('admin.mfa.setup'));

        // Visit setup page to generate pending secret in session
        $this->actingAs($admin)
            ->get(route('admin.mfa.setup'))
            ->assertOk();

        $pendingSecret = session('mfa_pending_secret_admin');
        $this->assertNotEmpty($pendingSecret);

        // Invalid code fails
        $this->actingAs($admin)
            ->post(route('admin.mfa.setup.confirm'), ['code' => '999999'])
            ->assertSessionHasErrors('code');

        // Valid code enables MFA and verifies session
        $validCode = $totp->getCode($pendingSecret);
        $this->actingAs($admin)
            ->post(route('admin.mfa.setup.confirm'), ['code' => $validCode])
            ->assertRedirect(route('dashboard'));

        $admin->refresh();
        $this->assertNotNull($admin->mfa_enabled_at);
        $this->assertSame($pendingSecret, $admin->mfa_secret);

        // New session without mfa_verified_admin must go to verify page
        $this->flushSession();
        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertRedirect(route('admin.mfa.verify'));

        $this->actingAs($admin)
            ->post(route('admin.mfa.verify.submit'), ['code' => $totp->getCode($pendingSecret)])
            ->assertRedirect(route('dashboard'));
    }

    public function test_bank_admin_must_setup_totp_mfa(): void
    {
        $totp = new TotpService;
        $business = Business::create([
            'name' => 'MFA Bank',
            'email' => 'mfabank@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'MFABK',
            'status' => 1,
        ]);

        $this->actingAs($business, 'business')
            ->withSession(['business_role' => 'admin'])
            ->get(route('business.dashboard'))
            ->assertRedirect(route('business.mfa.setup'));

        $this->actingAs($business, 'business')
            ->withSession(['business_role' => 'admin'])
            ->get(route('business.mfa.setup'))
            ->assertOk();

        $pendingSecret = session('mfa_pending_secret_business');
        $this->assertNotEmpty($pendingSecret);

        $this->actingAs($business, 'business')
            ->withSession(['business_role' => 'admin'])
            ->post(route('business.mfa.setup.confirm'), ['code' => $totp->getCode($pendingSecret)])
            ->assertRedirect(route('business.dashboard'));

        $business->refresh();
        $this->assertNotNull($business->mfa_enabled_at);
    }

    public function test_bank_manager_must_setup_and_verify_totp_mfa(): void
    {
        $totp = new TotpService;
        $business = Business::create([
            'name' => 'Manager MFA Bank',
            'email' => 'mgrbank@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'MGRBK',
            'status' => 1,
        ]);

        $manager = BankManager::create([
            'business_id' => $business->id,
            'name' => 'Manager MFA',
            'email' => 'mgr@example.com',
            'password' => Hash::make('ManagerPass123456!'),
            'status' => 1,
        ]);

        $managerSession = [
            'business_role' => 'manager',
            'manager_id' => $manager->id,
            'manager_name' => $manager->name,
            'manager_email' => $manager->email,
        ];

        $this->actingAs($business, 'business')
            ->withSession($managerSession)
            ->get(route('business.skill-assessment.exam-results'))
            ->assertRedirect(route('business.mfa.setup'));

        $this->actingAs($business, 'business')
            ->withSession($managerSession)
            ->get(route('business.mfa.setup'))
            ->assertOk();

        $pendingSecret = session('mfa_pending_secret_business');
        $this->assertNotEmpty($pendingSecret);

        $this->actingAs($business, 'business')
            ->withSession($managerSession)
            ->post(route('business.mfa.setup.confirm'), ['code' => $totp->getCode($pendingSecret)])
            ->assertRedirect(route('business.skill-assessment.exam-results'));

        $manager->refresh();
        $this->assertNotNull($manager->mfa_enabled_at);
        $this->assertNull($business->fresh()->mfa_enabled_at);
    }

    public function test_email_otp_backup_verifies_user_when_authenticator_is_unavailable(): void
    {
        Mail::fake();
        $totp = new TotpService;
        $secret = $totp->generateSecret();

        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
        ]);

        $sentOtp = null;
        $this->actingAs($admin)
            ->post(route('admin.mfa.email_otp'))
            ->assertSessionHas('mfa_status');

        Mail::assertSent(\App\Mail\DailyMail::class, function ($mail) use (&$sentOtp) {
            $sentOtp = $mail->data['otp'] ?? null;

            return ! empty($sentOtp) && strlen($sentOtp) === 6;
        });

        // Cooldown blocks immediate resend
        $this->actingAs($admin)
            ->post(route('admin.mfa.email_otp'))
            ->assertSessionHasErrors('code');

        // Valid email OTP verifies session
        $this->actingAs($admin)
            ->post(route('admin.mfa.verify.submit'), ['code' => $sentOtp])
            ->assertRedirect(route('dashboard'));

        $this->assertTrue(session('mfa_verified_admin'));
        $this->assertNull(session('mfa_email_otp_admin'));
    }

    public function test_user_can_reset_mfa_via_email_otp_and_admin_can_reset_mfa(): void
    {
        Mail::fake();
        $totp = new TotpService;
        $secret = $totp->generateSecret();

        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
        ]);

        // Self-service reset via Email OTP
        $sentOtp = null;
        $this->actingAs($admin)->post(route('admin.mfa.email_otp'));
        Mail::assertSent(\App\Mail\DailyMail::class, function ($mail) use (&$sentOtp) {
            $sentOtp = $mail->data['otp'] ?? null;

            return ! empty($sentOtp);
        });

        $this->actingAs($admin)
            ->post(route('admin.mfa.verify.submit'), [
                'code' => $sentOtp,
                'reset_mfa' => '1',
            ])
            ->assertRedirect(route('admin.mfa.setup'));

        $admin->refresh();
        $this->assertNull($admin->mfa_secret);
        $this->assertNull($admin->mfa_enabled_at);

        // Admin-initiated reset for a Bank Manager
        $business = Business::create([
            'name' => 'Reset MFA Bank',
            'email' => 'resetmfa@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'RSTMFA',
            'status' => 1,
        ]);

        $manager = BankManager::create([
            'business_id' => $business->id,
            'name' => 'Manager Reset',
            'email' => 'mgrreset@example.com',
            'password' => Hash::make('ManagerPass123456!'),
            'status' => 1,
            'mfa_secret' => $secret,
            'mfa_enabled_at' => now(),
        ]);

        $this->actingAs($business, 'business')
            ->withSession(['mfa_verified_business' => true, 'business_role' => 'admin'])
            ->post(route('business.managers.reset_mfa', ['id' => $manager->id]))
            ->assertRedirect(route('business.managers'));

        $manager->refresh();
        $this->assertNull($manager->mfa_secret);
        $this->assertNull($manager->mfa_enabled_at);
    }

    public function test_admin_and_business_can_skip_mfa_setup_when_not_enrolled(): void
    {
        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
            'mfa_secret' => null,
            'mfa_enabled_at' => null,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.mfa.setup'))
            ->assertOk()
            ->assertSee(route('admin.mfa.setup.skip'));

        $this->actingAs($admin)
            ->post(route('admin.mfa.setup.skip'))
            ->assertRedirect(route('dashboard'));

        $this->assertTrue(session('mfa_verified_admin'));
        $this->assertNull($admin->fresh()->mfa_enabled_at);

        $business = Business::create([
            'name' => 'Skip MFA Bank',
            'email' => 'skipmfa@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'SKPMFA',
            'status' => 1,
        ]);

        $this->actingAs($business, 'business')
            ->withSession(['business_role' => 'admin'])
            ->get(route('business.mfa.setup'))
            ->assertOk()
            ->assertSee(route('business.mfa.setup.skip'));

        $this->actingAs($business, 'business')
            ->withSession(['business_role' => 'admin'])
            ->post(route('business.mfa.setup.skip'))
            ->assertRedirect(route('business.dashboard'));

        $this->assertTrue(session('mfa_verified_business'));
        $this->assertNull($business->fresh()->mfa_enabled_at);
    }

    public function test_enrolled_user_cannot_bypass_mfa_via_skip(): void
    {
        $totp = app(TotpService::class);
        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
            'mfa_secret' => $totp->generateSecret(),
            'mfa_enabled_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.mfa.setup.skip'))
            ->assertRedirect(route('admin.mfa.verify'));

        $this->assertNull(session('mfa_verified_admin'));
    }
}
