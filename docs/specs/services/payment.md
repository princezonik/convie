# payment-service

**Owns:** gateway routing, payments, webhooks, refunds, transfers and vendor subaccounts.
It is the **only** service that talks to a payment gateway.
**PRD:** FR-05, FR-15, FR-16, FR-17, NFR-01 (hosted checkout only), NFR-05 (idempotent webhooks).

## Gateways
One `PaymentGateway` interface: `initialize`, `verify`, `refund`, `transfer`, `createSubaccount`,
`parseWebhook`. Adapters:

| Adapter | Used for | Notes |
|---|---|---|
| `paystack` | NG, GH primary; KE fallback | Webhook signature: HMAC-SHA512 of the body with the secret key (`x-paystack-signature`). |
| `flutterwave` | KE primary; NG, GH fallback; GB, EU, US (decision D8) | Webhook check: `verif-hash` header equals the configured secret hash. |
| `fake` | Development and tests | Hosted page at `/api/payments/fake/{reference}` with Pay and Decline buttons. |

Routing table in `config/payments.php`, by buyer country → ordered gateway list. If the primary
fails to initialise, the next is tried. `PAYMENT_GATEWAY_OVERRIDE=fake` sends everything to the fake.

## Data
| Table | Key columns |
|---|---|
| `payments` | `reference` (`pay_…`), `order_id`, `buyer_id`, `email`, `country`, `amount_minor`, `currency`, `gateway`, `gateway_reference`, `authorization_url`, `status` (`pending`, `succeeded`, `failed`), `refunded_minor`, `paid_at`, `failure_reason` |
| `refunds` | `payment_id`, `sub_order_id`, `vendor_id`, `amount_minor`, `vendor_currency`, `vendor_amount_minor`, `commission_reversed_minor`, `status`, `gateway_refund_id`, `reason` |
| `webhook_events` | `gateway`, `event_key` (unique per gateway), `payload`, `processed_at` |
| `transfers` | `reference` (`trf_…`), `payout_id`, `vendor_id`, `amount_minor`, `currency`, `gateway`, `gateway_transfer_id`, `status` (`pending`, `succeeded`, `failed`), `failure_reason` |
| `vendor_subaccounts` | `vendor_id`, `gateway`, `subaccount_code` |

## The control that matters (FR-16)
A webhook **never** marks a payment paid by itself. On any webhook or buyer return:
1. Verify the signature, store the event under its unique key (a duplicate is acknowledged and ignored).
2. Re-query the gateway with `verify(reference)`.
3. Mark succeeded only if the gateway says success **and** amount and currency equal the payment's.
4. Publish `payment.succeeded` in the same transaction (outbox).

A mismatch marks the payment `failed` with the reason and logs at error level.

## Public API — `/api/payments`
| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/{reference}` | token (buyer) | Status. Re-verifies with the gateway if still pending. |
| POST | `/webhooks/{gateway}` | signature | Always `200` after storing, so the gateway does not retry needlessly. |
| GET/POST | `/fake/{reference}` | — | Fake gateway page (only when the fake gateway is enabled). |

## Internal API
| Method | Path | Used by | Notes |
|---|---|---|---|
| POST | `/api/internal/payments` | order | `{order_id, buyer_id, email, country, amount_minor, currency, callback_url}` → `{reference, authorization_url, gateway}`. |
| POST | `/api/internal/payments/{reference}/refunds` | order | `{sub_order_id, vendor_id, buyer_id, amount_minor, vendor_currency, vendor_amount_minor, commission_reversed_minor, reason}`. Cannot exceed the unrefunded amount. Publishes `payment.refunded`. |
| POST | `/api/internal/transfers` | payout | `{payout_id, vendor_id, amount_minor, currency}`. Fetches the destination from vendor-service. Result arrives as `transfer.succeeded` or `transfer.failed`. |

## Events
- **Publishes:** `payment.succeeded`, `payment.failed`, `payment.refunded`, `transfer.succeeded`, `transfer.failed`.
- **Consumes:** `vendor.approved` → creates a subaccount on the vendor's primary gateway (kept for
  split settlement later, decision D5).

## Scheduled
- Every 5 minutes: re-verify payments pending for more than 2 minutes, and transfers pending for
  more than 10 minutes (PRD risk: webhook loss).
