# notification-service

**Owns:** email, SMS and in-app notifications and the contact details needed to send them.
**PRD:** FR-22. Message matrix in [../notifications.md](../notifications.md).

## Data
| Table | Key columns |
|---|---|
| `contacts` | `kind` (`user`, `vendor`), `ref_id`, `owner_user_id`, `name`, `email`, `phone` |
| `notifications` | `user_id` (null for ops), `channel` (`email`, `sms`, `in_app`), `template`, `recipient`, `subject`, `body`, `data`, `status` (`sent`, `failed`), `event_id`, `read_at`, `sent_at`, `error`; unique `(event_id, template, channel, recipient)` |

## Public API — `/api/notifications` (token)
| Method | Path | Notes |
|---|---|---|
| GET | `/` | The user's in-app notifications and `unread` count. |
| POST | `/{id}/read` | Marks one read. |
| POST | `/read-all` | Marks all read. |

## Internal API
| Method | Path | Used by | Notes |
|---|---|---|---|
| POST | `/api/internal/notifications/send` | auth | `{template: verify_email\|password_reset, to: {user_id, email, name}, data}`. Sent immediately. The code or link is not stored. |

## Events
- **Consumes:** every event listed in [../notifications.md](../notifications.md).

## Drivers
Email through Laravel Mail (`MAIL_MAILER`; Mailpit in development). SMS through `SMS_DRIVER`
(`log` or `termii`).
