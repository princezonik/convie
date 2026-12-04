# Convie service specifications

This folder extends the [PRD](../Convie-Marketplace-PRD.pdf) and [BRD](../Convie-Marketplace-BRD.pdf).
The PRD says *what* the marketplace does; these specs say *how each service does its part*:
its API, the data it owns, the events it publishes and consumes, and the notifications it triggers.

| Document | Covers |
|---|---|
| [README.md](README.md) | Architecture, conventions, decisions, service map |
| [events.md](events.md) | Every event on the bus: producer, consumers, payload |
| [notifications.md](notifications.md) | Every email and SMS: trigger, recipient, template |
| [services/](services/) | One spec per service |

## Service map

Eleven independent Laravel 13 applications. Each owns its database and is reached only
through the nginx gateway (`/api/...`) or the event bus. No service reads another service's database.

| Service | Owns | Public prefix | Spec | Status |
|---|---|---|---|---|
| auth | Users, credentials, roles, tokens, verification codes | `/api/auth` | [auth.md](services/auth.md) | Extended |
| user | Profiles (phone, avatar, bio) | `/api/users` | [user.md](services/user.md) | Extended |
| product | Catalogue, stock, listing moderation | `/api/products` | [product.md](services/product.md) | Extended |
| vendor | Vendor businesses, KYC/KYB, payout destinations | `/api/vendors` | [vendor.md](services/vendor.md) | New |
| cart | Buyers' persistent carts | `/api/cart` | [cart.md](services/cart.md) | New |
| order | Checkout, FX quotes, parent orders, vendor sub-orders | `/api/checkout`, `/api/orders`, `/api/vendor/orders` | [order.md](services/order.md) | New |
| payment | Gateway routing, payments, webhooks, refunds, transfers | `/api/payments` | [payment.md](services/payment.md) | New |
| payout | Double-entry ledger, vendor balances, payout runs | `/api/payouts`, `/api/finance` | [payout.md](services/payout.md) | New |
| notification | Email, SMS and in-app notifications | `/api/notifications` | [notification.md](services/notification.md) | New |
| admin | Back-office actions and their audit log | `/api/admin` | [admin.md](services/admin.md) | New |
| review | Verified-purchase ratings and reviews | `/api/reviews` | [review.md](services/review.md) | New |

The existing `convie` application becomes the **web frontend** (answers PRD Q3): server-rendered
pages that call the services through the gateway with the signed-in user's token.

## Architecture

```
Browser ──► nginx :80 (public) ──► /api/<service>/...  ──► <service> php-fpm
                                   /                     ──► convie (web frontend)

Service ──► nginx :8080 (internal only, not published) ──► /api/internal/<service>/...

Service ──► outbox table ──► relay ──► Redis Stream "convie:events" ──► every other service's consumer group
```

**Two gateways on one nginx.** Port 80 is published and serves public routes; it returns 404 for
`/api/internal/*`. Port 8080 is only reachable on the Docker network and serves internal routes,
which also require the `X-Service-Key` header. This closes the gap noted in the auth review, where
`/api/internal/auth/validate` was reachable from outside.

**Synchronous calls are for reads and for steps that need an answer now** (checkout reading the
cart, reserving stock, initialising a payment). **Every state change other services care about is
an event.**

## Conventions

### Authentication and roles
- Users sign in at auth-service and get a Sanctum bearer token.
- Every service validates the token with `GET /api/internal/auth/validate` and caches the answer for
  60 seconds per token hash, so a page that hits five services costs one validation, not five.
- The validate response carries `roles`: `buyer`, `vendor_owner`, `vendor_staff`, `admin`, `finance`.
  Routes declare the roles they need (`role:admin`). Everyone who registers is a `buyer`.
- Logout revokes the token in auth-service; other services stop accepting it within the 60-second
  cache window.

### Internal calls
- Base URL `INTERNAL_GATEWAY_URL=http://nginx:8080`, header `X-Service-Key: <INTERNAL_SERVICE_KEY>`.
- Timeout 3 s. A failed internal dependency returns `503` to the caller, never a misleading `401`/`404`.
- Every request carries `X-Request-Id`. nginx creates it if missing; services log it and forward it.

### Events
- One Redis Stream, `convie:events`. Each service reads it with its own consumer group (its name),
  so every service sees every event and ignores the types it has no handler for.
- **Outbox:** a service writes the event to its `outbox` table in the same database transaction as
  the state change. A relay publishes pending rows to Redis and marks them sent. No event is lost
  if Redis is down, and no event is published for a change that rolled back.
- **Idempotent consumers:** each handled event ID is stored in `processed_events` inside the
  handler's transaction. Delivery is at-least-once; handling is effectively once.
- **Retries:** an event whose handler throws is not acknowledged. After 60 s it is reclaimed and
  retried. After 5 deliveries it moves to `convie:events:dead` and an error is logged.
- Envelope: `{ id (uuid), type, version, occurred_at, producer, data }`. Payloads in [events.md](events.md).

### Money
- Integers in minor units (kobo, pesewa, cents) plus an ISO 4217 currency code everywhere money is
  stored or sent between services. `price_minor: 250050, currency: "NGN"` is ₦2,500.50.
- Commission and FX are calculated once, in order-service, at checkout, and travel in events.
  Downstream services never recalculate them.

### Each service's process model
- `php-fpm` container serves HTTP.
- One `worker` container per service runs `php artisan platform:work`, which in one loop relays the
  outbox, consumes events and runs the service's scheduled tasks every minute.

### Shared platform code
The code every service needs (auth middleware, roles, internal client, outbox, event bus, request
IDs) lives once in `platform/` at the repo root and is copied into each service's `app/Platform`
by `scripts/sync-platform.sh`. Services stay independently buildable: each Docker build context is
only its own folder.

## Decisions

| # | Decision | Why |
|---|---|---|
| D1 (PRD Q2) | `feature/product-service-api` is the product-service base; `feat/product-service-wiring` is retired. | It also carries the auth fixes and public catalogue browsing. |
| D2 (PRD Q6) | Event bus is Redis Streams. | Redis already runs in the stack; consumer groups give per-service delivery and acknowledgement. |
| D3 (PRD Q3) | The `convie` app is the web frontend. | One place for pages; services stay API-only. |
| D4 | The ledger lives in payout-service, not a separate ledger service. | One writer for money movement; the PRD's risk table asks to add services only where data ownership differs. Split it out when finance tooling grows. |
| D5 | Phase 1 settles every order by collect-then-payout. Gateway split settlement (subaccounts) is deferred. | One settlement path through the ledger is simpler to prove and reconcile. Vendor subaccounts are still created on approval so the switch is configuration later. |
| D6 | Token validation is cached for 60 s instead of moving to JWT now (NFR-02 deferred). | Removes most of the per-request cost today. JWT needs key distribution and rotation, which is its own piece of work. |
| D7 | Development runs one MySQL server with one database and one user per service. | Eleven MySQL containers do not fit a development machine. Each service still can only reach its own database; production can split them. |
| D8 | Stripe is not built. International cards route through Flutterwave. | PRD Q1 is unanswered and Stripe needs a non-Nigerian entity. |

## Not in this build

Kept out on purpose and tracked as follow-ups: TOTP 2FA (FR-02), product variants (FR-06),
vendor staff invitations (FR-01 `vendor_staff`), disputes (FR-21, P1), gateway settlement-report
reconciliation (FR-20), VAT per destination (PRD Q5), KYC document uploads, JWT service auth (D6),
gateway split settlement (D5).

## BRD traceability

| BRD | Delivered by |
|---|---|
| BR-01 Vendor sells within 48 h | vendor (apply, KYC), admin (approve), product (listing) |
| BR-02 Only verified vendors receive money | vendor (KYC states), payout (pays only approved, unheld vendors) |
| BR-03 Buyer pays in home currency | order (FX quote), payment (gateway routing by country) |
| BR-04 One payment, many vendors | cart (grouped by vendor), order (parent + sub-orders) |
| BR-05 Commission deducted automatically | order (commission at checkout), payout (ledger) |
| BR-06 Local-currency payouts on schedule | payout (weekly run), payment (transfers) |
| BR-07 Finance can prove where money is | payout (double-entry ledger, trial balance) |
| BR-08 FX exposure visible | order (rate and spread stored per line), payout (FX conversion accounts) |
| BR-09 Refunds | admin → order → payment → payout reversal |
| BR-11 Gateway outage does not stop sales | payment (primary/fallback routing) |
| BR-12 Suspend, hold, force refund | admin |
