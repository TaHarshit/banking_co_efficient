<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiJob extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'case_id',
        'client_id',
        'job_type',
        'status',
        'attempts',
        'quota_source',
        'quota_subscription_id',
        'quota_business_id',
        'quota_refunded_at',
        'result',
        'error_message',
    ];

    protected $casts = [
        'result' => 'array',
        'quota_refunded_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function clientCase()
    {
        return $this->belongsTo(ClientCase::class, 'case_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
