<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = ['buyer', 'vendor_owner', 'vendor_staff', 'admin', 'finance'];

    protected $attributes = ['roles' => '["buyer"]'];

    protected $appends = ['email_verified'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'roles' => 'array',
        ];
    }

    public function getEmailVerifiedAttribute(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roles ?? [], true);
    }

    public function changeRoles(array $add = [], array $remove = []): void
    {
        $remove = array_diff($remove, ['buyer']); // everyone stays a buyer
        $roles = array_values(array_unique(array_diff(array_merge($this->roles ?? ['buyer'], $add), $remove)));
        sort($roles);

        $this->roles = $roles;
        $this->save();
    }

    /** The user as other services see them. */
    public function toIdentity(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->roles ?? ['buyer'],
            'email_verified' => $this->email_verified,
        ];
    }
}
