# order-service

**Owns:** checkout, FX quotes, commission, parent orders and vendor sub-orders.
**PRD:** FR-11 (one payment for a multi-vendor cart, shipping per vendor), FR-12 (price and rate
locked at checkout), FR-13 (sub-orders with their own lifecycle), FR-14 (ship with tracking,
confirm receipt or auto-confirm).

## Data
| Table | Key columns |
|---|---|
| `orders` | `number` (`CNV-XXXXXX`), `buyer_id`, `buyer_email`, `country`, `currency` (charged), `subtotal_minor`, `shipping_minor`, `total_minor`, `status` (`pending_payment`, `paid`, `cancelled`), `payment_reference`, `payment_gateway`, `expires_at`, `paid_at`, `shipping_address` (JSON) |
| `sub_orders` | `order_id`, `vendor_id`, `vendor_currency`, `status` (`pending_payment`, `paid`, `shipped`, `delivered`, `refunded`, `cancelled`), `subtotal_minor`, `shipping_minor`, `commission_minor`, `vendor_net_minor` (vendor currency), `charged_total_minor` (order currency), `fx_rate`, `fx_spread`, `carrier`, `tracking_number`, `shipped_at`, `delivered_at`, `refunded_minor` |
| `order_items` | `sub_order_id`, `product_id`, `name`, `quantity`, `unit_price_minor` (vendor currency), `charged_unit_price_minor` |
| `vendors` | Projection: `vendor_id`, `owner_user_id`, `name` |

## Pricing rules
- **Buyer currency** from the shipping country: NG NGN, GH GHS, KE KES, GB GBP, US USD, EU member states EUR.
- **FX:** rates per USD from the configured provider (`FX_PROVIDER=static` uses `config/fx.php`).
  Vendor → buyer rate = `rate(buyer) / rate(vendor) × (1 + spread)`; spread 1.5% when the currencies
  differ, 0 when they match. Unit prices are converted then rounded **up** to the minor unit.
- **Commission** on the goods subtotal (not shipping): 8% default, overridable per category.
- **Shipping** is a flat fee per vendor in the vendor's currency (`config/checkout.php`).
- `vendor_net = subtotal + shipping − commission`, in the vendor's currency.
- Quote and price lock: the order holds its prices for its 30-minute payment window (≥ the 15 min in FR-12).

## Checkout sequence (`POST /api/checkout`)
1. Read the buyer's cart (cart-service, internal).
2. Look up every product (product-service). Reject if any is unavailable.
3. Reserve stock with the order number as the key (product-service). `409` lists short items.
4. Save the order, sub-orders and items in one transaction.
5. Initialise payment (payment-service) for the total in the buyer's currency.
6. Return the order and `{reference, authorization_url}`. If step 5 fails, release the stock,
   cancel the order and return `503`.

## Public API
| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/api/checkout` | token | `{shipping_address: {name, line1, line2?, city, state?, postal_code?, country, phone}}`. |
| GET | `/api/orders` | token | Buyer's orders, newest first. |
| GET | `/api/orders/{id}` | token (buyer) | With sub-orders and items. |
| POST | `/api/orders/{id}/cancel` | token (buyer) | Only while `pending_payment`. |
| POST | `/api/orders/{id}/sub-orders/{sub}/confirm-delivery` | token (buyer) | Only when `shipped`. |
| GET | `/api/vendor/orders` | vendor_owner | Own sub-orders, `?status=`. |
| GET | `/api/vendor/orders/{sub}` | vendor_owner | With items and shipping address. |
| POST | `/api/vendor/orders/{sub}/ship` | vendor_owner | `{carrier, tracking_number}`. Only when `paid`. |

## Internal API — `/api/internal/orders`
| Method | Path | Used by | Notes |
|---|---|---|---|
| GET | `/{id}` | admin | Any order, by ID or number. |
| POST | `/{id}/sub-orders/{sub}/refund` | admin | `{reason, actor_id}`. Full refund of a paid, shipped or delivered sub-order. Works out the vendor-side reversal and asks payment-service to refund. |

## Events
- **Publishes:** `order.paid`, `order.cancelled`, `order.shipped`, `order.delivered`.
- **Consumes:** `payment.succeeded` (mark paid; checks amount and currency match the order),
  `payment.failed` (cancel), `payment.refunded` (mark the sub-order refunded), `vendor.approved` (projection).

## Scheduled
- Every minute: cancel `pending_payment` orders past `expires_at` (`order.cancelled`, reason `expired`).
- Daily: auto-confirm sub-orders shipped more than `AUTO_CONFIRM_DAYS` (14) ago.
