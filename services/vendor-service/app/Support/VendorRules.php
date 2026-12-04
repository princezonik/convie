<?php

namespace App\Support;

/**
 * Country rules from the PRD: settlement currency, KYC IDs and payout methods.
 */
class VendorRules
{
    public const COUNTRIES = ['NG', 'GH', 'KE'];

    public const CURRENCY = ['NG' => 'NGN', 'GH' => 'GHS', 'KE' => 'KES'];

    public const KYC = [
        'NG' => ['bvn' => '/^\d{11}$/', 'nin' => '/^\d{11}$/'],
        'GH' => ['ghana_card' => '/^GHA-\d{9}-\d$/'],
        'KE' => ['kra_pin' => '/^[A-Z]\d{9}[A-Z]$/'],
    ];

    public const PAYOUT_METHODS = [
        'NG' => ['bank'],
        'GH' => ['bank', 'mobile_money'],
        'KE' => ['bank', 'mobile_money'],
    ];

    public const MOBILE_MONEY_PROVIDERS = [
        'GH' => ['mtn', 'vodafone', 'airteltigo'],
        'KE' => ['mpesa', 'airtel'],
    ];

    public static function kycTypes(?string $country): array
    {
        return array_keys(self::KYC[$country] ?? []);
    }

    public static function kycPattern(?string $country, ?string $type): ?string
    {
        return self::KYC[$country][$type] ?? null;
    }
}
