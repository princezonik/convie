<?php

namespace App\Events;

use App\Models\VendorProjection;

/** vendor.approved / suspended / reinstated. */
class SyncVendor
{
    public function handle(array $data, array $envelope): void
    {
        $vendor = VendorProjection::find($data['vendor_id']) ?? new VendorProjection(['vendor_id' => $data['vendor_id']]);

        $vendor->fill(array_filter([
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'name' => $data['business_name'] ?? null,
            'currency' => $data['currency'] ?? null,
            'approved_at' => $data['approved_at'] ?? null,
        ], fn ($v) => $v !== null));

        $vendor->suspended = $envelope['type'] === 'vendor.suspended';
        $vendor->save();
    }
}
