<?php

namespace App\Modules\Auth\Services;

use Illuminate\Support\Facades\Hash;

// ponytail: Pure-PHP RFC 6238 TOTP avoids extra Composer dependency
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const RECOVERY_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const DIGITS = 6;

    private const PERIOD = 30;

    public function generateSecret(int $bytes = 20): string
    {
        return $this->base32Encode(random_bytes($bytes));
    }

    public function provisioningUri(string $issuer, string $accountLabel, string $base32Secret): string
    {
        $encodedIssuer = rawurlencode($issuer);
        $encodedLabel = rawurlencode($accountLabel);

        return "otpauth://totp/{$encodedIssuer}:{$encodedLabel}?secret={$base32Secret}&issuer={$encodedIssuer}&algorithm=SHA1&digits=".self::DIGITS.'&period='.self::PERIOD;
    }

    public function currentCode(string $base32Secret, ?int $timestamp = null): string
    {
        $counter = (int) floor(($timestamp ?? time()) / self::PERIOD);
        $binaryKey = $this->base32Decode($base32Secret);
        $binaryCounter = pack('N*', 0, $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $binaryKey, true);
        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $modulo = 10 ** self::DIGITS;

        return str_pad((string) ($value % $modulo), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public function verifyCode(string $base32Secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $normalized = preg_replace('/[\s\-]+/', '', trim($code)) ?? '';
        if (! preg_match('/^\d{'.self::DIGITS.'}$/', $normalized)) {
            return false;
        }

        $baseTime = $timestamp ?? time();
        for ($offset = -$window; $offset <= $window; $offset++) {
            $candidate = $this->currentCode($base32Secret, $baseTime + ($offset * self::PERIOD));
            if (hash_equals($candidate, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    public function generateRecoveryCodes(int $count = 8): array
    {
        $codes = [];
        $maxIndex = strlen(self::RECOVERY_ALPHABET) - 1;

        for ($i = 0; $i < $count; $i++) {
            $raw = '';
            for ($j = 0; $j < 8; $j++) {
                $raw .= self::RECOVERY_ALPHABET[random_int(0, $maxIndex)];
            }
            $codes[] = substr($raw, 0, 4).'-'.substr($raw, 4, 4);
        }

        return $codes;
    }

    /**
     * @param  list<string>  $plainCodes
     * @return list<string>
     */
    public function hashRecoveryCodes(array $plainCodes): array
    {
        return array_map(
            fn (string $code): string => Hash::make($this->normalizeRecoveryCode($code)),
            $plainCodes,
        );
    }

    /**
     * @param  list<string>  $hashedCodes
     * @return list<string>|null
     */
    public function consumeRecoveryCode(array $hashedCodes, string $input): ?array
    {
        $normalized = $this->normalizeRecoveryCode($input);
        if (strlen($normalized) < 6) {
            return null;
        }

        foreach ($hashedCodes as $index => $hash) {
            if (is_string($hash) && Hash::check($normalized, $hash)) {
                unset($hashedCodes[$index]);

                return array_values($hashedCodes);
            }
        }

        return null;
    }

    private function normalizeRecoveryCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    }

    private function base32Encode(string $binary): string
    {
        if ($binary === '') {
            return '';
        }

        $bits = '';
        $length = strlen($binary);
        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($binary[$i])), 8, '0', STR_PAD_LEFT);
        }

        $output = '';
        $bitLength = strlen($bits);
        for ($i = 0; $i < $bitLength; $i += 5) {
            $chunk = substr($bits, $i, 5);
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $output .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $output;
    }

    private function base32Decode(string $secret): string
    {
        $cleaned = strtoupper(preg_replace('/[^A-Z2-7]/', '', $secret) ?? '');
        if ($cleaned === '') {
            return '';
        }

        $bits = '';
        $length = strlen($cleaned);
        for ($i = 0; $i < $length; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $cleaned[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $output = '';
        $bitLength = strlen($bits);
        for ($i = 0; $i + 8 <= $bitLength; $i += 8) {
            $output .= chr((int) bindec(substr($bits, $i, 8)));
        }

        return $output;
    }
}
