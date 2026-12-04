<?php

namespace App\Platform\Support;

/**
 * Money is stored as integer minor units plus an ISO 4217 code.
 * Every currency Convie supports has two decimal places.
 */
class Money
{
    public const SYMBOLS = ['NGN' => '₦', 'GHS' => 'GH₵', 'KES' => 'KSh ', 'GBP' => '£', 'EUR' => '€', 'USD' => '$'];

    public static function format(int $minor, string $currency): string
    {
        $sign = $minor < 0 ? '-' : '';

        return $sign.(self::SYMBOLS[$currency] ?? $currency.' ').number_format(abs($minor) / 100, 2);
    }

    /** "2500.50" → 250050 */
    public static function toMinor(string|int|float $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
