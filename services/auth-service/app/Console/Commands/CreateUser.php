<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class CreateUser extends Command
{
    protected $signature = 'user:create {email} {name} {password} {--role=* : Extra roles, e.g. --role=admin} {--verified : Mark the email verified}';

    protected $description = 'Create a user directly (bootstrap admins and test accounts)';

    public function handle(): int
    {
        if (User::where('email', $this->argument('email'))->exists()) {
            $this->error('A user with that email already exists.');

            return self::FAILURE;
        }

        $invalid = array_diff($this->option('role'), User::ROLES);
        if ($invalid) {
            $this->error('Unknown role: '.implode(', ', $invalid));

            return self::FAILURE;
        }

        $user = User::create(['name' => $this->argument('name'), 'email' => $this->argument('email'), 'password' => $this->argument('password')]);
        $user->changeRoles($this->option('role'));

        if ($this->option('verified')) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $this->info("Created {$user->email} with roles: ".implode(', ', $user->roles));

        return self::SUCCESS;
    }
}
