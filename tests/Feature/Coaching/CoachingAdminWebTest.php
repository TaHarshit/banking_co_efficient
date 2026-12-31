<?php

namespace Tests\Feature\Coaching;

use App\Models\Coach;
use App\Models\CoachingBooking;
use App\Models\CoachingRequest;
use App\Models\CoachingSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CoachingAdminWebTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Coach $coach;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'user_type' => '1',
            'name' => 'Super',
            'surname' => 'Admin',
            'email' => 'superadmin@example.com',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);
        $this->admin->forceFill([
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
            'mfa_enabled_at' => now(),
        ])->save();

        $this->coach = Coach::create([
            'name' => 'Fabien S.',
            'email' => 'fabien@negomaster.ch',
            'timezone' => 'Europe/Zurich',
        ]);
    }

    protected function actingAsSuperAdmin()
    {
        return $this->actingAs($this->admin)
            ->withSession(['mfa_verified_admin' => true]);
    }

    public function test_admin_can_view_availability_and_toggle_day(): void
    {
        $response = $this->actingAsSuperAdmin()
            ->get(route('admin.coaching.availability'));

        $response->assertStatus(200);
        $response->assertSee('Availability: next two months');

        $targetDate = Carbon::parse('next monday', 'Europe/Zurich')->toDateString();

        $toggleResponse = $this->actingAsSuperAdmin()
            ->postJson(route('admin.coaching.availability.toggle'), [
                'coach_id' => $this->coach->id,
                'date' => $targetDate,
            ]);

        $toggleResponse->assertStatus(200)
            ->assertJson(['success' => true, 'is_open' => false]);

        $this->actingAsSuperAdmin()
            ->postJson(route('admin.coaching.availability.day_settings'), [
                'coach_id' => $this->coach->id,
                'date' => $targetDate,
                'is_open' => 1,
                'custom_start_time' => '10:00',
                'custom_end_time' => '13:00',
                'note' => 'Morning only',
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'is_open' => true]);

        $this->actingAsSuperAdmin()
            ->postJson(route('admin.coaching.availability.toggle_slot'), [
                'coach_id' => $this->coach->id,
                'date' => $targetDate,
                'slot_time' => '11:00',
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'is_blocked' => true]);
    }

    public function test_admin_can_create_and_publish_paid_session(): void
    {
        $response = $this->actingAsSuperAdmin()
            ->post(route('admin.coaching.sessions.store'), [
                'title' => 'Negotiating loan terms',
                'type' => 'group',
                'coach_id' => $this->coach->id,
                'is_paid' => 1,
                'price_chf' => 60,
                'capacity' => 8,
                'starts_at' => now()->addDays(10)->format('Y-m-d\TH:i'),
                'duration_minutes' => 60,
                'repeat_rule' => 'once',
                'visibility_rule' => 'all_members',
                'action' => 'publish',
            ]);

        $response->assertRedirect(route('admin.coaching.sessions.index'));
        $this->assertDatabaseHas('coaching_sessions', [
            'title' => 'Negotiating loan terms',
            'is_paid' => 1,
            'price_chf' => 60,
            'status' => 'published',
        ]);
    }

    public function test_admin_can_propose_slot_for_coaching_request_and_export_attendees(): void
    {
        $member = User::create([
            'user_type' => '2',
            'name' => 'Member',
            'surname' => 'One',
            'email' => 'member1@example.com',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);

        $coachingRequest = CoachingRequest::create([
            'user_id' => $member->id,
            'topic_title' => 'Handling fee objections',
            'format' => 'one_to_one',
            'preferred_slots' => [['date' => now()->addDays(5)->toDateString(), 'window' => 'morning']],
            'status' => 'new',
        ]);

        $proposeResponse = $this->actingAsSuperAdmin()
            ->post(route('admin.coaching.requests.propose', $coachingRequest->id), [
                'coach_id' => $this->coach->id,
                'proposed_starts_at' => now()->addDays(5)->setTime(10, 0)->format('Y-m-d\TH:i'),
                'duration_minutes' => 45,
                'is_paid' => 1,
                'price_chf' => 150,
            ]);

        $proposeResponse->assertRedirect(route('admin.coaching.requests.index'));
        $this->assertDatabaseHas('coaching_requests', [
            'id' => $coachingRequest->id,
            'status' => 'slot_offered',
            'price_chf' => 150,
        ]);

        $session = CoachingSession::create([
            'title' => 'Q1 review',
            'type' => 'seminar',
            'coach_id' => $this->coach->id,
            'is_paid' => false,
            'price_chf' => 0,
            'capacity' => 100,
            'starts_at' => now()->addDays(15),
            'duration_minutes' => 60,
            'status' => 'published',
        ]);

        CoachingBooking::create([
            'user_id' => $member->id,
            'coaching_session_id' => $session->id,
            'coach_id' => $this->coach->id,
            'starts_at' => $session->starts_at,
            'ends_at' => $session->starts_at->copy()->addMinutes(60),
            'seat_count' => 1,
            'amount_chf' => 0,
            'payment_status' => 'free',
            'booking_status' => 'confirmed',
        ]);

        $this->actingAsSuperAdmin()
            ->get(route('admin.coaching.attendees.index'))
            ->assertStatus(200)
            ->assertSee('Member One');

        $csvResponse = $this->actingAsSuperAdmin()
            ->get(route('admin.coaching.attendees.export_csv'));

        $csvResponse->assertStatus(200);
        $csvResponse->assertHeader('content-type', 'text/csv; charset=utf-8');
    }
}
