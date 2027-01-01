<?php

namespace Tests\Feature;

use App\Mail\ContactUsNotification;
use App\Models\Business;
use App\Models\ContactUs;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactUs213Test extends TestCase
{
    use RefreshDatabase;

    public function test_213_app_contact_goes_only_to_negomaster_never_to_bank(): void
    {
        Mail::fake();

        $bank = Business::create([
            'name' => 'Swiss Bank',
            'email' => 'admin@swissbank.example',
            'contact_email' => 'support@swissbank.example',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'SWISS213',
            'status' => 1,
        ]);

        $this->postJson('/api/contact_us', [
            'name' => 'Employee One',
            'email' => 'emp1@swissbank.example',
            'subject' => 'App Question',
            'message' => 'Need help with app',
            'business_id' => $bank->id,
        ])->assertOk();

        $this->assertDatabaseHas('contact_us', [
            'email' => 'emp1@swissbank.example',
            'business_id' => $bank->id,
            'sender_type' => 'user',
        ]);

        $supportEmail = config('mail.support_address', 'support@negomaster.ch');
        Mail::assertSent(ContactUsNotification::class, function ($mail) use ($supportEmail) {
            return $mail->hasTo($supportEmail);
        });
        Mail::assertNotSent(ContactUsNotification::class, function ($mail) {
            return $mail->hasTo('support@swissbank.example') || $mail->hasTo('admin@swissbank.example');
        });
    }

    public function test_213_business_panel_shows_form_and_own_messages_never_employee_messages(): void
    {
        Mail::fake();

        $bank = Business::create([
            'name' => 'Alpha Bank',
            'email' => 'alpha@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'ALPHA213',
            'status' => 1,
        ]);

        $employeeMsg = ContactUs::create([
            'business_id' => $bank->id,
            'sender_type' => 'user',
            'name' => 'Employee Secret',
            'email' => 'emp@alpha.example',
            'subject' => 'Employee Private Subject',
            'message' => 'Employee private body',
            'status' => 'pending',
        ]);

        $session = ['mfa_verified_business' => true, 'business_role' => 'admin'];

        // Business sends a message to NegoMaster
        $this->actingAs($bank, 'business')->withSession($session)
            ->post(route('business.contacts.send'), [
                'subject' => 'Bank Admin Inquiry',
                'message' => 'Hello NegoMaster team',
            ])
            ->assertRedirect(route('business.contacts'));

        $this->assertDatabaseHas('contact_us', [
            'business_id' => $bank->id,
            'sender_type' => 'bank_admin',
            'subject' => 'Bank Admin Inquiry',
        ]);

        // Business contacts page shows own message and NEVER employee's message
        $this->actingAs($bank, 'business')->withSession($session)
            ->get(route('business.contacts'))
            ->assertOk()
            ->assertSee('Bank Admin Inquiry')
            ->assertSee(__('messages.business_contact_notice'))
            ->assertDontSee('Employee Private Subject');

        // Business cannot view employee's message by ID
        $this->actingAs($bank, 'business')->withSession($session)
            ->get(route('business.contacts.view', $employeeMsg->id))
            ->assertRedirect(route('business.contacts'));
    }

    public function test_213_super_admin_sees_sender_type_and_organization_and_support_email_field_is_removed(): void
    {
        $admin = User::factory()->create(['user_type' => '1', 'status' => 'active']);
        $bank = Business::create([
            'name' => 'Org Bank',
            'email' => 'org@example.com',
            'password' => Hash::make('BankPass123456!'),
            'business_code' => 'ORG213',
            'status' => 1,
        ]);

        ContactUs::create([
            'business_id' => $bank->id,
            'sender_type' => 'user',
            'name' => 'App User',
            'email' => 'user@org.example',
            'subject' => 'User Msg',
            'message' => 'Hi',
            'status' => 'pending',
        ]);

        ContactUs::create([
            'business_id' => $bank->id,
            'sender_type' => 'bank_admin',
            'name' => 'Org Bank',
            'email' => 'org@example.com',
            'subject' => 'Bank Msg',
            'message' => 'Hi from bank',
            'status' => 'pending',
        ]);

        $this->actingAs($admin)->withSession(['mfa_verified_admin' => true])
            ->get(route('managecontacts'))
            ->assertOk()
            ->assertSee('Bank administrator')
            ->assertSee('User')
            ->assertSee('Org Bank');

        $this->assertStringNotContainsString('name="contact_email"', file_get_contents(resource_path('views/business/profile.blade.php')));
        $this->assertStringNotContainsString('name="contact_email"', file_get_contents(resource_path('views/businesses/addedit.blade.php')));
    }
}
