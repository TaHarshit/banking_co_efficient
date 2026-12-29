<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CoachingSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $takenSeats = (int) ($this->taken_seats ?? $this->activeBookings()->sum('seat_count'));
        $capacity = (int) $this->capacity;
        $userBooking = $this->whenLoaded('bookings', function () use ($request) {
            return $this->bookings->firstWhere('user_id', $request->user()?->id);
        });

        $canRevealLink = $userBooking
            && $userBooking->booking_status === 'confirmed'
            && $this->starts_at
            && now()->diffInHours($this->starts_at, false) <= ($this->meeting_url_release_hours ?? 24);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'coach' => $this->whenLoaded('coach', fn () => [
                'id' => $this->coach->id,
                'name' => $this->coach->name,
                'title' => $this->coach->title,
            ]),
            'is_paid' => (bool) $this->is_paid,
            'is_free' => ! $this->is_paid || (float) $this->price_chf <= 0,
            'price_chf' => (float) $this->price_chf,
            'currency' => $this->currency ?? 'CHF',
            'capacity' => $capacity,
            'taken_seats' => $takenSeats,
            'seats_remaining' => max(0, $capacity - $takenSeats),
            'is_full' => $takenSeats >= $capacity,
            'starts_at_utc' => $this->starts_at?->copy()->utc()->toIso8601String(),
            'starts_at_cet' => $this->starts_at?->copy()->timezone('Europe/Zurich')->format('Y-m-d H:i'),
            'duration_minutes' => $this->duration_minutes,
            'registration_closes_at_utc' => $this->registration_closes_at?->copy()->utc()->toIso8601String(),
            'registration_open' => $this->registration_closes_at ? $this->registration_closes_at->isFuture() : true,
            'status' => $this->status,
            'meeting_url' => $canRevealLink ? $this->meeting_url : null,
            'my_booking' => $userBooking ? new CoachingBookingResource($userBooking) : null,
        ];
    }
}

