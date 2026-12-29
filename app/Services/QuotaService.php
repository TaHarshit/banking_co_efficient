<?php

namespace App\Services;

use App\Models\AiJob;
use App\Models\Business;
use App\Models\LaunchUsageCounter;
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
     * Determine whether Launch Safeguard caps are currently active (manual flag OR global auto-trigger).
     */
    public function isLaunchSafeguardActive(): bool
    {
        if (config('pricing.phase', 'post_launch') !== 'launch') {
            return false;
        }

        if ((bool) config('pricing.launch_safeguard.enabled', false)) {
            return true;
        }

        $autoTrigger = (int) config('pricing.launch_safeguard.auto_trigger_daily_analyses', 0);
        if ($autoTrigger > 0) {
            $todayGlobal = LaunchUsageCounter::where('user_id', 0)
                ->whereDate('usage_date', now()->toDateString())
                ->value('analyses_used');

            return (int) $todayGlobal >= $autoTrigger;
        }

        return false;
    }

    /**
     * Build a unified quota summary for API responses and checks.
     */
    public function getSummary(User $user): array
    {
        $phase = config('pricing.phase', 'post_launch');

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

        // 1. Business / Organization pooled quota (always respected, even during launch)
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

        // 2. Individual active paid/trial subscription period
        $sub = $this->getActiveSubscription($user);
        if ($sub && ! ($phase === 'launch' && $sub->plan?->isLaunch())) {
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

        // 3. Launch period (unlimited by default, or capped when Launch Safeguard is active)
        if ($phase === 'launch') {
            if (! $this->isLaunchSafeguardActive()) {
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

            return $this->buildLaunchSafeguardSummary($user, $phase);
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

        if ((int) $user->user_type === 1) {
            return [
                'allowed' => true,
                'source' => 'none',
                'subscription_id' => null,
                'business_id' => null,
                'can_export_pdf' => true,
                'is_full_profile' => true,
            ];
        }

        return DB::transaction(function () use ($user, $metric, $isAnalysis, $quotaCol, $usedCol, $rTotalCol, $rUsedCol) {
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
                if (config('pricing.phase') === 'launch') {
                    return $this->consumeLaunchSafeguard($user, $metric);
                }

                return [
                    'allowed' => false,
                    'error_code' => 'NO_ACTIVE_SUBSCRIPTION',
                    'message' => 'You do not have an active subscription. Please start a free trial or subscribe to continue.',
                    'can_buy_recharge' => false,
                ];
            }

            // If user only has a free Launch row during launch phase, route through Launch Safeguard
            if (config('pricing.phase') === 'launch' && $sub->plan?->isLaunch()) {
                return $this->consumeLaunchSafeguard($user, $metric);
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
            } elseif ($source === 'launch_safeguard' && $aiJob && $aiJob->user_id) {
                $usageDate = $aiJob->created_at ? $aiJob->created_at->toDateString() : now()->toDateString();

                LaunchUsageCounter::where('user_id', $aiJob->user_id)
                    ->whereDate('usage_date', $usageDate)
                    ->where($usedCol, '>', 0)
                    ->decrement($usedCol);

                LaunchUsageCounter::where('user_id', $aiJob->user_id)
                    ->whereNull('usage_date')
                    ->where($usedCol, '>', 0)
                    ->decrement($usedCol);

                LaunchUsageCounter::where('user_id', 0)
                    ->whereDate('usage_date', $usageDate)
                    ->where($usedCol, '>', 0)
                    ->decrement($usedCol);
            }
        });
    }

    /**
     * Enforce Launch Safeguard caps inside an active DB transaction.
     */
    protected function consumeLaunchSafeguard(User $user, string $metric): array
    {
        $isAnalysis = ($metric === 'analyses');
        $usedCol = $isAnalysis ? 'analyses_used' : 'questions_used';
        $today = now()->toDateString();

        $globalCounter = LaunchUsageCounter::firstOrCreate(
            ['user_id' => 0, 'usage_date' => $today],
            ['analyses_used' => 0, 'questions_used' => 0]
        );
        $globalCounter = LaunchUsageCounter::where('id', $globalCounter->id)->lockForUpdate()->first();

        $autoTrigger = (int) config('pricing.launch_safeguard.auto_trigger_daily_analyses', 0);
        $safeguardActive = (bool) config('pricing.launch_safeguard.enabled', false)
            || ($autoTrigger > 0 && (int) $globalCounter->analyses_used >= $autoTrigger);

        if (! $safeguardActive) {
            // Still increment global daily counter so auto_trigger_daily_analyses works seamlessly
            $globalCounter->increment($usedCol);

            return [
                'allowed' => true,
                'source' => 'none',
                'subscription_id' => null,
                'business_id' => null,
                'can_export_pdf' => true,
                'is_full_profile' => true,
            ];
        }

        $globalLimit = (int) config('pricing.launch_safeguard.' . ($isAnalysis ? 'global_daily_analyses' : 'global_daily_questions'), 0);
        if ($globalLimit > 0 && (int) $globalCounter->{$usedCol} >= $globalLimit) {
            return [
                'allowed' => false,
                'error_code' => 'LAUNCH_CAPACITY_REACHED',
                'message' => 'High demand today — free launch capacity resets tomorrow, or upgrade to Pro for immediate priority access.',
                'can_buy_recharge' => false,
            ];
        }

        $dailyCounter = LaunchUsageCounter::firstOrCreate(
            ['user_id' => $user->id, 'usage_date' => $today],
            ['analyses_used' => 0, 'questions_used' => 0]
        );
        $dailyCounter = LaunchUsageCounter::where('id', $dailyCounter->id)->lockForUpdate()->first();

        $totalCounter = LaunchUsageCounter::firstOrCreate(
            ['user_id' => $user->id, 'usage_date' => null],
            ['analyses_used' => 0, 'questions_used' => 0]
        );
        $totalCounter = LaunchUsageCounter::where('id', $totalCounter->id)->lockForUpdate()->first();

        $userDailyLimit = (int) config('pricing.launch_safeguard.' . ($isAnalysis ? 'per_user_daily_analyses' : 'per_user_daily_questions'), 0);
        $userTotalLimit = (int) config('pricing.launch_safeguard.' . ($isAnalysis ? 'per_user_total_analyses' : 'per_user_total_questions'), 0);

        if (
            ($userDailyLimit > 0 && (int) $dailyCounter->{$usedCol} >= $userDailyLimit)
            || ($userTotalLimit > 0 && (int) $totalCounter->{$usedCol} >= $userTotalLimit)
        ) {
            return [
                'allowed' => false,
                'error_code' => 'LAUNCH_FAIR_USE_LIMIT',
                'message' => $isAnalysis
                    ? 'You have reached the free launch fair-use limit for analyses. Upgrade to Pro for immediate access.'
                    : 'You have reached the free launch fair-use limit for AI questions. Upgrade to Pro for immediate access.',
                'can_buy_recharge' => false,
            ];
        }

        $globalCounter->increment($usedCol);
        $dailyCounter->increment($usedCol);
        $totalCounter->increment($usedCol);

        return [
            'allowed' => true,
            'source' => 'launch_safeguard',
            'subscription_id' => null,
            'business_id' => null,
            'can_export_pdf' => true,
            'is_full_profile' => true,
        ];
    }

    /**
     * Build quota summary for a free Launch user when Launch Safeguard is active.
     */
    protected function buildLaunchSafeguardSummary(User $user, string $phase): array
    {
        $today = now()->toDateString();

        $daily = LaunchUsageCounter::where('user_id', $user->id)->whereDate('usage_date', $today)->first();
        $total = LaunchUsageCounter::where('user_id', $user->id)->whereNull('usage_date')->first();

        $dailyAnalysesLimit = (int) config('pricing.launch_safeguard.per_user_daily_analyses', 5);
        $totalAnalysesLimit = (int) config('pricing.launch_safeguard.per_user_total_analyses', 20);
        $dailyQuestionsLimit = (int) config('pricing.launch_safeguard.per_user_daily_questions', 25);
        $totalQuestionsLimit = (int) config('pricing.launch_safeguard.per_user_total_questions', 100);

        $dailyAnalysesUsed = (int) ($daily->analyses_used ?? 0);
        $totalAnalysesUsed = (int) ($total->analyses_used ?? 0);
        $dailyQuestionsUsed = (int) ($daily->questions_used ?? 0);
        $totalQuestionsUsed = (int) ($total->questions_used ?? 0);

        $analysesRemaining = min(
            $dailyAnalysesLimit > 0 ? max(0, $dailyAnalysesLimit - $dailyAnalysesUsed) : PHP_INT_MAX,
            $totalAnalysesLimit > 0 ? max(0, $totalAnalysesLimit - $totalAnalysesUsed) : PHP_INT_MAX
        );
        if ($analysesRemaining === PHP_INT_MAX) {
            $analysesRemaining = null;
        }

        $questionsRemaining = min(
            $dailyQuestionsLimit > 0 ? max(0, $dailyQuestionsLimit - $dailyQuestionsUsed) : PHP_INT_MAX,
            $totalQuestionsLimit > 0 ? max(0, $totalQuestionsLimit - $totalQuestionsUsed) : PHP_INT_MAX
        );
        if ($questionsRemaining === PHP_INT_MAX) {
            $questionsRemaining = null;
        }

        return [
            'scope' => 'launch',
            'pricing_phase' => $phase,
            'currency' => config('pricing.currency', 'CHF'),
            'is_active' => true,
            'is_annual' => false,
            'is_unlimited' => false,
            'can_buy_recharge' => false,
            'can_export_pdf' => true,
            'full_profiling' => true,
            'analyses_quota' => $dailyAnalysesLimit,
            'analyses_used' => $dailyAnalysesUsed,
            'analyses_remaining' => $analysesRemaining,
            'recharge_analyses_total' => 0,
            'recharge_analyses_used' => 0,
            'recharge_analyses_remaining' => 0,
            'low_analyses_alert' => $analysesRemaining !== null && $analysesRemaining <= $this->getLowAlertThreshold($dailyAnalysesLimit),
            'questions_quota' => $dailyQuestionsLimit,
            'questions_used' => $dailyQuestionsUsed,
            'questions_remaining' => $questionsRemaining,
            'recharge_questions_total' => 0,
            'recharge_questions_used' => 0,
            'recharge_questions_remaining' => 0,
            'low_questions_alert' => $questionsRemaining !== null && $questionsRemaining <= $this->getLowAlertThreshold($dailyQuestionsLimit),
            'renewal_reminder_days' => null,
        ];
    }
}

