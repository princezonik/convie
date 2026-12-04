# auth-service

**Owns:** users, credentials, roles, API tokens, email-verification codes, password resets.
**PRD:** FR-01 (roles), FR-02 (verification, password reset). TOTP 2FA is not in this build.

## Data
| Table | Key columns |
|---|---|
| `users` | `id`, `name`, `email` (unique), `password`, `roles` (JSON, default `["buyer"]`), `email_verified_at` |
| `verification_codes` | `user_id`, `purpose` (`email`), `code_hash`, `expires_at`, `attempts` |
| `password_reset_tokens` | `email`, `token` (hashed), `created_at` |
| `personal_access_tokens` | Sanctum tokens; expiry from `SANCTUM_EXPIRATION` |

## Public API — `/api/auth`
| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/register` | — | 10/min per IP. Creates a buyer, publishes `user.registered`, sends `verify_email`. |
| POST | `/login` | — | 5/min per IP. Returns a bearer token and the user with roles. |
| GET | `/user` | token | Current user with roles and `email_verified`. |
| POST | `/logout` | token | Revokes the current token. |
| POST | `/email/verify` | token | `{code}`. 6 digits, 30 min, 5 attempts. |
| POST | `/email/resend` | token | 3/min. Issues a new code. |
| POST | `/password/forgot` | — | `{email}`. 5/min. Always `200`, so it never reveals whether an email exists. |
| POST | `/password/reset` | — | `{email, token, password, password_confirmation}`. Revokes all the user's tokens. |

## Internal API — `/api/internal/auth`
| Method | Path | Used by | Notes |
|---|---|---|---|
| GET | `/validate` | every service | Bearer token in → `{authenticated, user: {id, name, email, roles, email_verified}}`. |
| GET | `/users/{id}` | admin | Basic user record. |
| POST | `/users/{id}/roles` | admin | `{add: [], remove: []}`. Cannot remove `buyer`. |

## Events
- **Publishes:** `user.registered`.
- **Consumes:** `vendor.approved` → adds `vendor_owner` to the owner's roles.

## Secrets kept off the bus
Verification codes and reset tokens go to notification-service through
`POST /api/internal/notifications/send`, never as events.

## Operations
- `php artisan user:grant-role {email} {role}` — bootstrap the first admin.
