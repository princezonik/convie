<?php

namespace App\Events;

use App\Models\UserProfile;

/** user.registered → a profile row with the user's name. */
class CreateProfile
{
    public function handle(array $data): void
    {
        UserProfile::updateOrCreate(['user_id' => $data['user_id']], ['name' => $data['name'] ?? null]);
    }
}
