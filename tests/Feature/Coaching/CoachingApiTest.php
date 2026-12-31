<?php

namespace Tests\Feature\Coaching;

use App\Models\Coach;
use App\Models\CoachingRequest;
use App\Models\CoachingSession;
use App\Models\CoachingTopic;
use App\Models\SkillAssessmentExam;
use App\Models\SkillAssessmentExamTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoachingApiTest extends TestCase
{
    use RefreshDatabase;

    protected User $member;

    protected Coach $coach;

    protected array $headers = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = User::create([
            'user_type' => '2',
            'name' => 'Mobile',
            'surname' => 'Member',
            'email' => 'mobile@example.com',
            'password' => Hash::make('secret123'),
            'status' => 'active',
        ]);

        $this->coach = Coach::create([
            'name' => 'Fabien S.',
            'email' => 'fabien@negomaster.ch',
            'timezone' => 'Europe/Zurich',
            'working_hours_start' => '10:00',
            'working_hours_end' => '17:00',
            'slot_duration_minutes' => 45,
            'buffer_minutes' => 15,
            'is_active' => true,
        ]);

        $this->headers = [
            'api-key' => (string) config('enum.general.Apikey'),
            'platform' => 'IOS',
        ];

        Sanctum::actingAs($this->member, ['*'], 'api');
    }

    public function test_available_slots_returns_open_weekdays(): void
    {
        $response = $this->withHeaders($this->headers)
            ->getJson('/api/coaching/available-slots?days=10');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.coach.name', 'Fabien S.');

        $this->assertNotEmpty($response->json('data.days'));
    }

    public function test_member_can_request_only_one_to_one_coaching_and_accept_offered_slot(): void
    {
        $topic = CoachingTopic::create([
            'title' => 'Handling fee objections',
            'default_price_chf' => 150.00,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Reject group format on request
        $this->withHeaders($this->headers)
            ->postJson('/api/coaching/requests', [
                'topic_id' => $topic->id,
                'format' => 'group',
                'preferred_slots' => [['window' => 'any']],
            ])
            ->assertStatus(422);

        // Valid 1-to-1 request
        $createRes = $this->withHeaders($this->headers)
            ->postJson('/api/coaching/requests', [
                'topic_id' => $topic->id,
                'format' => 'one_to_one',
                'preferred_slots' => [['window' => 'any']],
                'notes' => 'Need help with fee objections.',
            ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.format', 'one_to_one');

        $requestId = $createRes->json('data.id');

        // Simulate Admin offering a paid slot
        $coachingRequest = CoachingRequest::findOrFail($requestId);
        $coachingRequest->update([
            'coach_id' => $this->coach->id,
            'proposed_starts_at' => now()->addDays(3)->setTime(10, 0),
            'is_paid' => true,
            'price_chf' => 150,
            'status' => 'slot_offered',
            'responded_at' => now(),
        ]);

        // Member accepts offered slot -> 15-min held booking
        $acceptRes = $this->withHeaders($this->headers)
            ->postJson("/api/coaching/requests/{$requestId}/accept");

        $acceptRes->assertStatus(200)
            ->assertJsonPath('data.requires_payment', true)
            ->assertJsonPath('data.booking.booking_status', 'held')
            ->assertJsonPath('data.booking.amount_chf', 150);
    }

    public function test_free_seminar_reservation_confirms_immediately_and_generates_ics(): void
    {
        $seminar = CoachingSession::create([
            'title' => 'Q1 review',
            'type' => 'seminar',
            'coach_id' => $this->coach->id,
            'is_paid' => false,
            'price_chf' => 0,
            'capacity' => 100,
            'starts_at' => now()->addHours(12),
            'duration_minutes' => 60,
            'visibility_rule' => 'all_members',
            'meeting_url' => 'https://meet.example.com/q1',
            'meeting_url_release_hours' => 24,
            'status' => 'published',
        ]);

        $reserveRes = $this->withHeaders($this->headers)
            ->postJson("/api/coaching/seminars/{$seminar->id}/reserve");

        $reserveRes->assertStatus(200)
            ->assertJsonPath('data.requires_payment', false)
            ->assertJsonPath('data.booking.booking_status', 'confirmed')
            ->assertJsonPath('data.booking.meeting_url', 'https://meet.example.com/q1');

        $bookingId = $reserveRes->json('data.booking.id');

        $icsRes = $this->withHeaders($this->headers)
            ->get("/api/coaching/bookings/{$bookingId}/calendar.ics");

        $icsRes->assertStatus(200);
        $this->assertStringContainsString('BEGIN:VCALENDAR', $icsRes->getContent());
        $this->assertStringContainsString('Q1 review', $icsRes->getContent());
    }

    public function test_visibility_gating_blocks_members_above_score_3_5(): void
    {
        $template = SkillAssessmentExamTemplate::create([
            'title' => 'Negotiation Test',
            'title_fr' => 'Test',
            'status' => 1,
        ]);

        SkillAssessmentExam::create([
            'user_id' => $this->member->id,
            'skill_assessment_exam_template_id' => $template->id,
            'total_score' => 90,
            'max_score' => 100,
            'percentage' => 90,
            'status' => 'evaluated',
            'completed_at' => now(),
        ]);

        $gatedSession = CoachingSession::create([
            'title' => 'Foundations Coaching',
            'type' => 'group',
            'coach_id' => $this->coach->id,
            'is_paid' => false,
            'price_chf' => 0,
            'capacity' => 8,
            'starts_at' => now()->addDays(5),
            'duration_minutes' => 60,
            'visibility_rule' => 'below_score_3_5',
            'max_assessment_score' => 3.50,
            'status' => 'published',
        ]);

        $this->withHeaders($this->headers)
            ->getJson("/api/coaching/seminars/{$gatedSession->id}")
            ->assertStatus(403);
    }
}
