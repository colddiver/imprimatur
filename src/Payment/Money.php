<?php
declare(strict_types=1);

namespace App\Payment;

use Cake\Core\Configure;
use NumberFormatter;

/**
 * Amounts as Stripe gives them (in the currency's smallest unit: cents, or yen for zero-decimal
 * currencies), written for people: "CA$5", "€2.50".
 */
final class Money
{
    /**
     * Currencies Stripe counts in whole units.
     */
    private const ZERO_DECIMAL = [
        'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
    ];

    public static function format(int $amount, string $currency): string
    {
        $currency = strtolower($currency);
        $value = in_array($currency, self::ZERO_DECIMAL, true) ? (float)$amount : (float)$amount / 100;
        $formatter = new NumberFormatter((string)Configure::read('App.defaultLocale', 'en_US'), NumberFormatter::CURRENCY);
        if (floor($value) === $value) {
            $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 0);
            $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 0);
        }
        $text = $formatter->formatCurrency($value, strtoupper($currency));

        return $text === false ? sprintf('%s %s', number_format($value, 2), strtoupper($currency)) : $text;
    }
}
