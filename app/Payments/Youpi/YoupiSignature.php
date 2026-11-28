<?php

namespace App\Payments\Youpi;

/**
 * YouPI-PG webhook signatures (README):
 *   X-Gateway-Signature:    sha256=HMAC-SHA256(secret, rawBody)                hex
 *   X-Gateway-Signature-V2: sha256=HMAC-SHA256(secret, "{timestampMs}.{rawBody}")
 *   X-Gateway-Timestamp:    ms when the delivery was first signed (stable across retries)
 *
 * V2 is preferred when present (it also binds the timestamp). The "sha256="
 * prefix is optional on input. Comparison is constant-time.
 */
class YoupiSignature
{
    public static function sign(string $secret, string $payload): string
    {
        return 'sha256='.hash_hmac('sha256', $payload, $secret);
    }

    public static function verify(string $secret, string $rawBody, ?string $signature, ?string $signatureV2 = null, ?string $timestampMs = null, int $maxAgeMinutes = 120): bool
    {
        if ($secret === '') {
            return false;
        }

        if ($signatureV2 && $timestampMs !== null && ctype_digit($timestampMs)) {
            $ageMs = (int) floor(microtime(true) * 1000) - (int) $timestampMs;
            if ($ageMs > $maxAgeMinutes * 60_000 || $ageMs < -300_000) {
                return false; // too old (or from the future)
            }

            return hash_equals(self::sign($secret, $timestampMs.'.'.$rawBody), self::normalise($signatureV2));
        }

        return $signature !== null && hash_equals(self::sign($secret, $rawBody), self::normalise($signature));
    }

    private static function normalise(string $signature): string
    {
        $signature = strtolower(trim($signature));

        return str_starts_with($signature, 'sha256=') ? $signature : 'sha256='.$signature;
    }
}
