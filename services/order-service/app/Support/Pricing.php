<?php

namespace App\Support;

/**
 * FX conversion and commission. All amounts are integer minor units;
 * every supported currency has two decimal places.
 */
class Pricing
{
    public function buyerCurrency(string $country): ?string
    {
        return config('checkout.country_currency')[$country] ?? null;
    }

    /** @return array{rate: string, spread: string} vendor currency → buyer currency */
    public function quote(string $from, string $to): array
    {
        if ($from === $to) {
            return ['rate' => '1', 'spread' => '0'];
        }

        $perUsd = config('fx.per_usd');
        abort_unless(isset($perUsd[$from], $perUsd[$to]), 422, "We cannot price {$from} in {$to} yet.");

        $spread = (float) config('fx.spread');
        $rate = ($perUsd[$to] / $perUsd[$from]) * (1 + $spread);

        return ['rate' => number_format($rate, 10, '.', ''), 'spread' => number_format($spread, 4, '.', '')];
    }

    /** Converted and rounded up, so Convie never under-collects. */
    public function convert(int $minor, string $rate): int
    {
        return $rate === '1' ? $minor : (int) ceil(round($minor * (float) $rate, 6));
    }

    public function commission(int $subtotalMinor, ?string $category): int
    {
        $rate = config('checkout.commission.categories')[$category] ?? config('checkout.commission.default');

        return (int) round($subtotalMinor * $rate);
    }

    public function shipping(string $vendorCurrency): int
    {
        return (int) (config('checkout.shipping_minor')[$vendorCurrency] ?? 0);
    }
}
