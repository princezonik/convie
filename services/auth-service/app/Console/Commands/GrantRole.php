<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class GrantRole extends Command
{
    protected $signature = 'user:grant-role {email} {role}';

    protected $description = 'Give a user a role (use this to create the first admin)';

    public function handle(): int
    {
        if (! in_array($this->argument('role'), User::ROLES, true)) {
            $this->error('Role must be one of: '.implode(', ', User::ROLES));

            return self::FAILURE;
        }

        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $user->changeRoles([$this->argument('role')]);
        $this->info("{$user->email} now has: ".implode(', ', $user->roles));

        return self::SUCCESS;
    }
}
