<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\BusinessActivityLog;

class ActivityLogAnonymizer
{
    /**
     * Build a deterministic anonymous identifier for a deleted account.
     */
    public static function anonymousLabel(?string $email = null, ?int $id = null): string
    {
        $seed = strtolower(trim((string) $email)).'|'.($id ?? '');

        return 'Deleted User #'.substr(hash('sha256', $seed), 0, 8);
    }

    /**
     * Replace personal details (name, email, phone) of a deleted user across admin and business activity logs.
     */
    public static function anonymize(
        ?string $email,
        ?string $fullName = null,
        ?int $id = null,
        ?int $actorId = null,
        ?string $phone = null
    ): string {
        $anonLabel = static::anonymousLabel($email, $id);
        $rawCandidates = [
            $email ? trim($email) : null,
            $email ? strtolower(trim($email)) : null,
            $fullName ? trim($fullName) : null,
            $phone ? trim($phone) : null,
        ];

        $needles = [];
        foreach ($rawCandidates as $candidate) {
            if ($candidate === null || mb_strlen($candidate) < 3) {
                continue;
            }
            $needles[] = $candidate;
            $jsonEscaped = trim((string) json_encode($candidate, JSON_UNESCAPED_SLASHES), '"');
            if ($jsonEscaped !== '' && $jsonEscaped !== $candidate) {
                $needles[] = $jsonEscaped;
            }
        }
        $needles = array_values(array_unique($needles));

        if (empty($needles) && $actorId === null) {
            return $anonLabel;
        }

        // 1. Anonymize AdminActivityLog
        $adminQuery = AdminActivityLog::query();
        $adminQuery->where(function ($q) use ($needles, $actorId): void {
            if ($actorId !== null) {
                $q->orWhere('admin_id', $actorId);
            }
            foreach ($needles as $needle) {
                $q->orWhere('description', 'like', "%{$needle}%")
                    ->orWhere('data', 'like', "%{$needle}%");
            }
        });

        $adminQuery->chunkById(200, function ($logs) use ($needles, $anonLabel, $actorId): void {
            foreach ($logs as $log) {
                $changed = false;

                if ($actorId !== null && (int) $log->admin_id === $actorId) {
                    $log->admin_id = null;
                    $log->ip_address = null;
                    $changed = true;
                }

                if (! empty($log->description)) {
                    $updatedDesc = str_ireplace($needles, $anonLabel, $log->description);
                    if ($updatedDesc !== $log->description) {
                        $log->description = $updatedDesc;
                        $changed = true;
                    }
                }

                if (! empty($log->data)) {
                    $updatedData = static::scrubData($log->data, $needles, $anonLabel);
                    if ($updatedData !== $log->data) {
                        $log->data = $updatedData;
                        $changed = true;
                    }
                }

                if ($changed) {
                    $log->save();
                }
            }
        });

        // 2. Anonymize BusinessActivityLog
        $businessQuery = BusinessActivityLog::query();
        $businessQuery->where(function ($q) use ($needles, $actorId): void {
            if ($actorId !== null) {
                $q->orWhere('actor_id', $actorId);
            }
            foreach ($needles as $needle) {
                $q->orWhere('actor_name', 'like', "%{$needle}%")
                    ->orWhere('description', 'like', "%{$needle}%")
                    ->orWhere('data', 'like', "%{$needle}%");
            }
        });

        $businessQuery->chunkById(200, function ($logs) use ($needles, $anonLabel, $actorId): void {
            foreach ($logs as $log) {
                $changed = false;

                if ($actorId !== null && (int) $log->actor_id === $actorId) {
                    $log->actor_id = null;
                    $log->actor_name = $anonLabel;
                    $log->ip_address = null;
                    $changed = true;
                } elseif (! empty($log->actor_name) && str_ireplace($needles, $anonLabel, $log->actor_name) !== $log->actor_name) {
                    $log->actor_name = $anonLabel;
                    $changed = true;
                }

                if (! empty($log->description)) {
                    $updatedDesc = str_ireplace($needles, $anonLabel, $log->description);
                    if ($updatedDesc !== $log->description) {
                        $log->description = $updatedDesc;
                        $changed = true;
                    }
                }

                if (! empty($log->data)) {
                    $updatedData = static::scrubData($log->data, $needles, $anonLabel);
                    if ($updatedData !== $log->data) {
                        $log->data = $updatedData;
                        $changed = true;
                    }
                }

                if ($changed) {
                    $log->save();
                }
            }
        });

        return $anonLabel;
    }

    private static function scrubData(mixed $data, array $needles, string $anonLabel): mixed
    {
        if (is_string($data)) {
            return str_ireplace($needles, $anonLabel, $data);
        }

        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = static::scrubData($value, $needles, $anonLabel);
            }
        }

        return $data;
    }
}
