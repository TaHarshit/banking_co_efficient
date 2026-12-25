<?php

namespace App\Repositories\Api;

use App\Models\Plans;
use App\Models\User;
use App\Models\UserSubscriptions;
use App\Repositories\BaseRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserSubscriptionsRepository extends BaseRepository
{
    public function model()
    {
        return UserSubscriptions::class;
    }

    public function GetUserSubscriptions()
    {
        return $this->model->get();
    }

    /**
     * Get the latest recurring/period subscription for a user (excludes one-time recharge audit rows).
     * Prefers active subscriptions over cancelled/expired ones so a cancelled free trial with a
     * longer end date never hides a newly purchased Pro subscription.
     */
    public function GetUserPlan($userId = null)
    {
        $userId = $userId ?: (Auth::check() ? Auth::id() : null);
        if (! $userId) {
            return null;
        }

        $baseQuery = $this->model->where('user_id', $userId)
            ->whereNull('parent_subscription_id')
            ->whereNotNull('subscription_end_date')
            ->with('plan');

        $active = (clone $baseQuery)
            ->where('status', 1)
            ->where('subscription_end_date', '>=', now())
            ->orderBy('subscription_end_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();

        if ($active) {
            return $active;
        }

        return (clone $baseQuery)
            ->orderBy('subscription_end_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->first();
    }

    public function GetBusinessPlan($businessId)
    {
        if (! $businessId) {
            return null;
        }

        return $this->model->where('business_id', $businessId)
            ->with('plan')
            ->orderBy('subscription_end_date', 'DESC')
            ->first();
    }

    public function GetUserCurrentPlan()
    {
        return $this->model->where('user_id', Auth::id())
            ->whereNull('parent_subscription_id')
            ->whereNotNull('subscription_end_date')
            ->where('status', 1)
            ->where('subscription_end_date', '>=', now())
            ->with('plan')
            ->orderBy('subscription_end_date', 'DESC')
            ->first();
    }

    public function findByTransactionId(string $transactionId): ?UserSubscriptions
    {
        return $this->model->with('plan')
            ->where('transaction_id', $transactionId)
            ->first();
    }

    public function findByPurchaseToken(string $purchaseToken): ?UserSubscriptions
    {
        return $this->model->with('plan')
            ->where('purchase_token', $purchaseToken)
            ->first();
    }

    /**
     * Create a new subscription period row (preserves audit history instead of overwriting old rows).
     */
    public function createSubscriptionPeriod(User $user, Plans $plan, array $attributes): UserSubscriptions
    {
        return $this->model->create([
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_email' => $user->email,
            'plan_id' => $plan->id,
            'parent_subscription_id' => null,
            'receipt_id' => $attributes['receipt_id'] ?? null,
            'purchase_token' => $attributes['purchase_token'] ?? null,
            'transaction_id' => $attributes['transaction_id'] ?? null,
            'original_transaction_id' => $attributes['original_transaction_id'] ?? null,
            'purchase_from' => $attributes['purchase_from'] ?? '0',
            'environment' => $attributes['environment'] ?? 'production',
            'subscription_start_date' => $attributes['subscription_start_date'],
            'subscription_end_date' => $attributes['subscription_end_date'],
            'analyses_quota' => (int) ($plan->analyses_quota ?? 0),
            'analyses_used' => 0,
            'questions_quota' => (int) ($plan->questions_quota ?? 0),
            'questions_used' => 0,
            'recharge_analyses_total' => 0,
            'recharge_analyses_used' => 0,
            'recharge_questions_total' => 0,
            'recharge_questions_used' => 0,
            'amount' => $plan->price ?? 0.00,
            'payment_status' => $attributes['payment_status'] ?? 'completed',
            'status' => isset($attributes['status']) ? (int) $attributes['status'] : 1,
            'notes' => $attributes['notes'] ?? null,
            'raw_response' => $attributes['raw_response'] ?? null,
        ]);
    }

    /**
     * Atomically apply a Recharge pack to an active 12-month subscription period
     * and record an audit row linked via parent_subscription_id.
     */
    public function applyRechargeToSubscription(
        User $user,
        UserSubscriptions $activeSub,
        Plans $rechargePlan,
        array $auditData
    ): UserSubscriptions {
        $analysesToAdd = (int) ($rechargePlan->analyses_quota ?? config('pricing.recharge_pack.analyses', 10));
        $questionsToAdd = (int) ($rechargePlan->questions_quota ?? config('pricing.recharge_pack.questions', 50));

        return DB::transaction(function () use ($user, $activeSub, $rechargePlan, $auditData, $analysesToAdd, $questionsToAdd) {
            $lockedSub = $this->model->where('id', $activeSub->id)->lockForUpdate()->firstOrFail();

            $lockedSub->increment('recharge_analyses_total', $analysesToAdd);
            $lockedSub->increment('recharge_questions_total', $questionsToAdd);

            return $this->model->create([
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'plan_id' => $rechargePlan->id,
                'parent_subscription_id' => $lockedSub->id,
                'receipt_id' => $auditData['receipt_id'] ?? null,
                'purchase_token' => $auditData['purchase_token'] ?? null,
                'transaction_id' => $auditData['transaction_id'] ?? null,
                'original_transaction_id' => $auditData['original_transaction_id'] ?? null,
                'purchase_from' => $auditData['purchase_from'] ?? '0',
                'environment' => $auditData['environment'] ?? 'production',
                'subscription_start_date' => now(),
                'subscription_end_date' => null,
                'analyses_quota' => $analysesToAdd,
                'analyses_used' => 0,
                'questions_quota' => $questionsToAdd,
                'questions_used' => 0,
                'amount' => $rechargePlan->price ?? 0.00,
                'payment_status' => 'completed',
                'status' => 1,
                'notes' => $auditData['notes'] ?? 'Recharge Pack (expires at annual renewal)',
                'raw_response' => $auditData['raw_response'] ?? null,
            ]);
        });
    }

    /**
     * Check if user has already used a specific free/trial plan slug.
     */
    public function hasUsedPlanSlug(int $userId, string $slug): bool
    {
        return $this->model->where('user_id', $userId)
            ->whereHas('plan', fn ($q) => $q->where('plan_slug', $slug))
            ->exists();
    }

    /**
     * Check if user has ANY subscription history (free trial, launch, or paid Pro).
     * Used to determine `is_first_time_user` and free-plan eligibility.
     */
    public function hasAnySubscriptionHistory(int $userId): bool
    {
        return $this->model->withTrashed()
            ->where('user_id', $userId)
            ->whereNull('parent_subscription_id')
            ->exists();
    }

    /**
     * Immediately deactivate any active free/trial/launch subscription rows for a user
     * when they upgrade to a paid Pro subscription (monthly or yearly).
     */
    public function cancelActiveFreePlans(int $userId): int
    {
        return $this->model->where('user_id', $userId)
            ->whereNull('parent_subscription_id')
            ->where('status', 1)
            ->where(function ($q) {
                $q->where('purchase_from', 'free')
                    ->orWhereHas('plan', function ($pq) {
                        $pq->whereIn('plan_slug', ['free_trial', 'launch'])
                            ->orWhere('price', '<=', 0);
                    });
            })
            ->update([
                'status' => 0,
                'notes' => 'Cancelled automatically upon Pro subscription upgrade',
            ]);
    }

    /**
     * Backward-compatible wrappers (kept to avoid breaking any external callers).
     */
    public function AddEditUserSubscription($PlanID, $ReceiptID, $StartDate, $EndDate, $CurrentPlanID, $json = null)
    {
        $plan = Plans::findOrFail($PlanID);
        $user = Auth::user();

        return $this->createSubscriptionPeriod($user, $plan, [
            'receipt_id' => $ReceiptID,
            'purchase_from' => '0',
            'subscription_start_date' => $StartDate,
            'subscription_end_date' => $EndDate,
            'status' => 1,
            'notes' => 'iOS In-App Purchase',
            'raw_response' => $json,
        ]);
    }

    public function AndroidAddEditUserSubscription($PlanID, $purchase_token, $StartDate, $EndDate, $status, $CurrentPlanID)
    {
        $plan = Plans::findOrFail($PlanID);
        $user = Auth::user();

        return $this->createSubscriptionPeriod($user, $plan, [
            'purchase_token' => $purchase_token,
            'purchase_from' => '1',
            'subscription_start_date' => $StartDate,
            'subscription_end_date' => $EndDate,
            'status' => $status,
            'payment_status' => ((int) $status === 1) ? 'completed' : 'pending',
            'notes' => 'Android In-App Purchase',
        ]);
    }
}
