<?php

namespace App\Events;

use App\Gateways\GatewayManager;
use App\Models\VendorSubaccount;
use App\Platform\Http\Internal;

/**
 * vendor.approved → a subaccount on the vendor's primary gateway (FR-05).
 * Kept ready for gateway split settlement later (decision D5).
 */
class CreateVendorSubaccount
{
    public function __construct(private readonly GatewayManager $gateways) {}

    public function handle(array $data): void
    {
        $gateway = $this->gateways->routeFor($data['country'])[0] ?? null;

        if (! $gateway) {
            logger()->warning('No gateway configured; skipping vendor subaccount.', ['vendor_id' => $data['vendor_id']]);

            return;
        }

        if (VendorSubaccount::where('vendor_id', $data['vendor_id'])->where('gateway', $gateway)->exists()) {
            return;
        }

        $destination = Internal::call('vendor', fn ($http) => $http->get("/api/internal/vendors/{$data['vendor_id']}/payout-destination"))->json('data');
        $code = $this->gateways->get($gateway)->createSubaccount($destination, config('payments.subaccount_commission_percent'));

        if ($code) {
            VendorSubaccount::create(['vendor_id' => $data['vendor_id'], 'gateway' => $gateway, 'subaccount_code' => $code]);
        }
    }
}
