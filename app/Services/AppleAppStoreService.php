<?php

namespace App\Services;

use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use Readdle\AppStoreServerAPI\AppStoreServerAPI;
use Readdle\AppStoreServerAPI\Environment;
use Readdle\AppStoreServerAPI\Exception\HTTPRequestFailed;
use Readdle\AppStoreServerAPI\ResponseBodyV2;
use Readdle\AppStoreServerAPI\StoreKit2Transaction;
use Readdle\AppStoreServerAPI\TransactionInfo;
use Readdle\AppStoreServerAPI\Util\Helper;

class AppleAppStoreService
{
    /**
     * Check whether App Store Server API credentials (.p8 key, key ID, issuer ID, bundle ID) are configured.
     */
    public function isConfiguredForServerApi(): bool
    {
        $issuerId = config('services.apple_iap.issuer_id');
        $keyId = config('services.apple_iap.key_id');
        $bundleId = config('services.apple_iap.bundle_id');

        return ! empty($issuerId) && ! empty($keyId) && ! empty($bundleId) && $this->resolvePrivateKey() !== null;
    }

    /**
     * Verify and decode a StoreKit 2 JWS signed transaction locally using Apple Root CA - G3.
     */
    public function verifySignedTransaction(string $jws): array
    {
        $rootCertPem = $this->resolveRootCertificatePem();
        if (! $rootCertPem) {
            Log::error('[Apple StoreKit 2] Apple Root CA certificate not found.');

            return [
                'ok' => false,
                'message' => 'Apple root certificate is not configured.',
                'transaction' => null,
            ];
        }

        try {
            $decoded = StoreKit2Transaction::createFromJwt($jws, $rootCertPem);
            $payload = $decoded->jsonSerialize();

            $expectedBundleId = config('services.apple_iap.bundle_id');
            $actualBundleId = $payload['bundleId'] ?? null;
            if (empty($expectedBundleId)) {
                if (app()->isProduction() || ! app()->runningUnitTests()) {
                    Log::error('[Apple StoreKit 2] APPLE_IAP_BUNDLE_ID is not configured.');

                    return [
                        'ok' => false,
                        'message' => 'Apple bundle ID is not configured.',
                        'transaction' => null,
                    ];
                }
            } elseif ($actualBundleId !== $expectedBundleId) {
                Log::warning('[Apple StoreKit 2] Bundle ID mismatch.', [
                    'expected' => $expectedBundleId,
                    'actual' => $actualBundleId,
                ]);

                return [
                    'ok' => false,
                    'message' => 'Apple transaction bundle ID does not match this app.',
                    'transaction' => null,
                ];
            }

            return [
                'ok' => true,
                'message' => 'Verified.',
                'transaction' => $this->normalizeTransactionPayload($payload),
                'raw_body' => json_encode($payload),
            ];
        } catch (Exception $e) {
            Log::warning('[Apple StoreKit 2] JWS transaction verification failed: '.$e->getMessage());

            return [
                'ok' => false,
                'message' => 'Invalid Apple signed transaction.',
                'transaction' => null,
            ];
        }
    }

    /**
     * Fetch and verify a transaction from Apple's App Store Server API by transactionId.
     * Automatically falls back to Sandbox if Production returns 404 (for App Review).
     */
    public function getTransactionInfo(string $transactionId): array
    {
        if (! $this->isConfiguredForServerApi()) {
            Log::error('[Apple StoreKit 2] App Store Server API credentials are not configured.');

            return [
                'ok' => false,
                'message' => 'Apple App Store Server API is not configured.',
                'transaction' => null,
            ];
        }

        $primaryEnv = $this->resolvePrimaryEnvironment();
        $allowSandboxFallback = $primaryEnv !== Environment::PRODUCTION
            || (bool) config('services.apple_iap.allow_sandbox_in_production', false);
        $envsToTry = ($primaryEnv === Environment::PRODUCTION && $allowSandboxFallback)
            ? [Environment::PRODUCTION, Environment::SANDBOX]
            : [$primaryEnv];

        $lastError = 'Unable to verify transaction with App Store Server API.';

        foreach ($envsToTry as $env) {
            try {
                $api = $this->makeClient($env);
                $response = $api->getTransactionInfo($transactionId);
                $txInfo = $response->getTransactionInfo();

                $expectedBundleId = config('services.apple_iap.bundle_id');
                if (empty($expectedBundleId)) {
                    if (app()->isProduction() || ! app()->runningUnitTests()) {
                        return [
                            'ok' => false,
                            'message' => 'Apple bundle ID is not configured.',
                            'transaction' => null,
                        ];
                    }
                } elseif ($txInfo->getBundleId() !== $expectedBundleId) {
                    return [
                        'ok' => false,
                        'message' => 'Apple transaction bundle ID does not match this app.',
                        'transaction' => null,
                    ];
                }

                $normalized = $this->normalizeTransactionInfo($txInfo);

                return [
                    'ok' => true,
                    'message' => 'Verified.',
                    'transaction' => $normalized,
                    'environment' => $normalized['environment'],
                    'raw_body' => json_encode($txInfo->jsonSerialize()),
                ];
            } catch (HTTPRequestFailed $e) {
                $lastError = $e->getMessage();
                // Retry sandbox only if production returned 404 (transaction not found in production)
                if ($env === Environment::PRODUCTION && (int) $e->getCode() === 404) {
                    continue;
                }
                Log::warning('[Apple StoreKit 2] getTransactionInfo failed.', [
                    'env' => $env,
                    'code' => $e->getCode(),
                    'error' => $e->getMessage(),
                ]);
                break;
            } catch (Exception $e) {
                $lastError = $e->getMessage();
                Log::warning('[Apple StoreKit 2] getTransactionInfo exception: '.$e->getMessage(), [
                    'env' => $env,
                ]);
                break;
            }
        }

        return [
            'ok' => false,
            'message' => 'Apple transaction verification failed.',
            'error' => $lastError,
            'transaction' => null,
        ];
    }

    /**
     * Fetch the latest subscription status from App Store Server API using originalTransactionId.
     * Automatically falls back to Sandbox if Production returns 404.
     */
    public function getAllSubscriptionStatuses(string $originalTransactionId): array
    {
        if (! $this->isConfiguredForServerApi()) {
            return [
                'ok' => false,
                'message' => 'Apple App Store Server API is not configured.',
                'transaction' => null,
                'status_code' => null,
            ];
        }

        $primaryEnv = $this->resolvePrimaryEnvironment();
        $allowSandboxFallback = $primaryEnv !== Environment::PRODUCTION
            || (bool) config('services.apple_iap.allow_sandbox_in_production', false);
        $envsToTry = ($primaryEnv === Environment::PRODUCTION && $allowSandboxFallback)
            ? [Environment::PRODUCTION, Environment::SANDBOX]
            : [$primaryEnv];

        foreach ($envsToTry as $env) {
            try {
                $api = $this->makeClient($env);
                $response = $api->getAllSubscriptionStatuses($originalTransactionId);

                $latestItem = null;
                $maxExpires = -1;

                foreach ($response->getData() as $group) {
                    foreach ($group->getLastTransactions() as $item) {
                        $tx = $item->getTransactionInfo();
                        $expires = $tx->getExpiresDate() ?? $tx->getPurchaseDate();
                        if ($expires >= $maxExpires) {
                            $maxExpires = $expires;
                            $latestItem = $item;
                        }
                    }
                }

                if (! $latestItem) {
                    return [
                        'ok' => false,
                        'message' => 'No subscription transactions found.',
                        'transaction' => null,
                        'status_code' => null,
                    ];
                }

                $txInfo = $latestItem->getTransactionInfo();
                $normalized = $this->normalizeTransactionInfo($txInfo);

                return [
                    'ok' => true,
                    'message' => 'Verified.',
                    'transaction' => $normalized,
                    'status_code' => $latestItem->getStatus(),
                    'environment' => $normalized['environment'],
                    'raw_body' => json_encode($txInfo->jsonSerialize()),
                ];
            } catch (HTTPRequestFailed $e) {
                if ($env === Environment::PRODUCTION && (int) $e->getCode() === 404) {
                    continue;
                }
                Log::warning('[Apple StoreKit 2] getAllSubscriptionStatuses failed.', [
                    'env' => $env,
                    'code' => $e->getCode(),
                    'error' => $e->getMessage(),
                ]);
                break;
            } catch (Exception $e) {
                Log::warning('[Apple StoreKit 2] getAllSubscriptionStatuses exception: '.$e->getMessage(), [
                    'env' => $env,
                ]);
                break;
            }
        }

        return [
            'ok' => false,
            'message' => 'Unable to refresh Apple subscription status.',
            'transaction' => null,
            'status_code' => null,
        ];
    }

    /**
     * Verify and decode an App Store Server Notifications V2 signedPayload JWS.
     */
    public function verifyAndDecodeNotificationV2(string $signedPayload): array
    {
        $rootCertPem = $this->resolveRootCertificatePem();
        if (! $rootCertPem) {
            Log::error('[Apple Webhook V2] Apple Root CA certificate not found.');

            return [
                'ok' => false,
                'message' => 'Apple root certificate is not configured.',
                'notification' => null,
            ];
        }

        try {
            $body = ResponseBodyV2::createFromSignedPayload($signedPayload, $rootCertPem);
            $meta = $body->getAppMetadata();

            $expectedBundleId = config('services.apple_iap.bundle_id');
            if (empty($expectedBundleId)) {
                if (app()->isProduction() || ! app()->runningUnitTests()) {
                    Log::error('[Apple Webhook V2] APPLE_IAP_BUNDLE_ID is not configured.');

                    return [
                        'ok' => false,
                        'message' => 'Apple bundle ID is not configured.',
                        'notification' => null,
                    ];
                }
            } elseif ($meta->getBundleId() !== $expectedBundleId) {
                Log::warning('[Apple Webhook V2] Bundle ID mismatch.', [
                    'expected' => $expectedBundleId,
                    'actual' => $meta->getBundleId(),
                ]);

                return [
                    'ok' => false,
                    'message' => 'Bundle ID mismatch.',
                    'notification' => null,
                ];
            }

            $txInfo = $meta->getTransactionInfo();
            $transaction = $txInfo ? $this->normalizeTransactionInfo($txInfo) : null;

            return [
                'ok' => true,
                'message' => 'Verified.',
                'notification' => [
                    'notification_type' => $body->getNotificationType(),
                    'subtype' => $body->getSubtype(),
                    'notification_uuid' => $body->getNotificationUUID(),
                    'environment' => strtolower($meta->getEnvironment()),
                    'bundle_id' => $meta->getBundleId(),
                    'transaction' => $transaction,
                    'raw_body' => json_encode($body->jsonSerialize()),
                ],
            ];
        } catch (Exception $e) {
            Log::warning('[Apple Webhook V2] Verification failed: '.$e->getMessage());

            return [
                'ok' => false,
                'message' => 'Invalid App Store Server Notification signature.',
                'notification' => null,
            ];
        }
    }

    protected function makeClient(string $environment): AppStoreServerAPI
    {
        return new AppStoreServerAPI(
            $environment,
            (string) config('services.apple_iap.issuer_id'),
            (string) config('services.apple_iap.bundle_id'),
            (string) config('services.apple_iap.key_id'),
            (string) $this->resolvePrivateKey()
        );
    }

    protected function resolvePrimaryEnvironment(): string
    {
        $configured = strtolower((string) config('services.apple_iap.environment', 'sandbox'));

        return $configured === 'production' ? Environment::PRODUCTION : Environment::SANDBOX;
    }

    protected function resolvePrivateKey(): ?string
    {
        $inlineKey = config('services.apple_iap.private_key');
        if (! empty($inlineKey)) {
            return str_replace('\n', "\n", $inlineKey);
        }

        $path = config('services.apple_iap.private_key_path');
        if (empty($path)) {
            return null;
        }

        $fullPath = is_file($path) ? $path : base_path($path);
        if (! is_file($fullPath)) {
            return null;
        }

        $contents = file_get_contents($fullPath);

        return $contents !== false && trim($contents) !== '' ? $contents : null;
    }

    protected function resolveRootCertificatePem(): ?string
    {
        $path = config('services.apple_iap.root_cert_path', storage_path('certs/apple/AppleRootCA-G3.cer'));
        if (empty($path)) {
            return null;
        }

        $fullPath = is_file($path) ? $path : base_path($path);
        if (! is_file($fullPath)) {
            return null;
        }

        $raw = file_get_contents($fullPath);
        if ($raw === false || $raw === '') {
            return null;
        }

        return str_contains($raw, 'BEGIN CERTIFICATE') ? $raw : Helper::toPEM($raw);
    }

    protected function normalizeTransactionInfo(TransactionInfo $txInfo): array
    {
        return $this->normalizeTransactionPayload($txInfo->jsonSerialize());
    }

    protected function normalizeTransactionPayload(array $payload): array
    {
        $startDate = ! empty($payload['purchaseDate'])
            ? Carbon::createFromTimestampMs((int) $payload['purchaseDate'])
            : now();

        $endDate = ! empty($payload['expiresDate'])
            ? Carbon::createFromTimestampMs((int) $payload['expiresDate'])
            : null;

        $revocationDate = ! empty($payload['revocationDate'])
            ? Carbon::createFromTimestampMs((int) $payload['revocationDate'])
            : null;

        return [
            'product_id' => $payload['productId'] ?? null,
            'transaction_id' => isset($payload['transactionId']) ? (string) $payload['transactionId'] : null,
            'original_transaction_id' => isset($payload['originalTransactionId']) ? (string) $payload['originalTransactionId'] : null,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'revocation_date' => $revocationDate,
            'environment' => strtolower((string) ($payload['environment'] ?? 'sandbox')),
            'type' => $payload['type'] ?? null,
            'bundle_id' => $payload['bundleId'] ?? null,
        ];
    }
}
