<?php

namespace App\Events;

use App\Models\User;

/** vendor.approved → the owner becomes a vendor_owner. */
class GrantVendorOwnerRole
{
    public function handle(array $data): void
    {
        User::find($data['owner_user_id'] ?? 0)?->changeRoles(['vendor_owner']);
    }
}
