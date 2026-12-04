# Convie

A multivendor marketplace for small African vendors: buyers in Nigeria, Ghana, Kenya and abroad
check out once across many vendors and pay in their own currency; each vendor is paid out
locally. Built as independent Laravel 13 services behind one nginx gateway.

- What it does: [PRD](docs/Convie-Marketplace-PRD.pdf) · [BRD](docs/Convie-Marketplace-BRD.pdf)
- How each service works: [docs/specs](docs/specs/README.md)

## Services

| Service | Owns | Public API |
|---|---|---|
| auth | Users, roles, tokens, email verification, password reset | `/api/auth` |
| user | Profiles | `/api/users` |
| vendor | Vendor businesses, KYC, payout details | `/api/vendors` |
| product | Catalogue, stock, listing moderation | `/api/products` |
| cart | Carts grouped by vendor | `/api/cart` |
| order | Checkout, FX, commission, sub-orders | `/api/checkout`, `/api/orders`, `/api/vendor/orders` |
| payment | Paystack, Flutterwave and a fake gateway; webhooks, refunds, transfers | `/api/payments` |
| payout | Double-entry ledger, balances, weekly payouts | `/api/payouts`, `/api/finance` |
| notification | Email, SMS and in-app messages | `/api/notifications` |
| admin | Back office and audit log | `/api/admin` |
| review | Verified-purchase reviews | `/api/reviews` |

Each service has its own database and talks to others only through the internal gateway
(`nginx:8080`, never published) or events on a Redis Stream. Shared code lives in
[`platform/`](platform/README.md).

## Running it

The full stack is 26 containers and needs about 8 GB of RAM, so the easiest way is
**GitHub Codespaces**: on the repo page choose **Code → Codespaces → Create codespace**.
`.devcontainer/` installs Docker and runs the setup for you; the site opens on port 8000.

On your own machine (Docker with 8 GB+ free):

```sh
scripts/dev-setup.sh      # first time: .env files, images, migrations, start everything
docker compose up -d      # after that
scripts/smoke-test.sh     # end-to-end check of the whole marketplace
```

| URL | What |
|---|---|
| http://localhost:8000 | Site and public API |
| http://localhost:8025 | Mailpit: every email the services send |

Payments use the fake gateway by default (`PAYMENT_GATEWAY_OVERRIDE=fake` in `.env`): checkout
sends you to a test page with **Pay** and **Decline** buttons. Put Paystack or Flutterwave test
keys in `.env` and empty the override to use them.

First admin:

```sh
docker compose exec auth php artisan user:create you@example.com "Your Name" a-strong-password --role=admin --role=finance --verified
```

## Tests

Each service has its own suite:

```sh
docker compose exec order php artisan test
```

## Working on the code

- Shared code (auth middleware, event bus, internal client) is edited in `platform/` and copied
  into services with `scripts/sync-platform.sh`. Do not edit `services/*/app/Platform` directly.
- A change another service cares about is published with `Events::publish()` inside the same
  database transaction. Consumers are listed in each service's `config/events.php`.
- Money is always integer minor units plus a currency code.

## Branches

`Production` ← `staging` ← `develop` ← `feature/*`, `bugfix/*`; `hotfix/*` from `Production`;
`release/*` from `develop`.
