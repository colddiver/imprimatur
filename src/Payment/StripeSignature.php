<?php
declare(strict_types=1);

namespace App\Payment;

/**
 * Checks the Stripe-Signature header of a webhook delivery: an HMAC-SHA256 of "<t>.<body>" under
 * the endpoint's signing secret (whsec_…), as Stripe documents it, with a five-minute window
 * against replays.
 */
final class StripeSignature
{
    public const TOLERANCE = 300;

    /**
     * Null when the delivery is genuine, else why it isn't.
     */
    public static function problem(string $payload, string $header, string $secret, ?int $now = null): ?string
    {
        if ($secret === '') {
            return 'STRIPE_WEBHOOK_SECRET isn\'t set';
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($name === 't' && ctype_digit($value)) {
                $timestamp = (int)$value;
            } elseif ($name === 'v1') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || $signatures === []) {
            return 'no signature';
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        $valid = array_filter($signatures, fn(string $s): bool => hash_equals($expected, $s));
        if ($valid === []) {
            return 'the signature doesn\'t match (is STRIPE_WEBHOOK_SECRET the secret of this endpoint?)';
        }
        if (abs(($now ?? time()) - $timestamp) > self::TOLERANCE) {
            return 'the signature is too old';
        }

        return null;
    }

    /**
     * A header as Stripe would send it, for tests and local trials.
     */
    public static function header(string $payload, string $secret, ?int $now = null): string
    {
        $t = $now ?? time();

        return sprintf('t=%d,v1=%s', $t, hash_hmac('sha256', $t . '.' . $payload, $secret));
    }
}
