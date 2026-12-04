<?php

namespace App\Events;

use App\Models\VendorProjection;

/** vendor.approved / suspended / reinstated → keep the local vendor copy current. */
class SyncVendor
{
    public function handle(array $data, array $envelope): void
    {
        $status = match ($envelope['type']) {
            'vendor.suspended' => 'suspended',
            default => 'approved',
        };

        $vendor = VendorProjection::find($data['vendor_id']);

        $attributes = array_filter([
            'owner_user_id' => $data['owner_user_id'] ?? $vendor?->owner_user_id,
            'name' => $data['business_name'] ?? $vendor?->name,
            'slug' => $data['slug'] ?? $vendor?->slug,
            'country' => $data['country'] ?? $vendor?->country,
            'currency' => $data['currency'] ?? $vendor?->currency,
        ], fn ($v) => $v !== null);

        VendorProjection::updateOrCreate(['vendor_id' => $data['vendor_id']], $attributes + ['status' => $status]);
    }
}
