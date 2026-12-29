<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CoachingRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'topic_id',
        'topic_title',
        'format',
        'preferred_slots',
        'notes',
        'coach_id',
        'proposed_starts_at',
        'duration_minutes',
        'is_paid',
        'price_chf',
        'status',
        'admin_notes',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'preferred_slots' => 'array',
            'proposed_starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'is_paid' => 'boolean',
            'price_chf' => 'decimal:2',
            'responded_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(CoachingTopic::class, 'topic_id');
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(Coach::class);
    }

    public function booking(): HasOne
    {
        return $this->hasOne(CoachingBooking::class);
    }
}

