<?php

namespace App\Webhooks;

/**
 * Webhook signatures, in the scheme popularised by Stripe:
 *
 *     StablePay-Signature: t=1764288000,v1=<hex HMAC-SHA256 of "1764288000.<raw body>">
 *
 * Signing the timestamp together with the body lets receivers reject replays of old
 * deliveries; comparing in constant time avoids leaking the signature byte by byte.
 */
final class Signature
{
    public const HEADER = 'StablePay-Signature';

    public static function header(string $secret, int $timestamp, string $body): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }

    public static function verify(string $secret, string $header, string $body, int $now, int $toleranceSeconds = 300): bool
    {
        $parts = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }
        if (! isset($parts['t'], $parts['v1']) || ! ctype_digit($parts['t'])) {
            return false;
        }
        if (abs($now - (int) $parts['t']) > $toleranceSeconds) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', "{$parts['t']}.{$body}", $secret), $parts['v1']);
    }
}
