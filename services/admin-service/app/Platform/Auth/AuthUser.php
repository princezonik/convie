<?php

namespace App\Platform\Auth;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The signed-in user as auth-service describes them. Not stored locally.
 */
class AuthUser implements Authenticatable
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $email,
        public readonly array $roles,
        public readonly bool $emailVerified,
        public readonly string $token,
    ) {}

    public static function fromArray(array $user, string $token): self
    {
        return new self(
            (int) $user['id'],
            (string) ($user['name'] ?? ''),
            (string) ($user['email'] ?? ''),
            array_values($user['roles'] ?? ['buyer']),
            (bool) ($user['email_verified'] ?? false),
            $token,
        );
    }

    public function hasRole(string ...$roles): bool
    {
        return count(array_intersect($roles, $this->roles)) > 0;
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->roles,
            'email_verified' => $this->emailVerified,
        ];
    }

    public function getAuthIdentifierName(): string { return 'id'; }
    public function getAuthIdentifier(): mixed { return $this->id; }
    public function getAuthPasswordName(): string { return 'password'; }
    public function getAuthPassword(): string { return ''; }
    public function getRememberToken(): ?string { return null; }
    public function setRememberToken($value): void {}
    public function getRememberTokenName(): string { return ''; }
}
