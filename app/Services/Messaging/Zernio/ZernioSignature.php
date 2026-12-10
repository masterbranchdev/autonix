<?php

declare(strict_types=1);

namespace App\Services\Messaging\Zernio;

final class ZernioSignature
{
    /**
     * `X-Late-Signature` (legacy `X-Zernio-Signature`) is the lowercase hex HMAC-SHA256 of the raw body keyed by our secret.
     */
    public static function isValid(string $rawBody, ?string $signature, ?string $secret): bool
    {
        if ($secret === null || $secret === '' || $signature === null || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), strtolower(trim($signature)));
    }

    /**
     * Valid for any of several secrets: during a rotation the old one keeps working until the new one is everywhere.
     * Fails closed with no secrets.
     *
     * @param  list<string|null>  $secrets
     */
    public static function isValidForAny(string $rawBody, ?string $signature, array $secrets): bool
    {
        foreach ($secrets as $secret) {
            if (self::isValid($rawBody, $signature, $secret)) {
                return true;
            }
        }

        return false;
    }
}
