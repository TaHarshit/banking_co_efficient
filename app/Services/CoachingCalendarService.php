<?php

namespace App\Services;

use App\Models\Coach;
use App\Models\CoachAvailability;
use App\Models\CoachingBooking;
use App\Models\CoachingHoliday;
use App\Models\CoachingRequest;
use App\Models\CoachingSession;
use App\Models\CoachLeave;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class CoachingCalendarService
{
    public const ROLLING_WINDOW_DAYS = 60;

    /**
     * Determine whether a given date is open for a coach before slot-level blocking.
     */
    public function isDayOpen(Coach $coach, Carbon $date): array
    {
        $dateString = $date->toDateString();
        $timezone = $coach->timezone ?: 'Europe/Zurich';

        $onLeave = CoachLeave::query()
            ->where('coach_id', $coach->id)
            ->whereDate('start_date', '<=', $dateString)
            ->whereDate('end_date', '>=', $dateString)
            ->exists();

        if ($onLeave) {
            return ['is_open' => false, 'reason' => 'leave'];
        }

        $override = CoachAvailability::query()
            ->where('coach_id', $coach->id)
            ->whereDate('date', $dateString)
            ->first();

        if ($override) {
            return [
                'is_open' => (bool) $override->is_open,
                'reason' => $override->is_open ? 'override_open' : 'override_closed',
                'start_time' => $override->custom_start_time ?: $coach->working_hours_start,
                'end_time' => $override->custom_end_time ?: $coach->working_hours_end,
                'blocked_slots' => $override->blocked_slots ?? [],
                'note' => $override->note,
            ];
        }

        $isHoliday = CoachingHoliday::query()
            ->whereDate('date', $dateString)
            ->exists();

        if ($isHoliday) {
            return ['is_open' => false, 'reason' => 'holiday'];
        }

        $localDate = $date->copy()->timezone($timezone);
        if ($localDate->isWeekend()) {
            return ['is_open' => false, 'reason' => 'weekend'];
        }

        return [
            'is_open' => true,
            'reason' => 'default_weekday',
            'start_time' => $coach->working_hours_start ?: '10:00',
            'end_time' => $coach->working_hours_end ?: '17:00',
        ];
    }

    /**
     * Generate all available (unblocked) time slots for a coach on a specific date.
     *
     * @return array<int, array{start: Carbon, end: Carbon, label: string}>
     */
    public function getAvailableSlotsForDate(Coach $coach, Carbon $date, ?int $durationMinutes = null): array
    {
        $dayState = $this->isDayOpen($coach, $date);
        if (! $dayState['is_open']) {
            return [];
        }

        $timezone = $coach->timezone ?: 'Europe/Zurich';
        $slotDuration = $durationMinutes ?? ($coach->slot_duration_minutes ?: 45);
        $buffer = $coach->buffer_minutes ?: 15;
        $step = $slotDuration + $buffer;
        $blockedSlotTimes = $dayState['blocked_slots'] ?? [];

        $windowStart = Carbon::parse($date->toDateString() . ' ' . ($dayState['start_time'] ?? '10:00'), $timezone);
        $windowEnd = Carbon::parse($date->toDateString() . ' ' . ($dayState['end_time'] ?? '17:00'), $timezone);

        $blockedIntervals = $this->getBlockedIntervalsForDate($coach, $date, $timezone);
        $slots = [];

        $cursor = $windowStart->copy();
        while ($cursor->copy()->addMinutes($slotDuration)->lte($windowEnd)) {
            $slotEnd = $cursor->copy()->addMinutes($slotDuration);
            $slotEndWithBuffer = $slotEnd->copy()->addMinutes($buffer);
            $slotTimeKey = $cursor->format('H:i');

            if ($cursor->isFuture()
                && ! in_array($slotTimeKey, $blockedSlotTimes, true)
                && ! $this->overlapsAny($cursor, $slotEndWithBuffer, $blockedIntervals)) {
                $slots[] = [
                    'start' => $cursor->copy(),
                    'end' => $slotEnd->copy(),
                    'label' => $slotTimeKey . '–' . $slotEnd->format('H:i'),
                ];
            }

            $cursor->addMinutes($step);
        }

        return $slots;
    }

    /**
     * Return all slots in a day's window with their detailed status for the Admin slot manager.
     *
     * @return array<int, array{time: string, label: string, status: string, detail: ?string}>
     */
    public function getDaySlotsDetailed(Coach $coach, Carbon $date): array
    {
        $dayState = $this->isDayOpen($coach, $date);
        if (! $dayState['is_open']) {
            return [];
        }

        $timezone = $coach->timezone ?: 'Europe/Zurich';
        $slotDuration = $coach->slot_duration_minutes ?: 45;
        $buffer = $coach->buffer_minutes ?: 15;
        $step = $slotDuration + $buffer;
        $blockedSlotTimes = $dayState['blocked_slots'] ?? [];

        $windowStart = Carbon::parse($date->toDateString() . ' ' . ($dayState['start_time'] ?? $coach->working_hours_start ?: '10:00'), $timezone);
        $windowEnd = Carbon::parse($date->toDateString() . ' ' . ($dayState['end_time'] ?? $coach->working_hours_end ?: '17:00'), $timezone);

        $dayStart = $date->copy()->timezone($timezone)->startOfDay();
        $dayEnd = $date->copy()->timezone($timezone)->endOfDay();

        $sessions = CoachingSession::query()
            ->where('coach_id', $coach->id)
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->whereBetween('starts_at', [$dayStart, $dayEnd])
            ->get();

        $bookings = CoachingBooking::query()
            ->with('user')
            ->where('coach_id', $coach->id)
            ->whereNull('coaching_session_id')
            ->where(function ($query): void {
                $query->where('booking_status', 'confirmed')
                    ->orWhere(function ($q): void {
                        $q->where('booking_status', 'held')
                            ->where('hold_expires_at', '>', now());
                    });
            })
            ->whereBetween('starts_at', [$dayStart, $dayEnd])
            ->get();

        $result = [];
        $cursor = $windowStart->copy();
        while ($cursor->copy()->addMinutes($slotDuration)->lte($windowEnd)) {
            $slotEnd = $cursor->copy()->addMinutes($slotDuration);
            $slotEndWithBuffer = $slotEnd->copy()->addMinutes($buffer);
            $timeKey = $cursor->format('H:i');

            $status = 'available';
            $detail = null;

            foreach ($sessions as $session) {
                $sStart = $session->starts_at->copy()->timezone($timezone);
                $sEnd = $sStart->copy()->addMinutes($session->duration_minutes + $buffer);
                if ($cursor->lt($sEnd) && $slotEndWithBuffer->gt($sStart)) {
                    $status = 'session';
                    $detail = $session->title;
                    break;
                }
            }

            if ($status === 'available') {
                foreach ($bookings as $booking) {
                    $bStart = $booking->starts_at->copy()->timezone($timezone);
                    $bEnd = $booking->ends_at->copy()->timezone($timezone)->addMinutes($buffer);
                    if ($cursor->lt($bEnd) && $slotEndWithBuffer->gt($bStart)) {
                        $status = $booking->booking_status === 'held' ? 'held' : 'booked';
                        $detail = trim(($booking->user?->name ?? '') . ' ' . ($booking->user?->surname ?? ''));
                        break;
                    }
                }
            }

            if ($status === 'available' && in_array($timeKey, $blockedSlotTimes, true)) {
                $status = 'blocked';
                $detail = 'Blocked by admin';
            }

            $result[] = [
                'time' => $timeKey,
                'label' => $timeKey . '–' . $slotEnd->format('H:i'),
                'status' => $status,
                'detail' => $detail,
            ];

            $cursor->addMinutes($step);
        }

        return $result;
    }

    /**
     * Build calendar grid data for a given year/month for the Admin Availability view.
     *
     * @return array{year: int, month: int, label: string, days: array<int, array<string, mixed>>}
     */
    public function getMonthCalendarData(Coach $coach, int $year, int $month): array
    {
        $timezone = $coach->timezone ?: 'Europe/Zurich';
        $firstOfMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone);
        $lastOfMonth = $firstOfMonth->copy()->endOfMonth();
        $today = Carbon::now($timezone)->startOfDay();
        $windowLimit = $today->copy()->addDays(self::ROLLING_WINDOW_DAYS);

        $sessionsByDate = CoachingSession::query()
            ->where('coach_id', $coach->id)
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->whereBetween('starts_at', [$firstOfMonth->copy()->startOfDay(), $lastOfMonth->copy()->endOfDay()])
            ->get()
            ->groupBy(fn (CoachingSession $s): string => $s->starts_at->copy()->timezone($timezone)->toDateString());

        $days = [];
        foreach (CarbonPeriod::create($firstOfMonth, $lastOfMonth) as $day) {
            $dateStr = $day->toDateString();
            $dayState = $this->isDayOpen($coach, $day);
            $fixedSessions = $sessionsByDate->get($dateStr, collect());
            $inWindow = $day->gte($today) && $day->lte($windowLimit);
            $slots = ($inWindow && $dayState['is_open']) ? $this->getAvailableSlotsForDate($coach, $day) : [];

            $days[] = [
                'date' => $dateStr,
                'day' => $day->day,
                'day_of_week' => $day->dayOfWeekIso, // 1 (Mon) .. 7 (Sun)
                'is_past' => $day->lt($today),
                'in_window' => $inWindow,
                'is_open' => $dayState['is_open'],
                'reason' => $dayState['reason'],
                'has_fixed_session' => $fixedSessions->isNotEmpty(),
                'fixed_sessions_count' => $fixedSessions->count(),
                'available_slots_count' => count($slots),
            ];
        }

        return [
            'year' => $year,
            'month' => $month,
            'label' => $firstOfMonth->format('F Y'),
            'leading_empty_cells' => $firstOfMonth->dayOfWeekIso - 1,
            'days' => $days,
        ];
    }

    /**
     * Compute the 4 KPI summary metrics for the next 60 days for a coach.
     *
     * @return array{open_days: int, bookable_slots: int, fixed_sessions: int, requests_waiting: int}
     */
    public function getKpiSummary(Coach $coach): array
    {
        $timezone = $coach->timezone ?: 'Europe/Zurich';
        $today = Carbon::now($timezone)->startOfDay();
        $windowEnd = $today->copy()->addDays(self::ROLLING_WINDOW_DAYS);

        $openDays = 0;
        $bookableSlots = 0;

        foreach (CarbonPeriod::create($today, $windowEnd) as $day) {
            $state = $this->isDayOpen($coach, $day);
            if ($state['is_open']) {
                $openDays++;
                $bookableSlots += count($this->getAvailableSlotsForDate($coach, $day));
            }
        }

        $fixedSessions = CoachingSession::query()
            ->where('coach_id', $coach->id)
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->whereBetween('starts_at', [$today, $windowEnd->copy()->endOfDay()])
            ->count();

        $requestsWaiting = CoachingRequest::query()
            ->whereIn('status', ['new', 'no_fit'])
            ->count();

        return [
            'open_days' => $openDays,
            'bookable_slots' => $bookableSlots,
            'fixed_sessions' => $fixedSessions,
            'requests_waiting' => $requestsWaiting,
        ];
    }

    /**
     * Propose matching open slots for a coaching request based on its preferred windows.
     *
     * @return array<int, array{coach_id: int, coach_name: string, starts_at: Carbon, label: string}>
     */
    public function proposeSlotsForRequest(CoachingRequest $request, ?Coach $preferredCoach = null, int $limit = 5): array
    {
        $coaches = $preferredCoach
            ? collect([$preferredCoach])
            : Coach::query()->where('is_active', true)->get();

        $proposals = [];
        $preferences = $request->preferred_slots ?? [];
        $today = Carbon::now('Europe/Zurich')->startOfDay();
        $windowEnd = $today->copy()->addDays(self::ROLLING_WINDOW_DAYS);

        foreach ($coaches as $coach) {
            foreach (CarbonPeriod::create($today, $windowEnd) as $day) {
                $slots = $this->getAvailableSlotsForDate($coach, $day, $request->duration_minutes ?: 45);
                foreach ($slots as $slot) {
                    if ($this->matchesPreferences($slot['start'], $preferences)) {
                        $proposals[] = [
                            'coach_id' => $coach->id,
                            'coach_name' => $coach->name,
                            'starts_at' => $slot['start'],
                            'label' => $slot['start']->format('D d M, H:i') . ' (' . $coach->name . ')',
                        ];

                        if (count($proposals) >= $limit) {
                            return $proposals;
                        }
                    }
                }
            }
        }

        return $proposals;
    }

    /**
     * Roll forward default weekday availability records up to 60 days ahead.
     */
    public function rollAvailabilityForward(): int
    {
        $created = 0;
        $coaches = Coach::query()->where('is_active', true)->get();

        foreach ($coaches as $coach) {
            $timezone = $coach->timezone ?: 'Europe/Zurich';
            $today = Carbon::now($timezone)->startOfDay();
            $windowEnd = $today->copy()->addDays(self::ROLLING_WINDOW_DAYS);

            foreach (CarbonPeriod::create($today, $windowEnd) as $day) {
                $dateStr = $day->toDateString();
                $exists = CoachAvailability::query()
                    ->where('coach_id', $coach->id)
                    ->whereDate('date', $dateStr)
                    ->exists();

                if (! $exists && ! $day->isWeekend()) {
                    $isHoliday = CoachingHoliday::query()->whereDate('date', $dateStr)->exists();
                    if (! $isHoliday) {
                        CoachAvailability::create([
                            'coach_id' => $coach->id,
                            'date' => $dateStr,
                            'is_open' => true,
                        ]);
                        $created++;
                    }
                }
            }
        }

        return $created;
    }

    /**
     * Generate RFC 5545 .ics content for a confirmed booking.
     */
    public function generateIcs(CoachingBooking $booking, string $title, ?string $meetingUrl = null): string
    {
        $startUtc = $booking->starts_at->copy()->utc()->format('Ymd\THis\Z');
        $endUtc = $booking->ends_at->copy()->utc()->format('Ymd\THis\Z');
        $nowUtc = now()->utc()->format('Ymd\THis\Z');
        $uid = 'coaching-booking-' . $booking->id . '@negomaster.ch';
        $location = $meetingUrl ?: 'Online Video (link sent 24h before)';

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//NegoMaster//Coaching Scheduling//EN',
            'BEGIN:VEVENT',
            "UID:{$uid}",
            "DTSTAMP:{$nowUtc}",
            "DTSTART:{$startUtc}",
            "DTEND:{$endUtc}",
            'SUMMARY:' . str_replace(["\r", "\n"], ' ', $title),
            'LOCATION:' . str_replace(["\r", "\n"], ' ', $location),
            'DESCRIPTION:' . str_replace(["\r", "\n"], ' ', "Coach: {$booking->coach->name}. Joining link: {$location}"),
            'END:VEVENT',
            'END:VCALENDAR',
        ]);
    }

    /**
     * @return Collection<int, array{start: Carbon, end: Carbon}>
     */
    protected function getBlockedIntervalsForDate(Coach $coach, Carbon $date, string $timezone): Collection
    {
        $dayStart = $date->copy()->timezone($timezone)->startOfDay();
        $dayEnd = $date->copy()->timezone($timezone)->endOfDay();
        $buffer = $coach->buffer_minutes ?: 15;

        $intervals = collect();

        $sessions = CoachingSession::query()
            ->where('coach_id', $coach->id)
            ->whereNotIn('status', ['cancelled', 'draft'])
            ->whereBetween('starts_at', [$dayStart, $dayEnd])
            ->get();

        foreach ($sessions as $session) {
            $start = $session->starts_at->copy()->timezone($timezone);
            $end = $start->copy()->addMinutes($session->duration_minutes + $buffer);
            $intervals->push(['start' => $start, 'end' => $end]);
        }

        $bookings = CoachingBooking::query()
            ->where('coach_id', $coach->id)
            ->whereNull('coaching_session_id')
            ->where(function ($query): void {
                $query->where('booking_status', 'confirmed')
                    ->orWhere(function ($q): void {
                        $q->where('booking_status', 'held')
                            ->where('hold_expires_at', '>', now());
                    });
            })
            ->whereBetween('starts_at', [$dayStart, $dayEnd])
            ->get();

        foreach ($bookings as $booking) {
            $start = $booking->starts_at->copy()->timezone($timezone);
            $end = $booking->ends_at->copy()->timezone($timezone)->addMinutes($buffer);
            $intervals->push(['start' => $start, 'end' => $end]);
        }

        return $intervals;
    }

    /**
     * @param  Collection<int, array{start: Carbon, end: Carbon}>  $intervals
     */
    protected function overlapsAny(Carbon $start, Carbon $end, Collection $intervals): bool
    {
        foreach ($intervals as $interval) {
            if ($start->lt($interval['end']) && $end->gt($interval['start'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array{date?: string, window?: string}>  $preferences
     */
    protected function matchesPreferences(Carbon $slotStart, array $preferences): bool
    {
        if (empty($preferences)) {
            return true;
        }

        foreach ($preferences as $pref) {
            if (($pref['window'] ?? null) === 'any') {
                return true;
            }

            $prefDate = $pref['date'] ?? null;
            if ($prefDate && $slotStart->toDateString() !== $prefDate) {
                continue;
            }

            $window = $pref['window'] ?? 'any';
            $hour = $slotStart->hour;
            if ($window === 'morning' && $hour < 13) {
                return true;
            }
            if ($window === 'afternoon' && $hour >= 13) {
                return true;
            }
            if ($window === 'any') {
                return true;
            }
        }

        return false;
    }
}

