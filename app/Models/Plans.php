<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plans extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'plan_slug',
        'name',
        'description',
        'price',
        'currency',
        'validity',
        'validity_type',
        'analyses_quota',
        'questions_quota',
        'is_recharge',
        'type',
        'user_quota',
        'ios_product_id',
        'android_product_id',
        'status',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'validity' => 'integer',
        'analyses_quota' => 'integer',
        'questions_quota' => 'integer',
        'is_recharge' => 'boolean',
        'type' => 'integer',
        'user_quota' => 'integer',
        'status' => 'integer',
    ];

    protected $hidden = [
        'created_at',
        'updated_at',
        'deleted_at',
    ];

    public function isBusinessPlan(): bool
    {
        return $this->type === 1;
    }

    public function isIndividualPlan(): bool
    {
        return $this->type === 0;
    }

    public function isLaunch(): bool
    {
        return $this->plan_slug === 'launch';
    }

    public function isTrial(): bool
    {
        return $this->plan_slug === 'free_trial';
    }

    public function isFree(): bool
    {
        return (float) $this->price == 0.00 || $this->validity_type === 'lifetime' || $this->isLaunch() || $this->isTrial();
    }

    public function isRecharge(): bool
    {
        return (bool) $this->is_recharge || $this->plan_slug === 'recharge' || $this->validity_type === 'one-time';
    }

    public function isSingle(): bool
    {
        return $this->isRecharge();
    }

    public function isMonthly(): bool
    {
        return $this->plan_slug === 'pro_monthly' || ($this->validity_type === 'month' && (float) $this->price > 0 && $this->isIndividualPlan());
    }

    public function isAnnual(): bool
    {
        return $this->plan_slug === 'pro_annual' || ($this->validity_type === 'year' && (float) $this->price > 0 && $this->isIndividualPlan());
    }

    public function isPro(): bool
    {
        return $this->isMonthly() || $this->isAnnual();
    }

    public function isUnlimited(): bool
    {
        // Under Pricing v2, individual plans are capped per period.
        return false;
    }

    public function canExportPdf(): bool
    {
        if (config('pricing.phase') === 'launch') {
            return true;
        }

        return $this->isTrial() || $this->isPro() || $this->isBusinessPlan();
    }

    public function hasFullProfiling(): bool
    {
        return true;
    }
}
