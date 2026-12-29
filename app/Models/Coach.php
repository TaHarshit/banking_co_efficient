<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coach extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'email',
        'title',
        'timezone',
        'working_hours_start',
        'working_hours_end',
        'slot_duration_minutes',
        'buffer_minutes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'slot_duration_minutes' => 'integer',
            'buffer_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(CoachAvailability::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(CoachLeave::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(CoachingSession::class);
    }

    public function requests(): HasMany
    {
        return $this->hasMany(CoachingRequest::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(CoachingBooking::class);
    }
}

