<?php

namespace App\Services;

use App\Models\AiJob;
use App\Models\Business;
use App\Models\User;
use App\Models\UserSubscriptions;
use Illuminate\Support\Facades\DB;

class QuotaService
{
    public const ALERT_RATIO_DEFAULT = 0.10;

    /**
     * Compute 10% low-quota threshold (minimum 1 when total > 0).
     */
    public function getLowAlertThreshold(int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        $ratio = (float) config('pricing.alert_ratio', self::ALERT_RATIO_DEFAULT);

        return max(1, (int) floor($total * $ratio));
    }

    /**
     * Get the user's latest active individual subscription period (excludes one-time recharge audit rows).
     */
    public function getActiveSubscription(User $user): ?UserSubscriptions
    {
        if (! $user->exists) {
            return null;
        }

        return UserSubscriptions::with('plan')
            ->where('user_id', $user->id)
            ->whereNull('parent_subscription_id')
            ->whereNotNull('subscription_end_date')
            ->where('status', 1)
            ->where('subscription_end_date', '>=', now())
            ->orderBy('subscription_end_date', 'desc')
            ->orderBy('id', 'desc')
            ->first();
    }

    /**
     * Check if user belongs to a business with an active subscription.
     */
    public function getActiveBusiness(User $user): ?Business
    {
        if (empty($user->business_id)) {
            return null;
        }

        $business = Business::with('plan')->find($user->business_id);
        if ($business && $business->isSubscriptionActive()) {
            return $business;
        }

        return null;
    }

    /**
     * Build a unified quota summary for API responses and checks.
     */
    public function getSummary(User $user): array
    {
        $phase = config('pricing.phase', 'post_launch');

        // Launch period bypass: no limitations for anyone during launch phase
        if ($phase === 'launch') {
            return [
                'scope' => 'launch',
                'pricing_phase' => $phase,
                'currency' => config('pricing.currency', 'CHF'),
                'is_active' => true,
                'is_annual' => false,
                'is_unlimited' => true,
                'can_buy_recharge' => false,
                'can_export_pdf' => true,
                'full_profiling' => true,
                'analyses_quota' => null,
                'analyses_used' => 0,
                'analyses_remaining' => null,
                'recharge_analyses_total' => 0,
                'recharge_analyses_used' => 0,
                'recharge_analyses_remaining' => 0,
                'low_analyses_alert' => false,
                'questions_quota' => null,
                'questions_used' => 0,
                'questions_remaining' => null,
                'recharge_questions_total' => 0,
                'recharge_questions_used' => 0,
                'recharge_questions_remaining' => 0,
                'low_questions_alert' => false,
                'renewal_reminder_days' => null,
            ];
        }

        // Admin testing bypass
        if ((int) $user->user_type === 1) {
            return [
                'scope' => 'admin',
                'pricing_phase' => $phase,
                'currency' => config('pricing.currency', 'CHF'),
                'is_active' => true,
                'is_annual' => false,
                'can_buy_recharge' => false,
                'can_export_pdf' => true,
                'full_profiling' => true,
                'analyses_quota' => null,
                'analyses_used' => 0,
                'analyses_remaining' => null,
                'recharge_analyses_total' => 0,
                'recharge_analyses_used' => 0,
                'recharge_analyses_remaining' => 0,
                'low_analyses_alert' => false,
                'questions_quota' => null,
                'questions_used' => 0,
                'questions_remaining' => null,
                'recharge_questions_total' => 0,
                'recharge_questions_used' => 0,
                'recharge_questions_remaining' => 0,
                'low_questions_alert' => false,
                'renewal_reminder_days' => null,
            ];
        }

        // 1. Business / Organization pooled quota
        $business = $this->getActiveBusiness($user);
        if ($business) {
            $baseAnalysesRemaining = max(0, (int) $business->analyses_quota - (int) $business->analyses_used);
            $rechargeAnalysesRemaining = max(0, (int) $business->recharge_analyses_total - (int) $business->recharge_analyses_used);
            $totalAnalyses = (int) $business->analyses_quota + (int) $business->recharge_analyses_total;
            $remainingAnalyses = $baseAnalysesRemaining + $rechargeAnalysesRemaining;

            $baseQuestionsRemaining = max(0, (int) $business->questions_quota - (int) $business->questions_used);
            $rechargeQuestionsRemaining = max(0, (int) $business->recharge_questions_total - (int) $business->recharge_questions_used);
            $totalQuestions = (int) $business->questions_quota + (int) $business->recharge_questions_total;
            $remainingQuestions = $baseQuestionsRemaining + $rechargeQuestionsRemaining;

            $hasPooledLimits = ($totalAnalyses > 0 || $totalQuestions > 0);

            return [
                'scope' => 'business',
                'pricing_phase' => $phase,
                'currency' => config('pricing.currency', 'CHF'),
                'is_active' => true,
                'is_annual' => true,
                'can_buy_recharge' => false, // Managed outside App Store via org contract
                'can_export_pdf' => true,
                'full_profiling' => true,
                'analyses_quota' => $hasPooledLimits ? (int) $business->analyses_quota : null,
                'analyses_used' => (int) $business->analyses_used,
                'analyses_remaining' => $hasPooledLimits ? $remainingAnalyses : null,
                'recharge_analyses_total' => (int) $business->recharge_analyses_total,
                'recharge_analyses_used' => (int) $business->recharge_analyses_used,
                'recharge_analyses_remaining' => $rechargeAnalysesRemaining,
                'low_analyses_alert' => $hasPooledLimits && $totalAnalyses > 0 && $remainingAnalyses <= $this->getLowAlertThreshold($totalAnalyses),
                'questions_quota' => $hasPooledLimits ? (int) $business->questions_quota : null,
                'questions_used' => (int) $business->questions_used,
                'questions_remaining' => $hasPooledLimits ? $remainingQuestions : null,
                'recharge_questions_total' => (int) $business->recharge_questions_total,
                'recharge_questions_used' => (int) $business->recharge_questions_used,
                'recharge_questions_remaining' => $rechargeQuestionsRemaining,
                'low_questions_alert' => $hasPooledLimits && $totalQuestions > 0 && $remainingQuestions <= $this->getLowAlertThreshold($totalQuestions),
                'renewal_reminder_days' => 7,
            ];
        }

        // 2. Individual active subscription period
        $sub = $this->getActiveSubscription($user);
        if ($sub) {
            $plan = $sub->plan;
            $baseAnalysesRemaining = $sub->getRemainingBaseAnalyses();
            $rechargeAnalysesRemaining = $sub->getRemainingRechargeAnalyses();
            $totalAnalyses = (int) $sub->analyses_quota + (int) $sub->recharge_analyses_total;
            $remainingAnalyses = $baseAnalysesRemaining + $rechargeAnalysesRemaining;

            $baseQuestionsRemaining = $sub->getRemainingBaseQuestions();
            $rechargeQuestionsRemaining = $sub->getRemainingRechargeQuestions();
            $totalQuestions = (int) $sub->questions_quota + (int) $sub->recharge_questions_total;
            $remainingQuestions = $baseQuestionsRemaining + $rechargeQuestionsRemaining;

            $isAnnual = $plan ? $plan->isAnnual() : false;
            $canExportPdf = ($phase === 'launch') || ($plan ? $plan->canExportPdf() : false);

            return [
                'scope' => 'individual',
                'pricing_phase' => $phase,
                'currency' => $plan->currency ?? config('pricing.currency', 'CHF'),
                'is_active' => true,
                'is_annual' => $isAnnual,
                'can_buy_recharge' => $isAnnual,
                'can_export_pdf' => $canExportPdf,
                'full_profiling' => true,
                'analyses_quota' => (int) $sub->analyses_quota,
                'analyses_used' => (int) $sub->analyses_used,
                'analyses_remaining' => $remainingAnalyses,
                'recharge_analyses_total' => (int) $sub->recharge_analyses_total,
                'recharge_analyses_used' => (int) $sub->recharge_analyses_used,
                'recharge_analyses_remaining' => $rechargeAnalysesRemaining,
                'low_analyses_alert' => $totalAnalyses > 0 && $remainingAnalyses <= $this->getLowAlertThreshold($totalAnalyses),
                'questions_quota' => (int) $sub->questions_quota,
                'questions_used' => (int) $sub->questions_used,
                'questions_remaining' => $remainingQuestions,
                'recharge_questions_total' => (int) $sub->recharge_questions_total,
                'recharge_questions_used' => (int) $sub->recharge_questions_used,
                'recharge_questions_remaining' => $rechargeQuestionsRemaining,
                'low_questions_alert' => $totalQuestions > 0 && $remainingQuestions <= $this->getLowAlertThreshold($totalQuestions),
                'renewal_reminder_days' => $isAnnual ? 7 : 2,
            ];
        }

        // 3. No active subscription / Launch fallback
        $isLaunch = ($phase === 'launch');

        return [
            'scope' => 'none',
            'pricing_phase' => $phase,
            'currency' => config('pricing.currency', 'CHF'),
            'is_active' => false,
            'is_annual' => false,
            'can_buy_recharge' => false,
            'can_export_pdf' => $isLaunch,
            'full_profiling' => true,
            'analyses_quota' => 0,
            'analyses_used' => 0,
            'analyses_remaining' => 0,
            'recharge_analyses_total' => 0,
            'recharge_analyses_used' => 0,
            'recharge_analyses_remaining' => 0,
            'low_analyses_alert' => false,
            'questions_quota' => 0,
            'questions_used' => 0,
            'questions_remaining' => 0,
            'recharge_questions_total' => 0,
            'recharge_questions_used' => 0,
            'recharge_questions_remaining' => 0,
            'low_questions_alert' => false,
            'renewal_reminder_days' => null,
        ];
    }

    /**
     * Atomically consume 1 analysis unit (Business pool or Individual base->recharge).
     */
    public function consumeAnalysis(User $user): array
    {
        return $this->consume($user, 'analyses');
    }

    /**
     * Atomically consume 1 AI Assistant question unit (Business pool or Individual base->recharge).
     */
    public function consumeQuestion(User $user): array
    {
        return $this->consume($user, 'questions');
    }

    /**
     * Shared atomic deduction logic for both analyses and AI questions.
     */
    protected function consume(User $user, string $metric): array
    {
        $isAnalysis = ($metric === 'analyses');
        $quotaCol = $isAnalysis ? 'analyses_quota' : 'questions_quota';
        $usedCol = $isAnalysis ? 'analyses_used' : 'questions_used';
        $rTotalCol = $isAnalysis ? 'recharge_analyses_total' : 'recharge_questions_total';
        $rUsedCol = $isAnalysis ? 'recharge_analyses_used' : 'recharge_questions_used';

        if ((int) $user->user_type === 1 || config('pricing.phase') === 'launch') {
            return [
                'allowed' => true,
                'source' => 'none',
                'subscription_id' => null,
                'business_id' => null,
                'can_export_pdf' => true,
                'is_full_profile' => true,
            ];
        }

        return DB::transaction(function () use ($user, $isAnalysis, $quotaCol, $usedCol, $rTotalCol, $rUsedCol) {
            // 1. Business / Organization pooled quota
            if (! empty($user->business_id)) {
                $business = Business::where('id', $user->business_id)->lockForUpdate()->first();
                if (! $business || ! $business->isSubscriptionActive()) {
                    return [
                        'allowed' => false,
                        'error_code' => 'BUSINESS_SUBSCRIPTION_INACTIVE',
                        'message' => 'Your organization subscription is not active.',
                        'can_buy_recharge' => false,
                    ];
                }

                $totalConfigured = (int) $business->{$quotaCol} + (int) $business->{$rTotalCol};
                // Compatibility: if an existing legacy business row has 0 configured pooled quota, allow without blocking until B2B migration sets quotas
                if ($totalConfigured === 0) {
                    return [
                        'allowed' => true,
                        'source' => 'none',
                        'subscription_id' => null,
                        'business_id' => $business->id,
                        'can_export_pdf' => true,
                        'is_full_profile' => true,
                    ];
                }

                if ((int) $business->{$usedCol} < (int) $business->{$quotaCol}) {
                    $business->increment($usedCol);

                    return [
                        'allowed' => true,
                        'source' => 'business_base',
                        'subscription_id' => null,
                        'business_id' => $business->id,
                        'can_export_pdf' => true,
                        'is_full_profile' => true,
                    ];
                }

                if ((int) $business->{$rUsedCol} < (int) $business->{$rTotalCol}) {
                    $business->increment($rUsedCol);

                    return [
                        'allowed' => true,
                        'source' => 'business_recharge',
                        'subscription_id' => null,
                        'business_id' => $business->id,
                        'can_export_pdf' => true,
                        'is_full_profile' => true,
                    ];
                }

                return [
                    'allowed' => false,
                    'error_code' => $isAnalysis ? 'BUSINESS_ANALYSES_QUOTA_EXCEEDED' : 'BUSINESS_QUESTIONS_QUOTA_EXCEEDED',
                    'message' => $isAnalysis
                        ? 'Your organization has no remaining analysis quota.'
                        : 'Your organization has no remaining AI Assistant question quota.',
                    'can_buy_recharge' => false,
                ];
            }

            // 2. Individual active subscription period
            $sub = UserSubscriptions::with('plan')
                ->where('user_id', $user->id)
                ->whereNull('parent_subscription_id')
                ->whereNotNull('subscription_end_date')
                ->where('status', 1)
                ->where('subscription_end_date', '>=', now())
                ->orderBy('subscription_end_date', 'desc')
                ->orderBy('id', 'desc')
                ->lockForUpdate()
                ->first();

            if (! $sub) {
                return [
                    'allowed' => false,
                    'error_code' => 'NO_ACTIVE_SUBSCRIPTION',
                    'message' => config('pricing.phase') === 'launch'
                        ? 'Please activate your launch offer to continue.'
                        : 'You do not have an active subscription. Please start a free trial or subscribe to continue.',
                    'can_buy_recharge' => false,
                ];
            }

            $plan = $sub->plan;
            $canExportPdf = (config('pricing.phase') === 'launch') || ($plan ? $plan->canExportPdf() : false);

            if ((int) $sub->{$usedCol} < (int) $sub->{$quotaCol}) {
                $sub->increment($usedCol);

                return [
                    'allowed' => true,
                    'source' => 'user_base',
                    'subscription_id' => $sub->id,
                    'business_id' => null,
                    'can_export_pdf' => $canExportPdf,
                    'is_full_profile' => true,
                ];
            }

            if ((int) $sub->{$rUsedCol} < (int) $sub->{$rTotalCol}) {
                $sub->increment($rUsedCol);

                return [
                    'allowed' => true,
                    'source' => 'user_recharge',
                    'subscription_id' => $sub->id,
                    'business_id' => null,
                    'can_export_pdf' => $canExportPdf,
                    'is_full_profile' => true,
                ];
            }

            $isAnnual = $plan ? $plan->isAnnual() : false;

            return [
                'allowed' => false,
                'error_code' => $isAnalysis ? 'ANALYSES_QUOTA_EXCEEDED' : 'QUESTIONS_QUOTA_EXCEEDED',
                'message' => $isAnalysis
                    ? ($isAnnual
                        ? 'You have no remaining analyses. Purchase a Recharge pack to continue.'
                        : 'You have reached your monthly analysis limit. Upgrade to the 12-month plan for more analyses and Recharge access.')
                    : ($isAnnual
                        ? 'You have no remaining AI Assistant questions. Purchase a Recharge pack to continue.'
                        : 'You have reached your monthly AI Assistant question limit. Upgrade to the 12-month plan to continue.'),
                'can_buy_recharge' => $isAnnual,
            ];
        });
    }

    /**
     * Refund 1 analysis unit to the exact bucket charged, guarding against double refunds.
     */
    public function refundAnalysis(?int $subscriptionId, ?int $businessId, ?string $source, ?AiJob $aiJob = null): void
    {
        $this->refund('analyses', $subscriptionId, $businessId, $source, $aiJob);
    }

    /**
     * Refund 1 AI Assistant question unit to the exact bucket charged.
     */
    public function refundQuestion(?int $subscriptionId, ?int $businessId, ?string $source): void
    {
        $this->refund('questions', $subscriptionId, $businessId, $source, null);
    }

    protected function refund(string $metric, ?int $subscriptionId, ?int $businessId, ?string $source, ?AiJob $aiJob): void
    {
        if (empty($source) || $source === 'none') {
            return;
        }

        $usedCol = ($metric === 'analyses') ? 'analyses_used' : 'questions_used';
        $rUsedCol = ($metric === 'analyses') ? 'recharge_analyses_used' : 'recharge_questions_used';

        DB::transaction(function () use ($subscriptionId, $businessId, $source, $aiJob, $usedCol, $rUsedCol) {
            if ($aiJob) {
                $lockedJob = AiJob::where('id', $aiJob->id)->lockForUpdate()->first();
                if (! $lockedJob || $lockedJob->quota_refunded_at !== null) {
                    return;
                }
                $lockedJob->update(['quota_refunded_at' => now()]);
            }

            if ($source === 'user_base' && $subscriptionId) {
                UserSubscriptions::where('id', $subscriptionId)->where($usedCol, '>', 0)->decrement($usedCol);
            } elseif ($source === 'user_recharge' && $subscriptionId) {
                UserSubscriptions::where('id', $subscriptionId)->where($rUsedCol, '>', 0)->decrement($rUsedCol);
            } elseif ($source === 'business_base' && $businessId) {
                Business::where('id', $businessId)->where($usedCol, '>', 0)->decrement($usedCol);
            } elseif ($source === 'business_recharge' && $businessId) {
                Business::where('id', $businessId)->where($rUsedCol, '>', 0)->decrement($rUsedCol);
            }
        });
    }
}

