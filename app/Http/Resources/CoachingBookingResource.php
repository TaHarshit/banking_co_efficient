<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CoachingBookingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $session = $this->whenLoaded('session');
        $coachingRequest = $this->whenLoaded('request');
        $title = $session?->title ?? $coachingRequest?->topic_title ?? '1-to-1 Coaching';

        $meetingUrl = null;
        if ($this->booking_status === 'confirmed' && $session && $session->meeting_url) {
            $releaseHours = $session->meeting_url_release_hours ?? 24;
            if ($this->starts_at && now()->diffInHours($this->starts_at, false) <= $releaseHours) {
                $meetingUrl = $session->meeting_url;
            }
        }

        $secondsRemaining = null;
        if ($this->booking_status === 'held' && $this->hold_expires_at && $this->hold_expires_at->isFuture()) {
            $secondsRemaining = now()->diffInSeconds($this->hold_expires_at);
        }

        return [
            'id' => $this->id,
            'title' => $title,
            'coaching_session_id' => $this->coaching_session_id,
            'coaching_request_id' => $this->coaching_request_id,
            'coach' => $this->whenLoaded('coach', fn () => [
                'id' => $this->coach->id,
                'name' => $this->coach->name,
                'title' => $this->coach->title,
            ]),
            'starts_at_utc' => $this->starts_at?->copy()->utc()->toIso8601String(),
            'starts_at_cet' => $this->starts_at?->copy()->timezone('Europe/Zurich')->format('Y-m-d H:i'),
            'ends_at_utc' => $this->ends_at?->copy()->utc()->toIso8601String(),
            'seat_count' => $this->seat_count,
            'amount_chf' => (float) $this->amount_chf,
            'currency' => 'CHF',
            'payment_status' => $this->payment_status,
            'booking_status' => $this->booking_status,
            'hold_expires_at_utc' => $this->hold_expires_at?->copy()->utc()->toIso8601String(),
            'seconds_remaining' => $secondsRemaining,
            'meeting_url' => $meetingUrl,
            'calendar_ics_url' => url('/api/coaching/bookings/' . $this->id . '/calendar.ics'),
        ];
    }
}

