<?php

namespace App\Classes\Api;

use App\General\General;
use App\General\Validate;
use App\Models\Business;
use App\Models\InAppAuthToken;
use App\Models\Plans;
use App\Models\UserSubscriptions;
use App\Repositories\Api\PlansRepository;
use App\Repositories\Api\UserRepository;
use App\Repositories\Api\UserSubscriptionsRepository;
use App\Services\AppleAppStoreService;
use App\Services\QuotaService;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class UserSubscriptionsCls
{
    protected $UserSubscriptionsRep;

    protected $PlansRep;

    protected $UserRep;

    protected $quotaService;

    protected $appleAppStoreService;

    public function __construct(
        UserSubscriptionsRepository $UserSubscriptionsRep,
        PlansRepository $PlansRep,
        UserRepository $UserRep,
        ?QuotaService $quotaService = null,
        ?AppleAppStoreService $appleAppStoreService = null
    ) {
        $this->UserSubscriptionsRep = $UserSubscriptionsRep;
        $this->PlansRep = $PlansRep;
        $this->UserRep = $UserRep;
        $this->quotaService = $quotaService ?? app(QuotaService::class);
        $this->appleAppStoreService = $appleAppStoreService ?? app(AppleAppStoreService::class);
    }

    public function InitPayment($postData)
    {
        try {
            $requiredValidate = Validate::required($postData, ['plan_id']);
            if ($requiredValidate->fails()) {
                return General::setResponse('VALIDATION_ERROR', $requiredValidate->errors()->first());
            }

            $PlanObj = $this->PlansRep->GetPlan($postData['plan_id']);
            $UserObj = $this->UserRep->GetUser(Auth::user()->id);

            if (empty($PlanObj)) {
                return General::setResponse('VALIDATION_ERROR', 'Plan not found.');
            }

            if (empty($UserObj)) {
                return General::setResponse('VALIDATION_ERROR', 'User not found.');
            }

            $Stripe = new \Stripe\StripeClient((string) config('services.stripe.secret'));

            if (empty($UserObj->stripe_customer_id)) {
                $customer = $Stripe->customers->create([
                    'name' => $UserObj->name,
                    'email' => $UserObj->email,
                ]);

                if (empty($customer->id)) {
                    return General::setResponse('VALIDATION_ERROR', 'Customer not created.');
                }

                $UserObj->update(['stripe_customer_id' => $customer->id]);
                $CustomerID = $customer->id;
            } else {
                $CustomerID = $UserObj->stripe_customer_id;
            }

            $Amount = ($PlanObj->price * 100);

            $Price = $Stripe->prices->create([
                'unit_amount' => $Amount,
                'currency' => strtolower($PlanObj->currency ?? config('pricing.currency', 'chf')),
                'recurring' => ['interval' => 'month', 'interval_count' => $PlanObj->validity],
                'product_data' => ['name' => $PlanObj->name],
            ]);

            if (empty($Price->id)) {
                return General::setResponse('VALIDATION_ERROR', 'payment gatway not created price.');
            }

            $ephemeralKey = $Stripe->ephemeralKeys->create(['customer' => $CustomerID], ['stripe_version' => '2022-08-01']);
            if (empty($ephemeralKey->secret)) {
                return General::setResponse('VALIDATION_ERROR', 'Ephemeral not created.');
            }

            $SubscriptionRes = $Stripe->subscriptions->create([
                'customer' => $CustomerID,
                'items' => [['price' => $Price->id]],
                'payment_behavior' => 'default_incomplete',
                'expand' => ['latest_invoice.payment_intent'],
            ]);

            if (empty($SubscriptionRes->id)) {
                return General::setResponse('VALIDATION_ERROR', 'Subscription not created.');
            }

            $response = [
                'payment_intent' => $SubscriptionRes->latest_invoice->payment_intent->client_secret,
                'ephemeral_key' => $ephemeralKey->secret,
                'customer_id' => $CustomerID,
                'subscription_id' => $SubscriptionRes->id,
                'public_key' => config('services.stripe.key'),
            ];

            $data = General::setResponse('SUCCESS', 'Payment initialized successfully.');
            $data['data'] = $response;

            return $data;
        } catch (Exception $e) {
            DB::rollback();

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    public function CompletePayment($postData)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return General::setResponse('UNAUTHORIZED', 'User not authenticated.');
            }

            if (! empty($user->business_id)) {
                $resp = General::setResponse('VALIDATION_ERROR', 'Your subscription is managed by your organization.');
                $resp['code'] = 403;
                $resp['error_code'] = 'BUSINESS_MANAGED_SUBSCRIPTION';

                return $resp;
            }

            // 1. Direct Launch / Free Trial enrollment (no store receipt or StoreKit 2 transaction required)
            $hasAppleTransaction = ! empty($postData['transaction_id'])
                || ! empty($postData['transactionId'])
                || ! empty($postData['signed_transaction'])
                || ! empty($postData['jws_representation'])
                || ! empty($postData['signedTransactionInfo']);

            if (
                ! empty($postData['plan_id'])
                && empty($postData['purchase_token'])
                && empty($postData['receipt_id'])
                && ! $hasAppleTransaction
            ) {
                $checkPlan = Plans::find($postData['plan_id']);
                if ($checkPlan && $checkPlan->isFree()) {
                    return $this->enrollFreeOrLaunchPlan($user, $checkPlan);
                }
            }

            // 2. ANDROID IN-APP PURCHASE FLOW (fail-closed)
            if (! empty($postData['purchase_token'])) {
                return $this->handleAndroidPurchase($user, $postData);
            }

            // 3. APPLE iOS IN-APP PURCHASE FLOW (fail-closed + idempotent)
            return $this->handleApplePurchase($user, $postData);
        } catch (Exception $e) {
            Log::error('[CompletePayment] Exception: '.$e->getMessage(), ['user_id' => Auth::id()]);

            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    /**
     * Enroll user in the Launch Offer or 1-month Free Trial (real DB period row with exact quotas).
     */
    protected function enrollFreeOrLaunchPlan($user, Plans $plan): array
    {
        if ($plan->isLaunch() && config('pricing.phase') !== 'launch') {
            $resp = General::setResponse('VALIDATION_ERROR', 'The launch offer is no longer available.');
            $resp['code'] = 403;
            $resp['error_code'] = 'LAUNCH_ENDED';

            return $resp;
        }

        if ($this->UserSubscriptionsRep->hasAnySubscriptionHistory($user->id)) {
            $existing = $this->quotaService->getActiveSubscription($user);
            if ($existing && $plan->plan_slug && $this->UserSubscriptionsRep->hasUsedPlanSlug($user->id, $plan->plan_slug)) {
                $data = General::setResponse('SUCCESS', 'Plan is already active.');
                $data['data'] = $this->buildUserCurrentPlanData($user);

                return $data;
            }

            $resp = General::setResponse('VALIDATION_ERROR', 'This free offer is only available for first-time users.');
            $resp['code'] = 403;
            $resp['error_code'] = 'TRIAL_ALREADY_USED';

            return $resp;
        }

        $startDate = Carbon::now();
        if ($plan->isLaunch()) {
            $launchEnd = config('pricing.launch_end_date');
            $endDate = $launchEnd
                ? Carbon::parse($launchEnd)->endOfDay()
                : $startDate->copy()->addDays((int) config('pricing.launch_duration_days', 21));
        } elseif ($plan->validity_type === 'day') {
            $endDate = $startDate->copy()->addDays($plan->validity ?: 21);
        } else {
            $endDate = $startDate->copy()->addMonths($plan->validity ?: 1);
        }

        $this->UserSubscriptionsRep->createSubscriptionPeriod($user, $plan, [
            'purchase_from' => 'free',
            'environment' => config('app.env') === 'production' ? 'production' : 'sandbox',
            'subscription_start_date' => $startDate,
            'subscription_end_date' => $endDate,
            'status' => 1,
            'payment_status' => 'completed',
            'notes' => $plan->isLaunch() ? 'Launch Offer (3 weeks free)' : 'Free Trial (1 month)',
        ]);

        $data = General::setResponse('SUCCESS', $plan->name.' activated successfully.');
        $data['data'] = $this->buildUserCurrentPlanData($user);

        return $data;
    }

    /**
     * Handle Android Google Play purchase verification (fail-closed, idempotent, product-aware).
     */
    protected function handleAndroidPurchase($user, array $postData): array
    {
        $purchaseToken = trim((string) $postData['purchase_token']);
        if ($purchaseToken === '') {
            return General::setResponse('VALIDATION_ERROR', 'The purchase_token field is required.');
        }

        // Cross-account / idempotency check before calling Google Play
        $existingByToken = $this->UserSubscriptionsRep->findByPurchaseToken($purchaseToken);
        if ($existingByToken) {
            if ((int) $existingByToken->user_id !== (int) $user->id) {
                $resp = General::setResponse('VALIDATION_ERROR', 'This purchase token has already been redeemed by another account.');
                $resp['code'] = 422;
                $resp['error_code'] = 'RECEIPT_ALREADY_USED';

                return $resp;
            }

            $data = General::setResponse('SUCCESS', 'Purchase already verified.');
            $data['data'] = $this->buildUserCurrentPlanData($user);

            return $data;
        }

        $requestedProductId = $postData['product_id'] ?? ($postData['android_product_id'] ?? null);
        $isConsumableRequest = ($requestedProductId === config('pricing.product_ids.recharge'));

        // Obtain valid Google Play OAuth access token (fail-closed)
        $googleAuth = InAppAuthToken::where('identifier', 'google')->first();
        if ($googleAuth && ! empty($googleAuth->token_expiry_time) && now()->gt(Carbon::parse($googleAuth->token_expiry_time))) {
            General::getGoogleAuthRefreshToken();
            $googleAuth = InAppAuthToken::where('identifier', 'google')->first();
        }

        if (! $googleAuth || empty($googleAuth->access_token)) {
            Log::error('[Google In-App] Missing Google Play OAuth access token.');

            return General::setResponse('VALIDATION_ERROR', 'Unable to verify Google Play purchase at this time.');
        }

        $productId = null;
        $transactionId = null;
        $startDate = null;
        $endDate = null;
        $rawBody = null;
        $status = 0;

        if ($isConsumableRequest) {
            $packageName = config('services.google_play.package_name');
            $productBaseUrl = config('services.google_play.product_url');
            if (! empty($productBaseUrl)) {
                $url = rtrim($productBaseUrl, '/').'/'.$requestedProductId.'/tokens/'.$purchaseToken;
            } elseif (! empty($packageName)) {
                $url = "https://androidpublisher.googleapis.com/androidpublisher/v3/applications/{$packageName}/purchases/products/{$requestedProductId}/tokens/{$purchaseToken}";
            } else {
                Log::error('[Google In-App] Missing GOOGLE_PLAY_PACKAGE_NAME and PRODUCT_URL for consumable verification.');

                return General::setResponse('VALIDATION_ERROR', 'Google Play consumable verification is not configured.');
            }

            $purchaseResponse = Http::withHeaders([
                'Authorization' => 'Bearer '.$googleAuth->access_token,
                'Content-Type' => 'application/json',
            ])->get($url);

            if (! $purchaseResponse->successful()) {
                Log::warning('[Google In-App] Product API verification failed', ['status' => $purchaseResponse->status()]);

                return General::setResponse('VALIDATION_ERROR', 'Google Play purchase verification failed.');
            }

            $rawBody = $purchaseResponse->body();
            $res = json_decode($rawBody);
            // Google purchaseState: 0 = Purchased, 1 = Canceled, 2 = Pending
            if (! $res || ! isset($res->purchaseState) || (int) $res->purchaseState !== 0) {
                return General::setResponse('VALIDATION_ERROR', 'Google Play purchase is not completed.');
            }

            $productId = $requestedProductId;
            $transactionId = $res->orderId ?? ('android_'.hash('sha256', $purchaseToken));
            $status = 1;
        } else {
            $subUrl = config('services.google_play.sub_url');
            if (empty($subUrl)) {
                $packageName = config('services.google_play.package_name');
                if (empty($packageName)) {
                    Log::error('[Google In-App] Missing SUB_URL and GOOGLE_PLAY_PACKAGE_NAME.');

                    return General::setResponse('VALIDATION_ERROR', 'Google Play subscription verification is not configured.');
                }
                $subUrl = "https://androidpublisher.googleapis.com/androidpublisher/v3/applications/{$packageName}/purchases/subscriptionsv2/tokens/";
            }

            $purchaseResponse = Http::withHeaders([
                'Authorization' => 'Bearer '.$googleAuth->access_token,
                'Content-Type' => 'application/json',
            ])->get($subUrl.$purchaseToken);

            if (! $purchaseResponse->successful()) {
                Log::warning('[Google In-App] Subscription API verification failed', ['status' => $purchaseResponse->status()]);

                return General::setResponse('VALIDATION_ERROR', 'Google Play subscription verification failed.');
            }

            $rawBody = $purchaseResponse->body();
            $res = json_decode($rawBody);
            if (! $res || empty($res->lineItems[0])) {
                return General::setResponse('VALIDATION_ERROR', 'Invalid Google Play subscription response.');
            }

            $lineItem = $res->lineItems[0];
            $productId = $lineItem->productId ?? null;
            $startDate = ! empty($res->startTime) ? Carbon::parse($res->startTime) : now();
            $endDate = ! empty($lineItem->expiryTime) ? Carbon::parse($lineItem->expiryTime) : null;
            $transactionId = $res->latestOrderId ?? ('android_'.hash('sha256', $purchaseToken));

            if (($res->subscriptionState ?? '') !== 'SUBSCRIPTION_STATE_ACTIVE' || ! $endDate || now()->gt($endDate)) {
                return General::setResponse('VALIDATION_ERROR', 'Google Play subscription is not active.');
            }

            $status = 1;
        }

        // Strict plan match from store-verified product ID only
        $planObj = $productId ? Plans::where('android_product_id', $productId)->first() : null;
        if (! $planObj) {
            return General::setResponse('VALIDATION_ERROR', 'Plan not found for verified Android product ID: '.($productId ?? 'unknown'));
        }

        // Transaction ID idempotency & cross-account check
        $existingTx = $this->UserSubscriptionsRep->findByTransactionId($transactionId);
        if ($existingTx) {
            if ((int) $existingTx->user_id !== (int) $user->id) {
                $resp = General::setResponse('VALIDATION_ERROR', 'This transaction has already been redeemed by another account.');
                $resp['code'] = 422;
                $resp['error_code'] = 'RECEIPT_ALREADY_USED';

                return $resp;
            }

            $data = General::setResponse('SUCCESS', 'Purchase already verified.');
            $data['data'] = $this->buildUserCurrentPlanData($user);

            return $data;
        }

        // Recharge pack (12-month subscribers only)
        if ($planObj->isRecharge()) {
            return $this->processRecharge($user, $planObj, [
                'purchase_token' => $purchaseToken,
                'transaction_id' => $transactionId,
                'purchase_from' => '1',
                'environment' => config('app.env') === 'production' ? 'production' : 'sandbox',
                'notes' => 'Android Recharge Pack',
                'raw_response' => $rawBody,
            ]);
        }

        if ($status === 1 && $planObj->isPro()) {
            $this->UserSubscriptionsRep->cancelActiveFreePlans($user->id);
        }

        $this->UserSubscriptionsRep->createSubscriptionPeriod($user, $planObj, [
            'purchase_token' => $purchaseToken,
            'transaction_id' => $transactionId,
            'purchase_from' => '1',
            'environment' => config('app.env') === 'production' ? 'production' : 'sandbox',
            'subscription_start_date' => $startDate,
            'subscription_end_date' => $endDate,
            'status' => $status,
            'payment_status' => 'completed',
            'notes' => 'Android In-App Purchase',
            'raw_response' => $rawBody,
        ]);

        $data = General::setResponse('SUCCESS', 'Subscription completed successfully.');
        $data['data'] = $this->buildUserCurrentPlanData($user);

        return $data;
    }

    /**
     * Handle Apple iOS purchase verification.
     * Supports StoreKit 2 JWS (signed_transaction), App Store Server API (transaction_id),
     * and legacy StoreKit 1 verifyReceipt (receipt_id) fallback during migration.
     */
    protected function handleApplePurchase($user, array $postData): array
    {
        $signedTransaction = trim((string) (
            $postData['signed_transaction']
            ?? $postData['jws_representation']
            ?? $postData['signedTransactionInfo']
            ?? ''
        ));
        $transactionIdInput = trim((string) (
            $postData['transaction_id']
            ?? $postData['transactionId']
            ?? ''
        ));
        $receiptId = $postData['receipt_id'] ?? null;

        $matchedTx = null;
        $environment = null;
        $rawBody = null;

        if ($signedTransaction !== '') {
            // 1. Preferred: StoreKit 2 JWS signed transaction verified locally via Apple Root CA - G3
            $verification = $this->appleAppStoreService->verifySignedTransaction($signedTransaction);
            if (! $verification['ok'] || empty($verification['transaction'])) {
                return General::setResponse('VALIDATION_ERROR', $verification['message'] ?? 'Invalid Apple signed transaction.');
            }

            $matchedTx = $verification['transaction'];
            $environment = $matchedTx['environment'] ?? 'sandbox';
            $rawBody = $verification['raw_body'] ?? null;
        } elseif ($transactionIdInput !== '') {
            // 2. Modern: App Store Server API lookup by transactionId
            $verification = $this->appleAppStoreService->getTransactionInfo($transactionIdInput);
            if (! $verification['ok'] || empty($verification['transaction'])) {
                return General::setResponse('VALIDATION_ERROR', $verification['message'] ?? 'Apple transaction verification failed.');
            }

            $matchedTx = $verification['transaction'];
            $environment = $verification['environment'] ?? ($matchedTx['environment'] ?? 'sandbox');
            $rawBody = $verification['raw_body'] ?? null;
        } elseif (! empty($receiptId)) {
            // 3. Legacy fallback: StoreKit 1 verifyReceipt (kept for older iOS app builds)
            Log::warning('[Apple In-App] Legacy verifyReceipt fallback used.', ['user_id' => $user->id]);

            $verification = $this->verifyAppleReceipt($receiptId);
            if (! $verification['ok']) {
                $data = General::setResponse('VALIDATION_ERROR', $verification['message']);
                $data['data'] = $verification['body'] ?? (object) [];

                return $data;
            }

            $matchedTx = $this->extractLatestAppleTransaction($verification['decoded']);
            $environment = $verification['environment'];
            $rawBody = $verification['raw_body'];
        } else {
            return General::setResponse('VALIDATION_ERROR', 'A signed_transaction, transaction_id, or receipt_id is required.');
        }

        if (! $matchedTx || empty($matchedTx['product_id'])) {
            return General::setResponse('VALIDATION_ERROR', 'No valid transaction found in Apple response.');
        }

        // Reject sandbox transactions in production unless explicitly permitted
        if (app()->isProduction()
            && ! config('services.apple_iap.allow_sandbox_in_production', false)
            && strtolower((string) $environment) === 'sandbox'
        ) {
            return General::setResponse('VALIDATION_ERROR', 'Sandbox transactions are not allowed in production.');
        }

        // Reject refunded / revoked transactions
        if (! empty($matchedTx['revocation_date'])) {
            return General::setResponse('VALIDATION_ERROR', 'This Apple transaction has been refunded or revoked.');
        }

        $productId = $matchedTx['product_id'];
        $transactionId = $matchedTx['transaction_id'] ?? null;
        $originalTransactionId = $matchedTx['original_transaction_id'] ?? null;
        $startDate = $matchedTx['start_date'] ?? now();
        $endDate = $matchedTx['end_date'] ?? null;

        // Strict plan match from Apple-verified product_id only (no fallback to client plan_id)
        $planObj = Plans::where('ios_product_id', $productId)->first();
        if (! $planObj) {
            return General::setResponse('VALIDATION_ERROR', 'Plan not found for verified iOS product ID: '.$productId);
        }

        // Idempotency & cross-account ownership check
        if ($transactionId) {
            $existingTx = $this->UserSubscriptionsRep->findByTransactionId($transactionId);
            if ($existingTx) {
                if ((int) $existingTx->user_id !== (int) $user->id) {
                    $resp = General::setResponse('VALIDATION_ERROR', 'This transaction has already been redeemed by another account.');
                    $resp['code'] = 422;
                    $resp['error_code'] = 'RECEIPT_ALREADY_USED';

                    return $resp;
                }

                $data = General::setResponse('SUCCESS', 'Purchase already verified.');
                $data['data'] = $this->buildUserCurrentPlanData($user);

                return $data;
            }
        }

        // Recharge pack (12-month subscribers only)
        if ($planObj->isRecharge()) {
            return $this->processRecharge($user, $planObj, [
                'receipt_id' => $receiptId,
                'transaction_id' => $transactionId,
                'original_transaction_id' => $originalTransactionId,
                'purchase_from' => '0',
                'environment' => $environment,
                'notes' => 'iOS Recharge Pack',
                'raw_response' => $rawBody,
            ]);
        }

        // Recurring subscription validation
        if (! $endDate) {
            $endDate = $planObj->validity_type === 'year'
                ? Carbon::parse($startDate)->addYears($planObj->validity ?: 1)
                : Carbon::parse($startDate)->addMonths($planObj->validity ?: 1);
        }

        $isActive = Carbon::parse($endDate)->gte(now());

        if ($isActive && $planObj->isPro()) {
            $this->UserSubscriptionsRep->cancelActiveFreePlans($user->id);
        }

        $this->UserSubscriptionsRep->createSubscriptionPeriod($user, $planObj, [
            'receipt_id' => $receiptId,
            'transaction_id' => $transactionId,
            'original_transaction_id' => $originalTransactionId,
            'purchase_from' => '0',
            'environment' => $environment,
            'subscription_start_date' => $startDate,
            'subscription_end_date' => $endDate,
            'status' => $isActive ? 1 : 0,
            'payment_status' => 'completed',
            'notes' => 'iOS In-App Purchase',
            'raw_response' => $rawBody,
        ]);

        if (! $isActive) {
            return General::setResponse('VALIDATION_ERROR', 'This Apple subscription has expired.');
        }

        $data = General::setResponse('SUCCESS', 'Subscription completed successfully.');
        $data['data'] = $this->buildUserCurrentPlanData($user);

        return $data;
    }

    /**
     * Enforce 12-month eligibility and apply a Recharge pack to the active annual subscription.
     */
    protected function processRecharge($user, Plans $rechargePlan, array $auditData): array
    {
        $activeSub = $this->quotaService->getActiveSubscription($user);
        if (! $activeSub || ! $activeSub->isAnnualPlan()) {
            $resp = General::setResponse('VALIDATION_ERROR', 'Recharge packs are available exclusively to active 12-month subscribers. Please upgrade to the 12-month plan.');
            $resp['code'] = 403;
            $resp['error_code'] = 'RECHARGE_REQUIRES_ANNUAL';

            return $resp;
        }

        $this->UserSubscriptionsRep->applyRechargeToSubscription($user, $activeSub, $rechargePlan, $auditData);

        $data = General::setResponse('SUCCESS', 'Recharge added successfully (+'.(int) $rechargePlan->analyses_quota.' analyses, +'.(int) $rechargePlan->questions_quota.' AI questions).');
        $data['data'] = $this->buildUserCurrentPlanData($user);

        return $data;
    }

    /**
     * Verify Apple receipt with automatic 21007 sandbox retry.
     */
    protected function verifyAppleReceipt(string $receiptData, int $timeout = 10): array
    {
        $liveUrl = config('services.apple_iap.live_url');
        $sandboxUrl = config('services.apple_iap.sandbox_url');
        $password = config('services.apple_iap.password');

        if (empty($password)) {
            Log::error('[Apple In-App] IN_APP_PURCHASE_PASSWORD is not configured.');

            return ['ok' => false, 'message' => 'Apple receipt verification is not configured.', 'body' => null];
        }

        $environment = config('app.env') === 'production' ? 'production' : 'sandbox';
        $verifyUrl = $environment === 'production' ? $liveUrl : $sandboxUrl;

        $response = Http::timeout($timeout)->withHeaders(['Content-Type' => 'application/json'])
            ->post($verifyUrl, [
                'password' => $password,
                'receipt-data' => $receiptData,
            ]);

        if (! $response->successful()) {
            return ['ok' => false, 'message' => 'Unable to communicate with App Store receipt verification service.', 'body' => null];
        }

        $decoded = json_decode($response->body());

        // Auto-retry against sandbox only outside production unless explicitly permitted
        $allowSandboxRetry = ! app()->isProduction() || (bool) config('services.apple_iap.allow_sandbox_in_production', false);
        if (isset($decoded->status) && (int) $decoded->status === 21007 && $allowSandboxRetry) {
            $environment = 'sandbox';
            $response = Http::timeout($timeout)->withHeaders(['Content-Type' => 'application/json'])
                ->post($sandboxUrl, [
                    'password' => $password,
                    'receipt-data' => $receiptData,
                ]);

            if (! $response->successful()) {
                return ['ok' => false, 'message' => 'Unable to communicate with App Store sandbox verification service.', 'body' => null];
            }
            $decoded = json_decode($response->body());
        }

        if (! isset($decoded->status) || (int) $decoded->status !== 0) {
            return ['ok' => false, 'message' => 'Apple receipt verification failed.', 'body' => $decoded];
        }

        return [
            'ok' => true,
            'decoded' => $decoded,
            'raw_body' => $response->body(),
            'environment' => $environment,
        ];
    }

    /**
     * Extract the latest transaction (by expires_date_ms, fallback purchase_date_ms) from Apple verifyReceipt response.
     */
    protected function extractLatestAppleTransaction($res): ?array
    {
        $candidates = [];

        if (! empty($res->latest_receipt_info) && is_array($res->latest_receipt_info)) {
            $candidates = $res->latest_receipt_info;
        } elseif (! empty($res->receipt->in_app) && is_array($res->receipt->in_app)) {
            $candidates = $res->receipt->in_app;
        } elseif (! empty($res->in_app) && is_array($res->in_app)) {
            $candidates = $res->in_app;
        }

        if (empty($candidates)) {
            return null;
        }

        $latest = null;
        $maxTime = -1;
        foreach ($candidates as $item) {
            $time = isset($item->expires_date_ms)
                ? (int) $item->expires_date_ms
                : (isset($item->purchase_date_ms) ? (int) $item->purchase_date_ms : 0);

            if ($time >= $maxTime) {
                $maxTime = $time;
                $latest = $item;
            }
        }

        if (! $latest) {
            return null;
        }

        $startDate = null;
        if (! empty($latest->purchase_date_ms)) {
            $startDate = Carbon::createFromTimestampMs((int) $latest->purchase_date_ms);
        } elseif (! empty($latest->purchase_date)) {
            $startDate = Carbon::parse($latest->purchase_date);
        }

        $endDate = null;
        if (! empty($latest->expires_date_ms)) {
            $endDate = Carbon::createFromTimestampMs((int) $latest->expires_date_ms);
        } elseif (! empty($latest->expires_date)) {
            $endDate = Carbon::parse($latest->expires_date);
        }

        return [
            'product_id' => $latest->product_id ?? null,
            'transaction_id' => $latest->transaction_id ?? null,
            'original_transaction_id' => $latest->original_transaction_id ?? null,
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];
    }

    public function GetUserCurrentPlan($postData)
    {
        try {
            $user = Auth::user();
            if (! $user) {
                return General::setResponse('UNAUTHORIZED', 'User not authenticated.');
            }

            $availablePlans = $this->PlansRep->GetPlans();
            $planData = $this->buildUserCurrentPlanData($user, true);

            // Business users are managed by their organization; hide individual/free plans.
            // Individual users who are no longer first-time cannot see free/trial/launch plans.
            if ($planData['is_business_user'] ?? false) {
                $availablePlans = collect([]);
            } elseif (! ($planData['is_first_time_user'] ?? true)) {
                $availablePlans = $availablePlans->reject(fn ($plan) => $plan->isFree())->values();
            }

            $data = General::setResponse('SUCCESS', 'Success.');
            $data['data'] = $planData;
            $data['plans'] = $availablePlans;

            return $data;
        } catch (Exception $e) {
            return General::setResponse('OTHER_ERROR', $e->getMessage());
        }
    }

    /**
     * Build the unified current plan & quota counter payload for both Business and Individual users.
     */
    protected function buildUserCurrentPlanData($user, bool $refreshStoreStatus = false): array
    {
        $now = Carbon::now();

        // 1. Business / Organization user
        if (! empty($user->business_id)) {
            $business = Business::with('plan')->find($user->business_id);
            $summary = $this->quotaService->getSummary($user);

            if (! $business) {
                return $this->formatCurrentPlanResponse(array_merge($summary, [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'user_email' => $user->email,
                    'is_subscribed' => false,
                    'is_first_time_user' => false,
                    'subscription_type' => 'business',
                    'status' => 0,
                    'status_text' => 'Business Not Found',
                    'is_business_user' => true,
                    'is_pilot' => false,
                    'business_id' => $user->business_id,
                ]));
            }

            $isActive = $business->isSubscriptionActive();
            $endDate = $business->subscription_end_date ? Carbon::parse($business->subscription_end_date)->endOfDay() : null;
            $daysRemaining = ($isActive && $endDate) ? max(0, (int) $now->diffInDays($endDate, false)) : 0;
            $planObj = $business->plan;

            return $this->formatCurrentPlanResponse(array_merge($summary, [
                'id' => $business->id,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'is_subscribed' => $isActive,
                'is_first_time_user' => false,
                'subscription_type' => 'business',
                'status' => $isActive ? 1 : 0,
                'status_text' => $business->getSubscriptionStatusText(),
                'plan_id' => $business->plan_id,
                'plan_name' => $planObj ? $planObj->name : 'Business Plan',
                'plan_slug' => $planObj ? $planObj->plan_slug : null,
                'price' => $planObj ? (string) $planObj->price : '0.00',
                'validity' => $planObj ? $planObj->validity : null,
                'validity_type' => $planObj ? $planObj->validity_type : 'year',
                'subscription_start_date' => $business->subscription_start_date ? Carbon::parse($business->subscription_start_date)->format('Y-m-d H:i:s') : null,
                'subscription_end_date' => $business->subscription_end_date ? Carbon::parse($business->subscription_end_date)->format('Y-m-d H:i:s') : null,
                'days_remaining' => $daysRemaining,
                'purchase_from' => $business->payment_mode ?? 'cash',
                'receipt_id' => null,
                'purchase_token' => null,
                'ios_product_id' => $planObj ? $planObj->ios_product_id : null,
                'android_product_id' => $planObj ? $planObj->android_product_id : null,
                'is_business_user' => true,
                'is_pilot' => (bool) ($business->is_pilot ?? false),
                'business_id' => $business->id,
                'business_name' => $business->name,
                'business_code' => $business->business_code,
                'user_quota' => (int) ($business->user_quota ?? 0),
                'used_quota' => (int) $business->getUsedQuota(),
                'is_unlimited' => $summary['analyses_remaining'] === null,
            ]));
        }

        // 2. Individual user
        $userSubPlan = $this->UserSubscriptionsRep->GetUserPlan($user->id);
        $isFirstTimeUser = ! $this->UserSubscriptionsRep->hasAnySubscriptionHistory($user->id);

        if ($refreshStoreStatus && $userSubPlan) {
            $this->refreshStoreSubscriptionStatus($userSubPlan);
            $userSubPlan->refresh();
        }

        $summary = $this->quotaService->getSummary($user);
        $isActive = $userSubPlan ? $userSubPlan->isActiveNow() : false;
        $planObj = $userSubPlan ? ($userSubPlan->plan ?? Plans::find($userSubPlan->plan_id)) : null;

        if ($isActive && $userSubPlan) {
            $endDate = Carbon::parse($userSubPlan->subscription_end_date);
            $daysRemaining = max(0, (int) $now->diffInDays($endDate, false));

            return $this->formatCurrentPlanResponse(array_merge($summary, [
                'id' => $userSubPlan->id,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'is_subscribed' => true,
                'is_first_time_user' => $isFirstTimeUser,
                'subscription_type' => 'individual',
                'status' => 1,
                'status_text' => 'Active',
                'plan_id' => $userSubPlan->plan_id,
                'plan_name' => $planObj ? $planObj->name : 'Negomaster Pro',
                'plan_slug' => $planObj ? $planObj->plan_slug : null,
                'price' => $planObj ? (string) $planObj->price : '0.00',
                'validity' => $planObj ? $planObj->validity : null,
                'validity_type' => $planObj ? $planObj->validity_type : 'month',
                'subscription_start_date' => $userSubPlan->subscription_start_date ? Carbon::parse($userSubPlan->subscription_start_date)->format('Y-m-d H:i:s') : null,
                'subscription_end_date' => $endDate->format('Y-m-d H:i:s'),
                'days_remaining' => $daysRemaining,
                'purchase_from' => $this->mapPurchaseFrom($userSubPlan->purchase_from),
                'receipt_id' => $userSubPlan->receipt_id,
                'purchase_token' => $userSubPlan->purchase_token,
                'ios_product_id' => $planObj ? $planObj->ios_product_id : null,
                'android_product_id' => $planObj ? $planObj->android_product_id : null,
                'is_unlimited' => false,
                'is_business_user' => false,
            ]));
        }

        // Launch phase: no limitation, no subscription required
        if (config('pricing.phase') === 'launch' && ! $isActive) {
            return $this->formatCurrentPlanResponse(array_merge($summary, [
                'id' => null,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'is_subscribed' => true,
                'is_first_time_user' => $isFirstTimeUser,
                'subscription_type' => 'individual',
                'status' => 1,
                'status_text' => 'Launch Access (Unlimited)',
                'plan_id' => null,
                'plan_name' => 'Offre de lancement',
                'plan_slug' => 'launch',
                'price' => '0.00',
                'validity' => 21,
                'validity_type' => 'day',
                'subscription_start_date' => config('pricing.launch_start_date'),
                'subscription_end_date' => config('pricing.launch_end_date'),
                'days_remaining' => 0,
                'purchase_from' => 'free',
                'receipt_id' => null,
                'purchase_token' => null,
                'ios_product_id' => null,
                'android_product_id' => null,
                'is_unlimited' => (bool) ($summary['is_unlimited'] ?? true),
                'can_export_pdf' => true,
                'is_business_user' => false,
            ]));
        }

        // No active subscription (expired or never subscribed)
        return $this->formatCurrentPlanResponse(array_merge($summary, [
            'id' => $userSubPlan ? $userSubPlan->id : null,
            'user_id' => $user->id,
            'user_name' => $user->name,
            'user_email' => $user->email,
            'is_subscribed' => false,
            'is_first_time_user' => $isFirstTimeUser,
            'subscription_type' => 'individual',
            'status' => 0,
            'status_text' => $userSubPlan ? 'Expired' : 'No Active Plan',
            'plan_id' => $planObj ? $planObj->id : null,
            'plan_name' => $planObj ? $planObj->name : null,
            'plan_slug' => $planObj ? $planObj->plan_slug : null,
            'price' => $planObj ? (string) $planObj->price : null,
            'validity' => $planObj ? $planObj->validity : null,
            'validity_type' => $planObj ? $planObj->validity_type : 'month',
            'subscription_start_date' => $userSubPlan && $userSubPlan->subscription_start_date ? Carbon::parse($userSubPlan->subscription_start_date)->format('Y-m-d H:i:s') : null,
            'subscription_end_date' => $userSubPlan && $userSubPlan->subscription_end_date ? Carbon::parse($userSubPlan->subscription_end_date)->format('Y-m-d H:i:s') : null,
            'days_remaining' => 0,
            'purchase_from' => $userSubPlan ? $this->mapPurchaseFrom($userSubPlan->purchase_from) : null,
            'receipt_id' => null,
            'purchase_token' => null,
            'ios_product_id' => $planObj ? $planObj->ios_product_id : null,
            'android_product_id' => $planObj ? $planObj->android_product_id : null,
            'is_unlimited' => false,
            'is_business_user' => false,
        ]));
    }

    /**
     * Refresh active iOS/Android store subscription status (picking latest expires_date_ms and updating status on expiry).
     */
    protected function refreshStoreSubscriptionStatus(UserSubscriptions $userSubPlan): void
    {
        $from = (string) $userSubPlan->purchase_from;

        if ($from === '0' || $from === 'ios') {
            // Prefer modern App Store Server API when original_transaction_id is available
            if (! empty($userSubPlan->original_transaction_id) && $this->appleAppStoreService->isConfiguredForServerApi()) {
                try {
                    $statusRes = $this->appleAppStoreService->getAllSubscriptionStatuses((string) $userSubPlan->original_transaction_id);
                    if ($statusRes['ok'] && ! empty($statusRes['transaction'])) {
                        $latest = $statusRes['transaction'];
                        if (! empty($latest['start_date'])) {
                            $userSubPlan->subscription_start_date = $latest['start_date'];
                        }
                        if (! empty($latest['end_date'])) {
                            $userSubPlan->subscription_end_date = $latest['end_date'];
                            $isRevoked = ! empty($latest['revocation_date']);
                            $userSubPlan->status = (! $isRevoked && Carbon::parse($latest['end_date'])->gte(now())) ? 1 : 0;
                            if ($isRevoked) {
                                $userSubPlan->payment_status = 'refunded';
                            }
                        }
                        $userSubPlan->save();

                        return;
                    }
                } catch (\Exception $e) {
                    Log::warning('[Apple StoreKit 2] Subscription status refresh failed: '.$e->getMessage());
                }
            }

            // Legacy fallback for old StoreKit 1 rows
            if (! empty($userSubPlan->receipt_id)) {
                try {
                    $verification = $this->verifyAppleReceipt($userSubPlan->receipt_id, 3);
                    if ($verification['ok']) {
                        $latest = $this->extractLatestAppleTransaction($verification['decoded']);
                        if ($latest) {
                            if (! empty($latest['start_date'])) {
                                $userSubPlan->subscription_start_date = $latest['start_date'];
                            }
                            if (! empty($latest['end_date'])) {
                                $userSubPlan->subscription_end_date = $latest['end_date'];
                                $userSubPlan->status = Carbon::parse($latest['end_date'])->gte(now()) ? 1 : 0;
                            }
                            $userSubPlan->save();
                        }
                    }
                } catch (\Exception $e) {
                    Log::warning('[Apple In-App] Receipt refresh failed: '.$e->getMessage());
                }
            }
        } elseif (($from === '1' || $from === 'android') && ! empty($userSubPlan->purchase_token)) {
            try {
                $subUrl = config('services.google_play.sub_url');
                $googleAuth = InAppAuthToken::where('identifier', 'google')->first();
                if ($subUrl && $googleAuth) {
                    if (! empty($googleAuth->token_expiry_time) && now()->gt(Carbon::parse($googleAuth->token_expiry_time))) {
                        General::getGoogleAuthRefreshToken();
                        $googleAuth = InAppAuthToken::where('identifier', 'google')->first();
                    }
                    $purchaseResponse = Http::timeout(3)->withHeaders([
                        'Authorization' => 'Bearer '.$googleAuth->access_token,
                        'Content-Type' => 'application/json',
                    ])->get($subUrl.$userSubPlan->purchase_token);

                    if ($purchaseResponse->successful()) {
                        $inAppRes = json_decode($purchaseResponse->body());
                        if ($inAppRes && isset($inAppRes->lineItems[0])) {
                            $lineItem = $inAppRes->lineItems[0];
                            if (! empty($inAppRes->startTime)) {
                                $userSubPlan->subscription_start_date = Carbon::parse($inAppRes->startTime);
                            }
                            if (! empty($lineItem->expiryTime)) {
                                $endDate = Carbon::parse($lineItem->expiryTime);
                                $userSubPlan->subscription_end_date = $endDate;
                                $userSubPlan->status = (($inAppRes->subscriptionState ?? '') === 'SUBSCRIPTION_STATE_ACTIVE' && $endDate->gte(now())) ? 1 : 0;
                            }
                            $userSubPlan->save();
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::warning('[Google In-App] Token refresh failed: '.$e->getMessage());
            }
        }
    }

    /**
     * Format current plan response so individual and business users receive one consistent JSON schema.
     */
    public function formatCurrentPlanResponse($data = [])
    {
        return [
            'id' => $data['id'] ?? null,
            'user_id' => $data['user_id'] ?? null,
            'user_name' => $data['user_name'] ?? null,
            'user_email' => $data['user_email'] ?? null,
            'is_subscribed' => (bool) ($data['is_subscribed'] ?? false),
            'is_first_time_user' => (bool) ($data['is_first_time_user'] ?? false),
            'subscription_type' => $data['subscription_type'] ?? 'individual',
            'scope' => $data['scope'] ?? 'none',
            'pricing_phase' => $data['pricing_phase'] ?? config('pricing.phase', 'post_launch'),
            'status' => isset($data['status']) ? (int) $data['status'] : 0,
            'status_text' => $data['status_text'] ?? 'No Active Plan',
            'plan_id' => $data['plan_id'] ?? null,
            'plan_name' => $data['plan_name'] ?? null,
            'plan_slug' => $data['plan_slug'] ?? null,
            'price' => isset($data['price']) ? (string) $data['price'] : null,
            'currency' => $data['currency'] ?? config('pricing.currency', 'CHF'),
            'validity' => $data['validity'] ?? null,
            'validity_type' => $data['validity_type'] ?? 'month',
            'subscription_start_date' => $data['subscription_start_date'] ?? null,
            'subscription_end_date' => $data['subscription_end_date'] ?? null,
            'days_remaining' => isset($data['days_remaining']) ? (int) $data['days_remaining'] : 0,
            'renewal_reminder_days' => $data['renewal_reminder_days'] ?? null,
            'purchase_from' => $data['purchase_from'] ?? null,
            'receipt_id' => $data['receipt_id'] ?? null,
            'purchase_token' => $data['purchase_token'] ?? null,
            'ios_product_id' => $data['ios_product_id'] ?? null,
            'android_product_id' => $data['android_product_id'] ?? null,

            // Pricing v2 Dual Quotas (Analyses + AI Assistant Questions)
            'analyses_quota' => $data['analyses_quota'] ?? 0,
            'analyses_used' => (int) ($data['analyses_used'] ?? 0),
            'analyses_remaining' => $data['analyses_remaining'] ?? 0,
            'recharge_analyses_total' => (int) ($data['recharge_analyses_total'] ?? 0),
            'recharge_analyses_used' => (int) ($data['recharge_analyses_used'] ?? 0),
            'recharge_analyses_remaining' => (int) ($data['recharge_analyses_remaining'] ?? 0),
            'low_analyses_alert' => (bool) ($data['low_analyses_alert'] ?? false),

            'questions_quota' => $data['questions_quota'] ?? 0,
            'questions_used' => (int) ($data['questions_used'] ?? 0),
            'questions_remaining' => $data['questions_remaining'] ?? 0,
            'recharge_questions_total' => (int) ($data['recharge_questions_total'] ?? 0),
            'recharge_questions_used' => (int) ($data['recharge_questions_used'] ?? 0),
            'recharge_questions_remaining' => (int) ($data['recharge_questions_remaining'] ?? 0),
            'low_questions_alert' => (bool) ($data['low_questions_alert'] ?? false),

            // Backward-compatible quota & entitlement aliases
            'free_analyses_used' => (int) ($data['analyses_used'] ?? 0),
            'free_analyses_remaining' => (int) ($data['analyses_remaining'] ?? 0),
            'paid_credits_remaining' => (int) ($data['recharge_analyses_remaining'] ?? 0),
            'total_analyses_remaining' => $data['analyses_remaining'] ?? null,
            'is_annual' => (bool) ($data['is_annual'] ?? false),
            'can_buy_recharge' => (bool) ($data['can_buy_recharge'] ?? false),
            'is_unlimited' => (bool) ($data['is_unlimited'] ?? false),
            'can_export_pdf' => (bool) ($data['can_export_pdf'] ?? false),
            'full_profiling' => (bool) ($data['full_profiling'] ?? true),

            // Business metadata (null for individual users)
            'is_business_user' => (bool) ($data['is_business_user'] ?? false),
            'is_pilot' => (bool) ($data['is_pilot'] ?? false),
            'business_id' => $data['business_id'] ?? null,
            'business_name' => $data['business_name'] ?? null,
            'business_code' => $data['business_code'] ?? null,
            'user_quota' => isset($data['user_quota']) ? (int) $data['user_quota'] : null,
            'used_quota' => isset($data['used_quota']) ? (int) $data['used_quota'] : null,
        ];
    }

    /**
     * Map purchase_from value to human-readable string.
     */
    protected function mapPurchaseFrom($val): string
    {
        if ($val === 0 || $val === '0' || $val === 'ios') {
            return 'ios';
        }
        if ($val === 1 || $val === '1' || $val === 'android') {
            return 'android';
        }
        if ($val === 'cash' || $val === 2 || $val === '2') {
            return 'cash';
        }
        if ($val === 'stripe') {
            return 'stripe';
        }
        if ($val === 'free') {
            return 'free';
        }

        return (string) ($val ?? 'cash');
    }
}
