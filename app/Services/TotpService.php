<?php

namespace App\Services;

class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Generate a cryptographically random Base32 TOTP secret.
     */
    public function generateSecret(int $length = 32): string
    {
        $secret = '';
        $maxIndex = strlen(self::BASE32_ALPHABET) - 1;

        for ($i = 0; $i < $length; $i++) {
            $secret .= self::BASE32_ALPHABET[random_int(0, $maxIndex)];
        }

        return $secret;
    }

    /**
     * Build an otpauth:// URI compatible with Google Authenticator, Authy, etc.
     */
    public function getOtpAuthUri(string $issuer, string $accountLabel, string $secret): string
    {
        $encodedIssuer = rawurlencode($issuer);
        $encodedLabel = rawurlencode($issuer . ':' . $accountLabel);

        return "otpauth://totp/{$encodedLabel}?secret={$secret}&issuer={$encodedIssuer}&algorithm=SHA1&digits=6&period=30";
    }

    /**
     * Verify a 6-digit TOTP code within the allowed time-step drift window.
     */
    public function verifyCode(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $normalizedCode = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', (string) $normalizedCode)) {
            return false;
        }

        $time = $timestamp ?? time();
        $currentStep = (int) floor($time / 30);

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = $this->generateCodeForStep($secret, $currentStep + $offset);
            if (hash_equals($expected, $normalizedCode)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate a 6-digit TOTP code for a given timestamp.
     */
    public function getCode(string $secret, ?int $timestamp = null): string
    {
        $time = $timestamp ?? time();
        $step = (int) floor($time / 30);

        return $this->generateCodeForStep($secret, $step);
    }

    private function generateCodeForStep(string $secret, int $step): string
    {
        $key = $this->base32Decode($secret);
        $binaryStep = pack('N*', 0) . pack('N*', $step);
        $hash = hash_hmac('sha1', $binaryStep, $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        $otp = $truncated % 1000000;

        return str_pad((string) $otp, 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret));
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        $len = strlen($secret);
        for ($i = 0; $i < $len; $i++) {
            $val = strpos(self::BASE32_ALPHABET, $secret[$i]);
            if ($val === false) {
                continue;
            }

            $buffer = ($buffer << 5) | $val;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}

