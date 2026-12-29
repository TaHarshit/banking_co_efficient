<?php

namespace App\Http\Controllers\Admin;

use App\General\General;
use App\Http\Controllers\Controller;
use App\Models\Coach;
use App\Models\CoachingRequest;
use App\Services\CoachingCalendarService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CoachingRequestController extends Controller
{
    public function __construct(
        protected CoachingCalendarService $calendarService
    ) {
    }

    public function index(Request $request): View
    {
        $statusFilter = $request->query('status');

        $requests = CoachingRequest::query()
            ->with(['user', 'coach', 'topic'])
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
            ->orderByDesc('created_at')
            ->get()
            ->map(function (CoachingRequest $coachingRequest): CoachingRequest {
                $coachingRequest->setAttribute(
                    'suggested_slots',
                    $this->calendarService->proposeSlotsForRequest($coachingRequest, $coachingRequest->coach, 3)
                );

                return $coachingRequest;
            });

        $coaches = Coach::query()->where('is_active', true)->orderBy('name')->get();

        return view('admin.coaching.requests.index', compact('requests', 'coaches', 'statusFilter'));
    }

    public function proposeSlot(Request $request, int $id): RedirectResponse
    {
        $coachingRequest = CoachingRequest::with('user')->findOrFail($id);

        $validated = $request->validate([
            'coach_id' => ['required', 'exists:coaches,id'],
            'proposed_starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'in:45,60,90'],
            'is_paid' => ['required', 'boolean'],
            'price_chf' => ['nullable', 'numeric', 'min:0'],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $isPaid = (bool) $validated['is_paid'];
        $proposedAt = Carbon::parse($validated['proposed_starts_at'], 'Europe/Zurich')->utc();

        $coachingRequest->update([
            'coach_id' => $validated['coach_id'],
            'proposed_starts_at' => $proposedAt,
            'duration_minutes' => $validated['duration_minutes'],
            'is_paid' => $isPaid,
            'price_chf' => $isPaid ? (float) ($validated['price_chf'] ?? 150) : 0,
            'admin_notes' => $validated['admin_notes'] ?? null,
            'status' => 'slot_offered',
            'responded_at' => now(),
        ]);

        if ($coachingRequest->user) {
            try {
                General::sendNotificationV1(
                    $coachingRequest->user_id,
                    'Coaching Slot Offered',
                    'A slot has been offered for "' . $coachingRequest->topic_title . '" on ' . $proposedAt->copy()->timezone('Europe/Zurich')->format('d M Y, H:i'),
                    ['type' => 'coaching_slot_offered', 'coaching_request_id' => $coachingRequest->id]
                );
            } catch (\Throwable $e) {
                // Non-blocking push notification
            }
        }

        return redirect()
            ->route('admin.coaching.requests.index')
            ->with('success', 'Slot offered to member.');
    }

    public function decline(Request $request, int $id): RedirectResponse
    {
        $coachingRequest = CoachingRequest::findOrFail($id);

        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $coachingRequest->update([
            'status' => 'declined',
            'admin_notes' => $validated['admin_notes'] ?? null,
            'responded_at' => now(),
        ]);

        return redirect()
            ->route('admin.coaching.requests.index')
            ->with('success', 'Coaching request declined.');
    }
}

