<?php

namespace App\Events;

use App\Models\VendorProjection;

/** vendor.approved → remember which user owns which vendor. */
class SyncVendor
{
    public function handle(array $data): void
    {
        VendorProjection::updateOrCreate(['vendor_id' => $data['vendor_id']], [
            'owner_user_id' => $data['owner_user_id'],
            'name' => $data['business_name'],
        ]);
    }
}
