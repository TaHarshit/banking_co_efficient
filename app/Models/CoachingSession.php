<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CoachingSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',
        'type',
        'coach_id',
        'is_paid',
        'price_chf',
        'currency',
        'capacity',
        'starts_at',
        'duration_minutes',
        'repeat_rule',
        'visibility_rule',
        'max_assessment_score',
        'show_in_app_from',
        'registration_closes_at',
        'meeting_url',
        'meeting_url_release_hours',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_paid' => 'boolean',
            'price_chf' => 'decimal:2',
            'capacity' => 'integer',
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'max_assessment_score' => 'decimal:2',
            'show_in_app_from' => 'datetime',
            'registration_closes_at' => 'datetime',
            'meeting_url_release_hours' => 'integer',
        ];
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(Coach::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(CoachingBooking::class);
    }

    public function activeBookings(): HasMany
    {
        return $this->hasMany(CoachingBooking::class)
            ->where(function ($query): void {
                $query->where('booking_status', 'confirmed')
                    ->orWhere(function ($q): void {
                        $q->where('booking_status', 'held')
                            ->where('hold_expires_at', '>', now());
                    });
            });
    }

    public function waitlistedBookings(): HasMany
    {
        return $this->hasMany(CoachingBooking::class)
            ->where('booking_status', 'waitlisted')
            ->orderBy('created_at');
    }
}

