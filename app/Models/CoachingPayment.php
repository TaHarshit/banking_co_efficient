<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CoachingPayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'coaching_booking_id',
        'user_id',
        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'amount_chf',
        'currency',
        'status',
        'checkout_url',
        'paid_at',
        'raw_payload',
    ];

    protected function casts(): array
    {
        return [
            'amount_chf' => 'decimal:2',
            'paid_at' => 'datetime',
            'raw_payload' => 'array',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(CoachingBooking::class, 'coaching_booking_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

