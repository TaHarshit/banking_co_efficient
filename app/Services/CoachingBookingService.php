<?php

namespace App\Services;

use App\Models\CoachingBooking;
use App\Models\CoachingRequest;
use App\Models\CoachingSession;
use App\Models\SkillAssessmentExam;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CoachingBookingService
{
    public function __construct(
        protected CoachingStripeService $stripeService
    ) {
    }

    /**
     * Check whether a user satisfies a session's visibility rule.
     */
    public function isSessionVisibleToUser(CoachingSession $session, User $user): bool
    {
        if ($session->visibility_rule === 'below_score_3_5') {
            $threshold = (float) ($session->max_assessment_score ?? 3.5);
            $latestExam = SkillAssessmentExam::query()
                ->where('user_id', $user->id)
                ->whereIn('status', ['completed', 'evaluated'])
                ->latest('completed_at')
                ->first();

            if (! $latestExam) {
                return false;
            }

            return (float) $latestExam->average_score_5 < $threshold;
        }

        return true;
    }

    /**
     * Reserve a seat in a fixed session or seminar (handles free, paid 15-min hold, and waitlist).
     */
    public function reserveSessionSeat(CoachingSession $session, User $user): CoachingBooking
    {
        return DB::transaction(function () use ($session, $user): CoachingBooking {
            /** @var CoachingSession $lockedSession */
            $lockedSession = CoachingSession::query()->lockForUpdate()->findOrFail($session->id);

            $existing = CoachingBooking::query()
                ->where('coaching_session_id', $lockedSession->id)
                ->where('user_id', $user->id)
                ->whereIn('booking_status', ['confirmed', 'held', 'waitlisted'])
                ->first();

            if ($existing) {
                if ($existing->booking_status === 'held' && ! $existing->isHoldActive()) {
                    $existing->update([
                        'booking_status' => 'expired',
                        'payment_status' => 'expired',
                    ]);
                } else {
                    return $existing;
                }
            }

            $takenSeats = CoachingBooking::query()
                ->where('coaching_session_id', $lockedSession->id)
                ->where(function ($query): void {
                    $query->where('booking_status', 'confirmed')
                        ->orWhere(function ($q): void {
                            $q->where('booking_status', 'held')
                                ->where('hold_expires_at', '>', now());
                        });
                })
                ->sum('seat_count');

            $isFull = $takenSeats >= $lockedSession->capacity;
            $isPaid = $lockedSession->is_paid && (float) $lockedSession->price_chf > 0;

            if ($isFull) {
                $lockedSession->update(['status' => 'full']);

                return CoachingBooking::create([
                    'user_id' => $user->id,
                    'coaching_session_id' => $lockedSession->id,
                    'coach_id' => $lockedSession->coach_id,
                    'starts_at' => $lockedSession->starts_at,
                    'ends_at' => $lockedSession->starts_at->copy()->addMinutes($lockedSession->duration_minutes),
                    'seat_count' => 1,
                    'amount_chf' => $lockedSession->price_chf,
                    'payment_status' => $isPaid ? 'pending' : 'free',
                    'booking_status' => 'waitlisted',
                ]);
            }

            return CoachingBooking::create([
                'user_id' => $user->id,
                'coaching_session_id' => $lockedSession->id,
                'coach_id' => $lockedSession->coach_id,
                'starts_at' => $lockedSession->starts_at,
                'ends_at' => $lockedSession->starts_at->copy()->addMinutes($lockedSession->duration_minutes),
                'seat_count' => 1,
                'amount_chf' => $isPaid ? $lockedSession->price_chf : 0,
                'payment_status' => $isPaid ? 'pending' : 'free',
                'booking_status' => $isPaid ? 'held' : 'confirmed',
                'hold_expires_at' => $isPaid ? now()->addMinutes(CoachingStripeService::HOLD_MINUTES) : null,
            ]);
        });
    }

    /**
     * Convert an accepted coaching request into a booking (confirmed if free, 15-min held if paid).
     */
    public function createBookingFromRequest(CoachingRequest $request): CoachingBooking
    {
        if (! $request->coach_id || ! $request->proposed_starts_at) {
            throw new RuntimeException('Cannot create booking without an assigned coach and proposed slot.');
        }

        return DB::transaction(function () use ($request): CoachingBooking {
            $isPaid = $request->is_paid && (float) $request->price_chf > 0;
            $duration = $request->duration_minutes ?: 45;

            $booking = CoachingBooking::create([
                'user_id' => $request->user_id,
                'coaching_request_id' => $request->id,
                'coach_id' => $request->coach_id,
                'starts_at' => $request->proposed_starts_at,
                'ends_at' => $request->proposed_starts_at->copy()->addMinutes($duration),
                'seat_count' => 1,
                'amount_chf' => $isPaid ? $request->price_chf : 0,
                'payment_status' => $isPaid ? 'pending' : 'free',
                'booking_status' => $isPaid ? 'held' : 'confirmed',
                'hold_expires_at' => $isPaid ? now()->addMinutes(CoachingStripeService::HOLD_MINUTES) : null,
            ]);

            $request->update([
                'status' => $isPaid ? 'payment_pending' : 'confirmed',
            ]);

            return $booking;
        });
    }

    /**
     * Release expired holds and promote the next waitlisted booking if any.
     */
    public function expireStaleHolds(): int
    {
        $expiredBookings = CoachingBooking::query()
            ->where('booking_status', 'held')
            ->where('hold_expires_at', '<', now())
            ->get();

        $count = 0;
        foreach ($expiredBookings as $booking) {
            DB::transaction(function () use ($booking, &$count): void {
                $booking->update([
                    'booking_status' => 'expired',
                    'payment_status' => 'expired',
                ]);

                if ($booking->coaching_request_id) {
                    CoachingRequest::query()
                        ->where('id', $booking->coaching_request_id)
                        ->where('status', 'payment_pending')
                        ->update(['status' => 'slot_offered']);
                }

                if ($booking->coaching_session_id) {
                    $session = CoachingSession::find($booking->coaching_session_id);
                    if ($session) {
                        $nextWaitlisted = $session->waitlistedBookings()->first();
                        if ($nextWaitlisted) {
                            $isPaid = $session->is_paid && (float) $session->price_chf > 0;
                            $nextWaitlisted->update([
                                'booking_status' => $isPaid ? 'held' : 'confirmed',
                                'payment_status' => $isPaid ? 'pending' : 'free',
                                'hold_expires_at' => $isPaid ? now()->addMinutes(CoachingStripeService::HOLD_MINUTES) : null,
                            ]);
                        } elseif ($session->status === 'full') {
                            $session->update(['status' => 'published']);
                        }
                    }
                }

                $count++;
            });
        }

        return $count;
    }
}

