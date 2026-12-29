<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreCoachingRequest;
use App\Http\Requests\Api\SuggestCoachingTimeRequest;
use App\Http\Resources\CoachingBookingResource;
use App\Http\Resources\CoachingRequestResource;
use App\Http\Resources\CoachingSessionResource;
use App\Models\Coach;
use App\Models\CoachingBooking;
use App\Models\CoachingRequest;
use App\Models\CoachingSession;
use App\Models\CoachingTopic;
use App\Services\CoachingBookingService;
use App\Services\CoachingCalendarService;
use App\Services\CoachingStripeService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CoachingController extends Controller
{
    public function __construct(
        protected CoachingCalendarService $calendarService,
        protected CoachingBookingService $bookingService,
        protected CoachingStripeService $stripeService
    ) {
    }

    /**
     * Screen 1: Coaching Home
     * GET /api/coaching/home
     */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();

        $upcomingBookings = CoachingBooking::query()
            ->with(['session', 'request', 'coach'])
            ->where('user_id', $user->id)
            ->where(function ($query): void {
                $query->where('booking_status', 'confirmed')
                    ->orWhere(function ($q): void {
                        $q->where('booking_status', 'held')
                            ->where('hold_expires_at', '>', now());
                    });
            })
            ->where('starts_at', '>', now()->subHour())
            ->orderBy('starts_at')
            ->get();

        $activeRequests = CoachingRequest::query()
            ->with(['coach', 'booking'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['new', 'slot_offered', 'accepted_by_member', 'payment_pending', 'no_fit'])
            ->orderByDesc('created_at')
            ->get();

        $seminars = CoachingSession::query()
            ->with(['coach', 'bookings' => fn ($q) => $q->where('user_id', $user->id)])
            ->withCount(['activeBookings as taken_seats'])
            ->whereIn('status', ['published', 'full'])
            ->where('starts_at', '>', now())
            ->where(function ($q): void {
                $q->whereNull('show_in_app_from')
                    ->orWhere('show_in_app_from', '<=', now());
            })
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (CoachingSession $s): bool => $this->bookingService->isSessionVisibleToUser($s, $user))
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'upcoming_bookings' => CoachingBookingResource::collection($upcomingBookings),
                'active_requests' => CoachingRequestResource::collection($activeRequests),
                'seminars' => CoachingSessionResource::collection($seminars),
            ],
        ]);
    }

    /**
     * Live Available Slots for 1-to-1 Coaching Request Picker
     * GET /api/coaching/available-slots
     */
    public function availableSlots(Request $request): JsonResponse
    {
        $coach = Coach::query()->where('is_active', true)->first();
        if (! $coach) {
            return response()->json([
                'success' => true,
                'data' => [
                    'coach' => null,
                    'timezone' => 'Europe/Zurich',
                    'slot_duration_minutes' => 45,
                    'days' => [],
                ],
            ]);
        }

        $timezone = $coach->timezone ?: 'Europe/Zurich';
        $today = Carbon::now($timezone)->startOfDay();
        $maxEnd = $today->copy()->addDays(CoachingCalendarService::ROLLING_WINDOW_DAYS);

        if ($request->filled('month')) {
            $monthStart = Carbon::parse($request->query('month') . '-01', $timezone)->startOfDay();
            $start = $monthStart->lt($today) ? $today->copy() : $monthStart;
            $end = $monthStart->copy()->endOfMonth()->gt($maxEnd) ? $maxEnd->copy() : $monthStart->copy()->endOfMonth();
        } else {
            $daysCount = min(60, max(1, (int) $request->query('days', 30)));
            $start = $today->copy();
            $end = $today->copy()->addDays($daysCount);
        }

        $days = [];
        if ($start->lte($end)) {
            foreach (CarbonPeriod::create($start, $end) as $day) {
                $slots = $this->calendarService->getAvailableSlotsForDate($coach, $day);
                if (count($slots) > 0) {
                    $days[] = [
                        'date' => $day->toDateString(),
                        'label' => $day->format('D, d M Y'),
                        'slots' => array_map(fn (array $s): array => [
                            'start_time' => $s['start']->format('H:i'),
                            'end_time' => $s['end']->format('H:i'),
                            'label' => $s['label'],
                            'starts_at_utc' => $s['start']->copy()->utc()->toIso8601String(),
                            'window' => $s['start']->hour < 13 ? 'morning' : 'afternoon',
                        ], $slots),
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'coach' => [
                    'id' => $coach->id,
                    'name' => $coach->name,
                    'title' => $coach->title,
                ],
                'timezone' => $timezone,
                'slot_duration_minutes' => $coach->slot_duration_minutes ?: 45,
                'days' => $days,
            ],
        ]);
    }

    /**
     * Screen 2: Request Coaching Options
     * GET /api/coaching/request-options
     */
    public function requestOptions(): JsonResponse
    {
        $topics = CoachingTopic::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'title', 'default_price_chf']);

        return response()->json([
            'success' => true,
            'data' => [
                'topics' => $topics,
                'allowed_formats' => [
                    ['key' => 'one_to_one', 'label' => '1-to-1 (video)'],
                ],
                'note' => 'Only 1-to-1 coaching can be requested. Admin confirms a slot within 2 working days.',
            ],
        ]);
    }

    /**
     * Screen 2: Submit 1-to-1 Coaching Request
     * POST /api/coaching/requests
     */
    public function storeRequest(StoreCoachingRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $topic = ! empty($validated['topic_id'])
            ? CoachingTopic::find($validated['topic_id'])
            : null;

        $topicTitle = $topic?->title ?? $validated['topic_title'];
        $defaultPrice = $topic?->default_price_chf ?? 150.00;
        $coach = Coach::query()->where('is_active', true)->first();

        $coachingRequest = CoachingRequest::create([
            'user_id' => $user->id,
            'topic_id' => $topic?->id,
            'topic_title' => $topicTitle,
            'format' => 'one_to_one',
            'preferred_slots' => $validated['preferred_slots'],
            'notes' => $validated['notes'] ?? null,
            'coach_id' => $coach?->id,
            'duration_minutes' => $coach?->slot_duration_minutes ?: 45,
            'is_paid' => (float) $defaultPrice > 0,
            'price_chf' => $defaultPrice,
            'status' => 'new',
        ]);

        $proposals = $this->calendarService->proposeSlotsForRequest($coachingRequest, $coach, 1);
        if (empty($proposals)) {
            $coachingRequest->update(['status' => 'no_fit']);
        }

        $coachingRequest->load(['coach', 'booking']);

        return response()->json([
            'success' => true,
            'message' => 'Coaching request submitted. We confirm a slot within 2 working days.',
            'data' => new CoachingRequestResource($coachingRequest),
        ], 201);
    }

    /**
     * Screen 3: View Request Status & 5-Step Timeline
     * GET /api/coaching/requests/{id}
     */
    public function showRequest(Request $request, int $id): JsonResponse
    {
        $coachingRequest = CoachingRequest::query()
            ->with(['coach', 'booking.coach'])
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $coachingRequest) {
            return response()->json(['success' => false, 'message' => 'Coaching request not found.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new CoachingRequestResource($coachingRequest),
        ]);
    }

    /**
     * Screen 3: Accept Offered Slot
     * POST /api/coaching/requests/{id}/accept
     */
    public function acceptSlot(Request $request, int $id): JsonResponse
    {
        $coachingRequest = CoachingRequest::query()
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $coachingRequest) {
            return response()->json(['success' => false, 'message' => 'Coaching request not found.'], 404);
        }

        if ($coachingRequest->status !== 'slot_offered') {
            return response()->json([
                'success' => false,
                'message' => 'No offered slot is awaiting acceptance for this request.',
            ], 409);
        }

        $booking = $this->bookingService->createBookingFromRequest($coachingRequest);
        $booking->load(['coach', 'request']);

        return response()->json([
            'success' => true,
            'message' => $booking->booking_status === 'confirmed'
                ? 'Free session confirmed immediately.'
                : 'Slot held for 15 minutes. Please complete payment on the web.',
            'data' => [
                'booking' => new CoachingBookingResource($booking),
                'requires_payment' => $booking->booking_status === 'held',
            ],
        ]);
    }

    /**
     * Screen 3: Suggest Another Time
     * POST /api/coaching/requests/{id}/suggest-time
     */
    public function suggestAnotherTime(SuggestCoachingTimeRequest $request, int $id): JsonResponse
    {
        $coachingRequest = CoachingRequest::query()
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $coachingRequest) {
            return response()->json(['success' => false, 'message' => 'Coaching request not found.'], 404);
        }

        if (in_array($coachingRequest->status, ['confirmed', 'declined', 'cancelled'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Cannot suggest another time for a ' . $coachingRequest->status . ' request.',
            ], 409);
        }

        $validated = $request->validated();
        $coachingRequest->update([
            'preferred_slots' => $validated['preferred_slots'],
            'notes' => $validated['notes'] ?? $coachingRequest->notes,
            'proposed_starts_at' => null,
            'status' => 'new',
        ]);

        $proposals = $this->calendarService->proposeSlotsForRequest($coachingRequest, $coachingRequest->coach, 1);
        if (empty($proposals)) {
            $coachingRequest->update(['status' => 'no_fit']);
        }

        $coachingRequest->load(['coach', 'booking']);

        return response()->json([
            'success' => true,
            'message' => 'Alternative times sent to the admin.',
            'data' => new CoachingRequestResource($coachingRequest),
        ]);
    }

    /**
     * Screen 4: Initiate External Stripe Web Checkout
     * POST /api/coaching/bookings/{id}/checkout
     */
    public function initCheckout(Request $request, int $id): JsonResponse
    {
        $booking = CoachingBooking::query()
            ->with(['session', 'request', 'coach'])
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $booking) {
            return response()->json(['success' => false, 'message' => 'Booking not found.'], 404);
        }

        if ($booking->booking_status === 'confirmed') {
            return response()->json([
                'success' => true,
                'message' => 'Booking is already confirmed.',
                'data' => ['booking' => new CoachingBookingResource($booking), 'checkout_url' => null],
            ]);
        }

        if (! $booking->isHoldActive()) {
            return response()->json([
                'success' => false,
                'message' => 'Your 15-minute hold has expired. Please reserve or accept again.',
            ], 409);
        }

        if (empty(config('services.stripe.secret'))) {
            return response()->json([
                'success' => false,
                'message' => 'Stripe checkout is not configured yet on this server.',
            ], 503);
        }

        $title = $booking->session?->title ?? $booking->request?->topic_title ?? 'NegoMaster Coaching';
        $payment = $this->stripeService->createCheckoutSession($booking, $request->user(), $title);

        return response()->json([
            'success' => true,
            'data' => [
                'checkout_url' => $payment->checkout_url,
                'hold_expires_at_utc' => $booking->hold_expires_at?->copy()->utc()->toIso8601String(),
                'amount_chf' => (float) $booking->amount_chf,
                'currency' => $payment->currency,
            ],
        ]);
    }

    /**
     * Screen 4: Poll Booking & Payment Status
     * GET /api/coaching/bookings/{id}/status
     */
    public function bookingStatus(Request $request, int $id): JsonResponse
    {
        $booking = CoachingBooking::query()
            ->with(['session', 'request', 'coach'])
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $booking) {
            return response()->json(['success' => false, 'message' => 'Booking not found.'], 404);
        }

        if ($booking->booking_status === 'held' && ! $booking->isHoldActive()) {
            $this->bookingService->expireStaleHolds();
            $booking->refresh();
        }

        return response()->json([
            'success' => true,
            'data' => new CoachingBookingResource($booking),
        ]);
    }

    /**
     * Cancel a Booking
     * POST /api/coaching/bookings/{id}/cancel
     */
    public function cancelBooking(Request $request, int $id): JsonResponse
    {
        $booking = CoachingBooking::query()
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $booking) {
            return response()->json(['success' => false, 'message' => 'Booking not found.'], 404);
        }

        if (in_array($booking->booking_status, ['cancelled', 'expired'], true)) {
            return response()->json(['success' => false, 'message' => 'Booking is already closed.'], 409);
        }

        $booking->update(['booking_status' => 'cancelled']);

        if ($booking->coaching_session_id) {
            $session = CoachingSession::find($booking->coaching_session_id);
            if ($session && $session->status === 'full') {
                $session->update(['status' => 'published']);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Booking cancelled.',
        ]);
    }

    /**
     * Screen 5: Seminar / Webinar Details
     * GET /api/coaching/seminars/{id}
     */
    public function showSeminar(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $session = CoachingSession::query()
            ->with(['coach', 'bookings' => fn ($q) => $q->where('user_id', $user->id)])
            ->withCount(['activeBookings as taken_seats'])
            ->whereIn('status', ['published', 'full'])
            ->find($id);

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'Session not found.'], 404);
        }

        if (! $this->bookingService->isSessionVisibleToUser($session, $user)) {
            return response()->json(['success' => false, 'message' => 'You do not have access to this session.'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => new CoachingSessionResource($session),
        ]);
    }

    /**
     * Screen 5: Reserve Seminar / Fixed Session Seat
     * POST /api/coaching/seminars/{id}/reserve
     */
    public function reserveSeminar(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $session = CoachingSession::query()
            ->whereIn('status', ['published', 'full'])
            ->find($id);

        if (! $session) {
            return response()->json(['success' => false, 'message' => 'Session not found.'], 404);
        }

        if (! $this->bookingService->isSessionVisibleToUser($session, $user)) {
            return response()->json(['success' => false, 'message' => 'You do not have access to this session.'], 403);
        }

        if ($session->registration_closes_at && $session->registration_closes_at->isPast()) {
            return response()->json(['success' => false, 'message' => 'Registration for this session is closed.'], 409);
        }

        $booking = $this->bookingService->reserveSessionSeat($session, $user);
        $booking->load(['session', 'coach']);

        $checkoutUrl = null;
        if ($booking->booking_status === 'held' && ! empty(config('services.stripe.secret'))) {
            $payment = $this->stripeService->createCheckoutSession($booking, $user, $session->title);
            $checkoutUrl = $payment->checkout_url;
        }

        return response()->json([
            'success' => true,
            'message' => match ($booking->booking_status) {
                'confirmed' => 'Seat reserved and confirmed.',
                'waitlisted' => 'Session is full. You have been added to the waitlist.',
                default => 'Seat held for 15 minutes. Complete payment on the web.',
            },
            'data' => [
                'booking' => new CoachingBookingResource($booking),
                'requires_payment' => $booking->booking_status === 'held',
                'checkout_url' => $checkoutUrl,
            ],
        ]);
    }

    /**
     * Screen 5: Download .ics Calendar Invite
     * GET /api/coaching/bookings/{id}/calendar.ics
     */
    public function downloadIcs(Request $request, int $id): Response|JsonResponse
    {
        $booking = CoachingBooking::query()
            ->with(['session', 'request', 'coach'])
            ->where('user_id', $request->user()->id)
            ->find($id);

        if (! $booking) {
            return response()->json(['success' => false, 'message' => 'Booking not found.'], 404);
        }

        $title = $booking->session?->title ?? $booking->request?->topic_title ?? 'NegoMaster Coaching';
        $meetingUrl = null;
        if ($booking->booking_status === 'confirmed' && $booking->session?->meeting_url) {
            $releaseHours = $booking->session->meeting_url_release_hours ?? 24;
            if (now()->diffInHours($booking->starts_at, false) <= $releaseHours) {
                $meetingUrl = $booking->session->meeting_url;
            }
        }

        $ics = $this->calendarService->generateIcs($booking, $title, $meetingUrl);

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="coaching-' . $booking->id . '.ics"',
        ]);
    }
}

