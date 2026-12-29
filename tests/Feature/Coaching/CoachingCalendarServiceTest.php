<?php

namespace Tests\Feature\Coaching;

use App\Models\Coach;
use App\Models\CoachAvailability;
use App\Models\CoachingHoliday;
use App\Models\CoachingSession;
use App\Models\CoachLeave;
use App\Services\CoachingCalendarService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoachingCalendarServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_weekdays_are_open_by_default_and_weekends_or_holidays_are_closed(): void
    {
        $coach = Coach::create([
            'name' => 'Fabien S.',
            'timezone' => 'Europe/Zurich',
            'working_hours_start' => '10:00',
            'working_hours_end' => '17:00',
            'slot_duration_minutes' => 45,
            'buffer_minutes' => 15,
        ]);

        $service = app(CoachingCalendarService::class);

        $monday = Carbon::parse('next monday', 'Europe/Zurich');
        $saturday = $monday->copy()->addDays(5);
        $tuesday = $monday->copy()->addDay();

        CoachingHoliday::create([
            'date' => $tuesday->toDateString(),
            'name' => 'Bank Holiday',
        ]);

        $this->assertTrue($service->isDayOpen($coach, $monday)['is_open']);
        $this->assertFalse($service->isDayOpen($coach, $saturday)['is_open']);
        $this->assertFalse($service->isDayOpen($coach, $tuesday)['is_open']);
    }

    public function test_fixed_sessions_and_coach_leave_block_slots(): void
    {
        $coach = Coach::create([
            'name' => 'Krunal N.',
            'timezone' => 'Europe/Zurich',
            'working_hours_start' => '10:00',
            'working_hours_end' => '17:00',
            'slot_duration_minutes' => 45,
            'buffer_minutes' => 15,
        ]);

        $service = app(CoachingCalendarService::class);
        $monday = Carbon::parse('next monday', 'Europe/Zurich')->addWeek();

        // 10:00-17:00 with 45m + 15m = 7 slots (10:00, 11:00, 12:00, 13:00, 14:00, 15:00, 16:00)
        $slotsBefore = $service->getAvailableSlotsForDate($coach, $monday);
        $this->assertCount(7, $slotsBefore);

        // Add fixed session at 10:00 (60m) -> blocks 10:00 and 11:00 (due to 15m buffer)
        CoachingSession::create([
            'title' => 'Fixed 1-to-1',
            'type' => 'one_to_one',
            'coach_id' => $coach->id,
            'is_paid' => true,
            'price_chf' => 150,
            'capacity' => 1,
            'starts_at' => Carbon::parse($monday->toDateString() . ' 10:00', 'Europe/Zurich')->utc(),
            'duration_minutes' => 60,
            'status' => 'published',
        ]);

        $slotsAfterSession = $service->getAvailableSlotsForDate($coach, $monday);
        $this->assertCount(5, $slotsAfterSession);

        // Add leave covering that Monday -> 0 slots
        CoachLeave::create([
            'coach_id' => $coach->id,
            'start_date' => $monday->toDateString(),
            'end_date' => $monday->toDateString(),
            'reason' => 'Conference',
        ]);

        $this->assertCount(0, $service->getAvailableSlotsForDate($coach, $monday));
    }
}

