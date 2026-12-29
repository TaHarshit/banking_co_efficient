<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CoachingRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $booking = $this->whenLoaded('booking');

        return [
            'id' => $this->id,
            'topic_id' => $this->topic_id,
            'topic_title' => $this->topic_title,
            'format' => $this->format,
            'preferred_slots' => $this->preferred_slots ?? [],
            'notes' => $this->notes,
            'status' => $this->status,
            'coach' => $this->whenLoaded('coach', fn () => $this->coach ? [
                'id' => $this->coach->id,
                'name' => $this->coach->name,
                'title' => $this->coach->title,
            ] : null),
            'proposed_starts_at_utc' => $this->proposed_starts_at?->copy()->utc()->toIso8601String(),
            'proposed_starts_at_cet' => $this->proposed_starts_at?->copy()->timezone('Europe/Zurich')->format('Y-m-d H:i'),
            'duration_minutes' => $this->duration_minutes,
            'is_paid' => (bool) $this->is_paid,
            'price_chf' => (float) $this->price_chf,
            'currency' => 'CHF',
            'timeline' => $this->buildTimeline(),
            'booking' => $booking ? new CoachingBookingResource($booking) : null,
            'created_at_utc' => $this->created_at?->copy()->utc()->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array{step: string, label: string, completed: bool, date: ?string}>
     */
    protected function buildTimeline(): array
    {
        $status = $this->status;
        $hasOffer = in_array($status, ['slot_offered', 'accepted_by_member', 'payment_pending', 'confirmed'], true);
        $hasAccepted = in_array($status, ['accepted_by_member', 'payment_pending', 'confirmed'], true);
        $isConfirmed = $status === 'confirmed';

        return [
            [
                'step' => 'requested',
                'label' => 'Requested',
                'completed' => true,
                'date' => $this->created_at?->format('d M'),
            ],
            [
                'step' => 'matched',
                'label' => 'Coach matched to availability',
                'completed' => $hasOffer,
                'date' => $this->responded_at?->format('d M'),
            ],
            [
                'step' => 'accepted',
                'label' => 'Slot accepted by you',
                'completed' => $hasAccepted,
                'date' => null,
            ],
            [
                'step' => 'paid',
                'label' => $this->is_paid && (float) $this->price_chf > 0 ? 'Paid on web · CHF ' . number_format((float) $this->price_chf, 0) : 'Free session',
                'completed' => $isConfirmed,
                'date' => null,
            ],
            [
                'step' => 'confirmed',
                'label' => 'Confirmed with video link',
                'completed' => $isConfirmed,
                'date' => null,
            ],
        ];
    }
}

