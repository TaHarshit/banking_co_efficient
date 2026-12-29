<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CoachingBooking extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'coaching_session_id',
        'coaching_request_id',
        'coach_id',
        'starts_at',
        'ends_at',
        'seat_count',
        'amount_chf',
        'payment_status',
        'booking_status',
        'hold_expires_at',
        'reminder_3d_sent_at',
        'reminder_24h_sent_at',
        'reminder_1h_sent_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'seat_count' => 'integer',
            'amount_chf' => 'decimal:2',
            'hold_expires_at' => 'datetime',
            'reminder_3d_sent_at' => 'datetime',
            'reminder_24h_sent_at' => 'datetime',
            'reminder_1h_sent_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(CoachingSession::class, 'coaching_session_id');
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(CoachingRequest::class, 'coaching_request_id');
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(Coach::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CoachingPayment::class);
    }

    public function isHoldActive(): bool
    {
        return $this->booking_status === 'held'
            && $this->hold_expires_at !== null
            && $this->hold_expires_at->isFuture();
    }
}

