<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserSubscriptions extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'business_id',
        'user_name',
        'user_email',
        'plan_id',
        'parent_subscription_id',
        'receipt_id',
        'purchase_token',
        'transaction_id',
        'original_transaction_id',
        'purchase_from',
        'environment',
        'subscription_start_date',
        'subscription_end_date',
        'user_quota',
        'analyses_quota',
        'analyses_used',
        'questions_quota',
        'questions_used',
        'recharge_analyses_total',
        'recharge_analyses_used',
        'recharge_questions_total',
        'recharge_questions_used',
        'amount',
        'payment_status',
        'status',
        'notes',
        'raw_response',
    ];

    protected $casts = [
        'subscription_start_date' => 'datetime',
        'subscription_end_date' => 'datetime',
        'amount' => 'decimal:2',
        'user_quota' => 'integer',
        'analyses_quota' => 'integer',
        'analyses_used' => 'integer',
        'questions_quota' => 'integer',
        'questions_used' => 'integer',
        'recharge_analyses_total' => 'integer',
        'recharge_analyses_used' => 'integer',
        'recharge_questions_total' => 'integer',
        'recharge_questions_used' => 'integer',
        'status' => 'integer',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
        'raw_response',
    ];

    public function plan()
    {
        return $this->belongsTo(Plans::class, 'plan_id', 'id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id', 'id');
    }

    public function parentSubscription()
    {
        return $this->belongsTo(self::class, 'parent_subscription_id', 'id');
    }

    public function recharges()
    {
        return $this->hasMany(self::class, 'parent_subscription_id', 'id');
    }

    public function isActiveNow(): bool
    {
        return (int) $this->status === 1
            && $this->subscription_end_date !== null
            && now()->lte($this->subscription_end_date);
    }

    public function isAnnualPlan(): bool
    {
        $plan = $this->relationLoaded('plan') ? $this->plan : $this->plan()->first();

        return $plan ? $plan->isAnnual() : false;
    }

    public function getRemainingBaseAnalyses(): int
    {
        return max(0, (int) $this->analyses_quota - (int) $this->analyses_used);
    }

    public function getRemainingRechargeAnalyses(): int
    {
        return max(0, (int) $this->recharge_analyses_total - (int) $this->recharge_analyses_used);
    }

    public function getTotalRemainingAnalyses(): int
    {
        return $this->getRemainingBaseAnalyses() + $this->getRemainingRechargeAnalyses();
    }

    public function getRemainingBaseQuestions(): int
    {
        return max(0, (int) $this->questions_quota - (int) $this->questions_used);
    }

    public function getRemainingRechargeQuestions(): int
    {
        return max(0, (int) $this->recharge_questions_total - (int) $this->recharge_questions_used);
    }

    public function getTotalRemainingQuestions(): int
    {
        return $this->getRemainingBaseQuestions() + $this->getRemainingRechargeQuestions();
    }
}
