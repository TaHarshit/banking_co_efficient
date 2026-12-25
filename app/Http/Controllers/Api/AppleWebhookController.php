<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Plans;
use App\Models\User;
use App\Models\UserSubscriptions;
use App\Repositories\Api\UserSubscriptionsRepository;
use App\Services\AppleAppStoreService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Readdle\AppStoreServerAPI\ResponseBodyV2;

class AppleWebhookController extends Controller
{
    public function __construct(
        protected AppleAppStoreService $appleAppStoreService,
        protected UserSubscriptionsRepository $subscriptionsRepository
    ) {}

    /**
     * Handle App Store Server Notifications V2 webhooks.
     * Endpoint: POST /api/webhooks/apple-notifications
     */
    public function handle(Request $request): JsonResponse
    {
        $signedPayload = (string) $request->input('signedPayload', '');
        if ($signedPayload === '') {
            return response()->json(['status' => 'error', 'message' => 'Missing signedPayload.'], 400);
        }

        $verification = $this->appleAppStoreService->verifyAndDecodeNotificationV2($signedPayload);
        if (! $verification['ok'] || empty($verification['notification'])) {
            return response()->json([
                'status' => 'error',
                'message' => $verification['message'] ?? 'Invalid notification signature.',
            ], 403);
        }

        $notification = $verification['notification'];
        $type = $notification['notification_type'] ?? '';
        $subtype = $notification['subtype'] ?? null;
        $tx = $notification['transaction'] ?? null;

        Log::info('[Apple Webhook V2] Received notification.', [
            'type' => $type,
            'subtype' => $subtype,
            'uuid' => $notification['notification_uuid'] ?? null,
            'environment' => $notification['environment'] ?? null,
            'transaction_id' => $tx['transaction_id'] ?? null,
            'original_transaction_id' => $tx['original_transaction_id'] ?? null,
        ]);

        if ($type === ResponseBodyV2::NOTIFICATION_TYPE__TEST) {
            return response()->json(['status' => 'ok', 'message' => 'Test notification received.']);
        }

        if (! $tx || empty($tx['original_transaction_id'])) {
            return response()->json(['status' => 'ok', 'message' => 'No transaction data to process.']);
        }

        $originalTxId = (string) $tx['original_transaction_id'];
        $transactionId = ! empty($tx['transaction_id']) ? (string) $tx['transaction_id'] : null;

        match ($type) {
            ResponseBodyV2::NOTIFICATION_TYPE__SUBSCRIBED,
            ResponseBodyV2::NOTIFICATION_TYPE__DID_RENEW,
            ResponseBodyV2::NOTIFICATION_TYPE__OFFER_REDEEMED => $this->handleRenewalOrSubscribe(
                $originalTxId,
                $transactionId,
                $tx,
                $notification['environment'] ?? 'sandbox',
                $notification['raw_body'] ?? null
            ),
            ResponseBodyV2::NOTIFICATION_TYPE__DID_FAIL_TO_RENEW => $this->handleBillingRetry(
                $originalTxId,
                $subtype,
                $tx
            ),
            ResponseBodyV2::NOTIFICATION_TYPE__EXPIRED,
            ResponseBodyV2::NOTIFICATION_TYPE__GRACE_PERIOD_EXPIRED => $this->handleExpired($originalTxId),
            ResponseBodyV2::NOTIFICATION_TYPE__REFUND,
            ResponseBodyV2::NOTIFICATION_TYPE__REVOKE => $this->handleRefundOrRevoke(
                $originalTxId,
                $transactionId,
                $tx
            ),
            default => null,
        };

        return response()->json(['status' => 'ok']);
    }

    protected function handleRenewalOrSubscribe(
        string $originalTxId,
        ?string $transactionId,
        array $tx,
        string $environment,
        ?string $rawBody
    ): void {
        if ($transactionId && $this->subscriptionsRepository->findByTransactionId($transactionId)) {
            return;
        }

        $latestSub = UserSubscriptions::where('original_transaction_id', $originalTxId)
            ->whereNull('parent_subscription_id')
            ->orderByDesc('id')
            ->first();

        if (! $latestSub || ! $latestSub->user_id) {
            Log::info('[Apple Webhook V2] No local subscription found for renewal.', [
                'original_transaction_id' => $originalTxId,
            ]);

            return;
        }

        $user = User::find($latestSub->user_id);
        $plan = ! empty($tx['product_id'])
            ? Plans::where('ios_product_id', $tx['product_id'])->first()
            : $latestSub->plan;

        if (! $user || ! $plan || $plan->isRecharge()) {
            return;
        }

        $startDate = $tx['start_date'] ?? now();
        $endDate = $tx['end_date'] ?? (
            $plan->validity_type === 'year'
                ? Carbon::parse($startDate)->addYears($plan->validity ?: 1)
                : Carbon::parse($startDate)->addMonths($plan->validity ?: 1)
        );

        $isActive = Carbon::parse($endDate)->gte(now()) && empty($tx['revocation_date']);

        if ($isActive && $plan->isPro()) {
            $this->subscriptionsRepository->cancelActiveFreePlans($user->id);
        }

        $this->subscriptionsRepository->createSubscriptionPeriod($user, $plan, [
            'transaction_id' => $transactionId,
            'original_transaction_id' => $originalTxId,
            'purchase_from' => '0',
            'environment' => $environment,
            'subscription_start_date' => $startDate,
            'subscription_end_date' => $endDate,
            'status' => $isActive ? 1 : 0,
            'payment_status' => 'completed',
            'notes' => 'iOS Auto-Renewal (Notification V2)',
            'raw_response' => $rawBody,
        ]);
    }

    protected function handleBillingRetry(string $originalTxId, ?string $subtype, array $tx): void
    {
        if ($subtype === ResponseBodyV2::SUBTYPE__GRACE_PERIOD) {
            return;
        }

        if (! empty($tx['end_date']) && Carbon::parse($tx['end_date'])->lt(now())) {
            $this->handleExpired($originalTxId);
        }
    }

    protected function handleExpired(string $originalTxId): void
    {
        UserSubscriptions::where('original_transaction_id', $originalTxId)
            ->whereNull('parent_subscription_id')
            ->where('status', 1)
            ->update(['status' => 0]);
    }

    protected function handleRefundOrRevoke(string $originalTxId, ?string $transactionId, array $tx): void
    {
        $query = UserSubscriptions::query();
        if ($transactionId) {
            $query->where('transaction_id', $transactionId);
        } else {
            $query->where('original_transaction_id', $originalTxId);
        }

        $revokedAt = ! empty($tx['revocation_date'])
            ? Carbon::parse($tx['revocation_date'])->toDateTimeString()
            : now()->toDateTimeString();

        $query->update([
            'status' => 0,
            'payment_status' => 'refunded',
            'notes' => "Refunded/revoked by Apple on {$revokedAt}",
        ]);
    }
}

