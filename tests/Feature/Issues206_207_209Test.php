<?php

namespace Tests\Feature;

use App\Models\BankManager;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class Issues206_207_209Test extends TestCase
{
    use RefreshDatabase;

    public function test_206_daily_log_retention_is_30_days_and_purge_command_deletes_old_logs(): void
    {
        $this->assertEquals(30, config('logging.channels.daily.days'));

        $oldLog = storage_path('logs/test_expired_206.log');
        $newLog = storage_path('logs/test_recent_206.log');

        File::put($oldLog, 'old log');
        touch($oldLog, now()->subDays(31)->getTimestamp());

        File::put($newLog, 'new log');
        touch($newLog, now()->subDays(5)->getTimestamp());

        try {
            Artisan::call('logs:purge-expired');
            $this->assertFileDoesNotExist($oldLog);
            $this->assertFileExists($newLog);
        } finally {
            File::delete($oldLog);
            File::delete($newLog);
        }
    }

    public function test_207_hr_and_recruitment_wording_replaced_in_en_and_fr(): void
    {
        $this->assertSame('Training progress', __('messages.employees_performance', [], 'en'));
        $this->assertSame('Progression de la formation', __('messages.employees_performance', [], 'fr'));
        $this->assertSame('Search by participant name or email...', __('messages.search_candidate', [], 'en'));
        $this->assertSame('Rechercher par nom ou e-mail du participant...', __('messages.search_candidate', [], 'fr'));
    }

    public function test_209_super_admin_cannot_overwrite_user_password_and_can_send_reset_link(): void
    {
        Mail::fake();

        $admin = User::factory()->create([
            'user_type' => '1',
            'status' => 'active',
        ]);

        $originalHash = Hash::make('UserSecretPassword123!');
        $user = User::factory()->create([
            'user_type' => '2',
            'status' => 'active',
            'password' => $originalHash,
        ]);

        // Verify UserRepository::StoreUser with null password preserves existing password hash
        $repo = app(\App\Repositories\Admin\UserRepository::class);
        $repo->StoreUser(
            $user->name,
            $user->surname ?? 'Test',
            $user->email,
            null,
            $user->phone_no,
            'active',
            $user->id
        );

        $user->refresh();
        $this->assertTrue(Hash::check('UserSecretPassword123!', $user->password));

        // Verify Super Admin StoreUser ignores any submitted password field
        $controllerSource = file_get_contents(app_path('Http/Controllers/Admin/UserController.php'));
        $this->assertStringNotContainsString('$request->password', $controllerSource);

        $this->actingAs($admin)
            ->withSession(['mfa_verified_admin' => true])
            ->post(route('admin.users.send_reset_link', ['id' => $user->id]))
            ->assertRedirect(route('updateuser', ['id' => $user->id]));

        Mail::assertSent(\App\Mail\UserForgotPasswordMail::class);
    }

    public function test_209_business_manager_uses_invitation_link_and_requires_12_char_password(): void
    {
        Mail::fake();

        $business = Business::create([
            'name' => 'Test Bank 209',
            'email' => 'bank209@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'TB209',
            'status' => 1,
        ]);

        $this->actingAs($business, 'business')
            ->withSession(['mfa_verified_business' => true, 'business_role' => 'admin'])
            ->post(route('business.managers.store'), [
                'name' => 'Manager 209',
                'email' => 'manager209@example.com',
            ])
            ->assertRedirect(route('business.managers'));

        $manager = BankManager::where('email', 'manager209@example.com')->firstOrFail();
        $this->assertNotNull($manager->password_setup_token);
        Mail::assertSent(\App\Mail\UserForgotPasswordMail::class);

        $token = $manager->generatePasswordSetupToken();

        // Reject < 12 chars
        $this->post(route('business.manager.password.setup.submit'), [
            'token' => $token,
            'password' => 'Short123!',
            'password_confirmation' => 'Short123!',
        ])->assertSessionHasErrors('password');

        // Accept >= 12 chars
        $this->post(route('business.manager.password.setup.submit'), [
            'token' => $token,
            'password' => 'ValidLongPassword123!',
            'password_confirmation' => 'ValidLongPassword123!',
        ])->assertRedirect(route('business.login'));

        $manager->refresh();
        $this->assertNull($manager->password_setup_token);
        $this->assertTrue(Hash::check('ValidLongPassword123!', $manager->password));
    }
}
