<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coach;
use App\Models\CoachingSession;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CoachingSessionController extends Controller
{
    public function index(): View
    {
        $sessions = CoachingSession::query()
            ->with('coach')
            ->withCount([
                'activeBookings as taken_seats',
                'waitlistedBookings as waitlist_count',
            ])
            ->orderByDesc('starts_at')
            ->get();

        return view('admin.coaching.sessions.index', compact('sessions'));
    }

    public function create(): View
    {
        $coaches = Coach::query()->where('is_active', true)->orderBy('name')->get();
        $session = new CoachingSession([
            'type' => 'one_to_one',
            'is_paid' => true,
            'price_chf' => 60,
            'currency' => 'CHF',
            'capacity' => 8,
            'duration_minutes' => 60,
            'repeat_rule' => 'once',
            'visibility_rule' => 'all_members',
            'meeting_url_release_hours' => 24,
            'status' => 'draft',
        ]);

        return view('admin.coaching.sessions.form', compact('session', 'coaches'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateSession($request);
        $status = $request->input('action') === 'publish' ? 'published' : 'draft';

        $session = CoachingSession::create([
            ...$validated,
            'status' => $status,
            'created_by' => auth()->id(),
        ]);

        $this->createRecurringCopies($session);

        return redirect()
            ->route('admin.coaching.sessions.index')
            ->with('success', $status === 'published' ? 'Session saved and published.' : 'Session saved as draft.');
    }

    public function edit(int $id): View
    {
        $session = CoachingSession::findOrFail($id);
        $coaches = Coach::query()->where('is_active', true)->orderBy('name')->get();

        return view('admin.coaching.sessions.form', compact('session', 'coaches'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $session = CoachingSession::findOrFail($id);
        $validated = $this->validateSession($request);

        $status = $session->status;
        if ($request->input('action') === 'publish') {
            $status = 'published';
        } elseif ($request->input('action') === 'draft') {
            $status = 'draft';
        }

        $session->update([
            ...$validated,
            'status' => $status,
        ]);

        return redirect()
            ->route('admin.coaching.sessions.index')
            ->with('success', 'Session updated successfully.');
    }

    public function toggleVisibility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'exists:coaching_sessions,id'],
            'visible' => ['required', 'boolean'],
        ]);

        $session = CoachingSession::findOrFail($validated['id']);
        $session->update([
            'status' => $validated['visible'] ? 'published' : 'draft',
        ]);

        return response()->json(['success' => true, 'status' => $session->status]);
    }

    public function destroy(int $id): RedirectResponse
    {
        $session = CoachingSession::findOrFail($id);
        $session->delete();

        return redirect()
            ->route('admin.coaching.sessions.index')
            ->with('success', 'Session deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    protected function validateSession(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'type' => ['required', 'in:one_to_one,group,seminar'],
            'coach_id' => ['required', 'exists:coaches,id'],
            'is_paid' => ['required', 'boolean'],
            'price_chf' => ['nullable', 'numeric', 'min:0'],
            'capacity' => ['required', 'integer', 'min:1', 'max:1000'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'in:45,60,90'],
            'repeat_rule' => ['required', 'in:once,bi_monthly,quarterly'],
            'visibility_rule' => ['required', 'in:all_members,below_score_3_5'],
            'show_in_app_from' => ['nullable', 'date'],
            'registration_closes_at' => ['nullable', 'date'],
            'meeting_url' => ['nullable', 'url', 'max:512'],
        ]);

        $isPaid = (bool) $data['is_paid'];
        $data['price_chf'] = $isPaid ? (float) ($data['price_chf'] ?? 0) : 0;
        $data['currency'] = 'CHF';
        $data['max_assessment_score'] = $data['visibility_rule'] === 'below_score_3_5' ? 3.50 : null;
        $data['starts_at'] = Carbon::parse($data['starts_at'], 'Europe/Zurich')->utc();

        if (! empty($data['show_in_app_from'])) {
            $data['show_in_app_from'] = Carbon::parse($data['show_in_app_from'], 'Europe/Zurich')->utc();
        }

        if (! empty($data['registration_closes_at'])) {
            $data['registration_closes_at'] = Carbon::parse($data['registration_closes_at'], 'Europe/Zurich')->utc();
        }

        return $data;
    }

    protected function createRecurringCopies(CoachingSession $session): void
    {
        if ($session->repeat_rule === 'once') {
            return;
        }

        $monthsStep = $session->repeat_rule === 'bi_monthly' ? 2 : 3;
        $occurrences = $session->repeat_rule === 'bi_monthly' ? 2 : 3;

        for ($i = 1; $i <= $occurrences; $i++) {
            $clone = $session->replicate();
            $clone->starts_at = $session->starts_at->copy()->addMonths($monthsStep * $i);
            $clone->show_in_app_from = $session->show_in_app_from?->copy()->addMonths($monthsStep * $i);
            $clone->registration_closes_at = $session->registration_closes_at?->copy()->addMonths($monthsStep * $i);
            $clone->repeat_rule = 'once';
            $clone->save();
        }
    }
}

