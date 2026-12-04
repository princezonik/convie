# user-service

**Owns:** user profiles (phone, avatar, bio). Identity stays in auth-service.

## Data
| Table | Key columns |
|---|---|
| `user_profiles` | `user_id` (unique, from auth), `name`, `phone`, `avatar`, `bio` |

## Public API — `/api/users`
| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/me` | token | Creates an empty profile on first call if the event has not arrived yet. |
| PATCH | `/me` | token | `{phone?, avatar?, bio?}`. Phone in E.164 (`+234…`). |
| GET | `/test` | — | Health check. |

## Events
- **Consumes:** `user.registered` → creates the profile with the user's name.
