<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coach;
use App\Models\CoachAvailability;
use App\Models\CoachingHoliday;
use App\Models\CoachLeave;
use App\Services\CoachingCalendarService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CoachingAvailabilityController extends Controller
{
    public function __construct(
        protected CoachingCalendarService $calendarService
    ) {
    }

    public function index(Request $request): View
    {
        $coaches = Coach::query()->where('is_active', true)->orderBy('name')->get();
        $selectedCoach = $coaches->firstWhere('id', (int) $request->query('coach_id')) ?? $coaches->first();

        $timezone = $selectedCoach?->timezone ?: 'Europe/Zurich';
        $baseMonth = $request->filled('month')
            ? Carbon::parse($request->query('month') . '-01', $timezone)
            : Carbon::now($timezone)->startOfMonth();

        $nextMonth = $baseMonth->copy()->addMonth();

        $calendars = [];
        $kpis = ['open_days' => 0, 'bookable_slots' => 0, 'fixed_sessions' => 0, 'requests_waiting' => 0];
        $leaves = collect();

        if ($selectedCoach) {
            $calendars = [
                $this->calendarService->getMonthCalendarData($selectedCoach, $baseMonth->year, $baseMonth->month),
                $this->calendarService->getMonthCalendarData($selectedCoach, $nextMonth->year, $nextMonth->month),
            ];
            $kpis = $this->calendarService->getKpiSummary($selectedCoach);
            $leaves = CoachLeave::query()
                ->where('coach_id', $selectedCoach->id)
                ->whereDate('end_date', '>=', now()->toDateString())
                ->orderBy('start_date')
                ->get();
        }

        $holidays = CoachingHoliday::query()
            ->whereDate('date', '>=', now()->toDateString())
            ->orderBy('date')
            ->get();

        return view('admin.coaching.availability', compact(
            'coaches',
            'selectedCoach',
            'calendars',
            'kpis',
            'leaves',
            'holidays',
            'baseMonth'
        ));
    }

    public function toggleDay(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'date' => ['required', 'date'],
        ]);

        $coach = Coach::findOrFail($validated['coach_id']);
        $date = Carbon::parse($validated['date'], $coach->timezone ?: 'Europe/Zurich');

        $current = $this->calendarService->isDayOpen($coach, $date);
        $newState = ! $current['is_open'];

        $dateString = $date->toDateString();

        $availability = CoachAvailability::query()
            ->where('coach_id', $coach->id)
            ->whereDate('date', $dateString)
            ->first() ?? new CoachAvailability([
                'coach_id' => $coach->id,
                'date' => $dateString,
            ]);

        $availability->fill([
            'is_open' => $newState,
            'updated_by' => auth()->id(),
        ])->save();

        $kpis = $this->calendarService->getKpiSummary($coach);

        return response()->json([
            'success' => true,
            'date' => $date->toDateString(),
            'is_open' => $newState,
            'kpis' => $kpis,
        ]);
    }

    public function getDayDetails(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'date' => ['required', 'date'],
        ]);

        $coach = Coach::findOrFail($validated['coach_id']);
        $date = Carbon::parse($validated['date'], $coach->timezone ?: 'Europe/Zurich');
        $dayState = $this->calendarService->isDayOpen($coach, $date);
        $slots = $this->calendarService->getDaySlotsDetailed($coach, $date);

        return response()->json([
            'success' => true,
            'date' => $date->toDateString(),
            'formatted_date' => $date->format('D, d M Y'),
            'is_open' => $dayState['is_open'],
            'reason' => $dayState['reason'],
            'start_time' => $dayState['start_time'] ?? $coach->working_hours_start,
            'end_time' => $dayState['end_time'] ?? $coach->working_hours_end,
            'note' => $dayState['note'] ?? '',
            'slots' => $slots,
        ]);
    }

    public function updateDaySettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'date' => ['required', 'date'],
            'is_open' => ['required', 'boolean'],
            'custom_start_time' => ['nullable', 'date_format:H:i'],
            'custom_end_time' => ['nullable', 'date_format:H:i'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $coach = Coach::findOrFail($validated['coach_id']);
        $date = Carbon::parse($validated['date'], $coach->timezone ?: 'Europe/Zurich');

        $dateString = $date->toDateString();

        $availability = CoachAvailability::query()
            ->where('coach_id', $coach->id)
            ->whereDate('date', $dateString)
            ->first() ?? new CoachAvailability([
                'coach_id' => $coach->id,
                'date' => $dateString,
            ]);

        $availability->fill([
            'is_open' => (bool) $validated['is_open'],
            'custom_start_time' => $validated['custom_start_time'] ?: null,
            'custom_end_time' => $validated['custom_end_time'] ?: null,
            'note' => $validated['note'] ?? null,
            'updated_by' => auth()->id(),
        ])->save();

        return response()->json([
            'success' => true,
            'slots' => $this->calendarService->getDaySlotsDetailed($coach, $date),
            'available_count' => count($this->calendarService->getAvailableSlotsForDate($coach, $date)),
            'is_open' => (bool) $validated['is_open'],
            'kpis' => $this->calendarService->getKpiSummary($coach),
        ]);
    }

    public function toggleSlot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'date' => ['required', 'date'],
            'slot_time' => ['required', 'date_format:H:i'],
        ]);

        $coach = Coach::findOrFail($validated['coach_id']);
        $date = Carbon::parse($validated['date'], $coach->timezone ?: 'Europe/Zurich');
        $dayState = $this->calendarService->isDayOpen($coach, $date);

        $dateString = $date->toDateString();

        $availability = CoachAvailability::query()
            ->where('coach_id', $coach->id)
            ->whereDate('date', $dateString)
            ->first() ?? new CoachAvailability([
                'coach_id' => $coach->id,
                'date' => $dateString,
            ]);

        if (! $availability->exists) {
            $availability->is_open = $dayState['is_open'];
        }

        $blocked = $availability->blocked_slots ?? [];
        $slotTime = $validated['slot_time'];

        if (in_array($slotTime, $blocked, true)) {
            $blocked = array_values(array_diff($blocked, [$slotTime]));
            $isBlocked = false;
        } else {
            $blocked[] = $slotTime;
            $blocked = array_values(array_unique($blocked));
            $isBlocked = true;
        }

        $availability->blocked_slots = $blocked;
        $availability->updated_by = auth()->id();
        $availability->save();

        return response()->json([
            'success' => true,
            'is_blocked' => $isBlocked,
            'slots' => $this->calendarService->getDaySlotsDetailed($coach, $date),
            'available_count' => count($this->calendarService->getAvailableSlotsForDate($coach, $date)),
            'kpis' => $this->calendarService->getKpiSummary($coach),
        ]);
    }

    public function updateScheduleConfig(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'working_hours_start' => ['required', 'date_format:H:i'],
            'working_hours_end' => ['required', 'date_format:H:i', 'after:working_hours_start'],
            'slot_duration_minutes' => ['required', 'integer', 'min:15', 'max:180'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:60'],
        ]);

        $coach = Coach::findOrFail($validated['coach_id']);
        $coach->update($validated);

        return redirect()
            ->route('admin.coaching.availability', ['coach_id' => $coach->id])
            ->with('success', 'Coach schedule rules updated.');
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        CoachLeave::create([
            ...$validated,
            'created_by' => auth()->id(),
        ]);

        return redirect()
            ->route('admin.coaching.availability', ['coach_id' => $validated['coach_id']])
            ->with('success', 'Coach leave added and slots blocked.');
    }

    public function deleteLeave(int $id): RedirectResponse
    {
        $leave = CoachLeave::findOrFail($id);
        $coachId = $leave->coach_id;
        $leave->delete();

        return redirect()
            ->route('admin.coaching.availability', ['coach_id' => $coachId])
            ->with('success', 'Coach leave removed.');
    }

    public function storeHoliday(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'date' => ['required', 'date', 'unique:coaching_holidays,date'],
            'name' => ['required', 'string', 'max:255'],
        ]);

        CoachingHoliday::create($validated);

        return redirect()->back()->with('success', 'Holiday added.');
    }
}

