# Notifications

Owned by notification-service. Every message is recorded in its `notifications` table with its
channel, template, status and attempts, and shows in the recipient's in-app list.

## Channels

| Channel | Driver (dev) | Driver (production) | Config |
|---|---|---|---|
| Email | Mailpit (view at http://localhost:8025) | SMTP or a transactional provider | `MAIL_*` |
| SMS | `log` (written to the service log) | `termii` (Nigeria, Ghana, Kenya) | `SMS_DRIVER`, `TERMII_API_KEY`, `TERMII_SENDER_ID` |
| In-app | Always on | Always on | — |

SMS is sent only where it is time-critical for the recipient and only when a phone number is known.

## Messages

| Template | Trigger | Recipient | Email | SMS | In-app |
|---|---|---|---|---|---|
| `verify_email` | auth → internal send | New user | ✓ (6-digit code, 30 min) | | |
| `password_reset` | auth → internal send | User | ✓ (reset link, 60 min) | | |
| `welcome` | `user.registered` | Buyer | ✓ | | ✓ |
| `vendor_application_received` | `vendor.applied` | Vendor owner | ✓ | | ✓ |
| `vendor_application_ops` | `vendor.applied` | Ops (`OPS_EMAIL`) | ✓ | | |
| `vendor_approved` | `vendor.approved` | Vendor owner | ✓ | ✓ | ✓ |
| `vendor_rejected` | `vendor.rejected` | Vendor owner | ✓ | | ✓ |
| `vendor_suspended` | `vendor.suspended` | Vendor owner | ✓ | ✓ | ✓ |
| `vendor_reinstated` | `vendor.reinstated` | Vendor owner | ✓ | | ✓ |
| `product_moderated` | `product.moderated` | Vendor owner | ✓ | | ✓ |
| `order_receipt` | `order.paid` | Buyer | ✓ | | ✓ |
| `vendor_new_order` | `order.paid` (one per sub-order) | Vendor owner | ✓ | ✓ | ✓ |
| `order_cancelled` | `order.cancelled` | Buyer | ✓ | | ✓ |
| `order_shipped` | `order.shipped` | Buyer | ✓ | | ✓ |
| `order_delivered` | `order.delivered` | Vendor owner | | | ✓ |
| `refund_issued` | `payment.refunded` | Buyer | ✓ | | ✓ |
| `payout_paid` | `payout.paid` | Vendor owner | ✓ | ✓ | ✓ |
| `payout_failed` | `payout.failed` | Vendor owner, Ops | ✓ | | ✓ |

## Recipient data

Notification-service keeps its own contact book, filled from events:
- `user.registered` → user id, name, email.
- `vendor.applied` / `vendor.approved` → vendor id, owner user id, business name, email, phone.

## Delivery and retries

Messages are sent inside the event handler, one `notifications` row per channel, keyed by
`(event_id, template, channel, recipient)` so a replayed event never sends a message twice.

A provider failure does **not** fail the event: rolling back would also forget the channels that
did go out, and the retry would send those twice. The failed row is recorded with its error and
`notifications:retry` resends it every 5 minutes, up to 5 attempts.

`order_cancelled` goes to the buyer only for `expired` and `payment_failed`; they cancelled the
other ones themselves or saw the error at checkout.
