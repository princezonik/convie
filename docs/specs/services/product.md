# product-service

**Owns:** the catalogue, stock and listing moderation.
**PRD:** FR-06 (vendor-owned products; variants not in this build), FR-07 (base price in vendor
currency), FR-08 (search, filter, sort), FR-09 (first 10 listings of a new vendor need approval).

## Data
| Table | Key columns |
|---|---|
| `products` | `vendor_id`, `name`, `slug`, `description`, `category`, `price_minor`, `currency` (vendor's), `stock`, `images` (JSON URLs), `status` (`pending_review`, `active`, `rejected`), `rejection_reason`, soft deletes |
| `vendors` | Projection from vendor events: `vendor_id`, `owner_user_id`, `name`, `slug`, `country`, `currency`, `status` |
| `stock_reservations` | `reservation_key` (order number), `product_id`, `quantity`, `status` (`reserved`, `released`) |

A product is **visible** to buyers when it is `active` and its vendor is `approved`.

## Public API — `/api/products`
| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/` | — | Visible products. `q`, `category`, `vendor_id`, `min_price`, `max_price` (minor units), `sort=newest\|price_asc\|price_desc`, `per_page≤100`. |
| GET | `/{id}` | — | A visible product, with vendor name and slug. |
| GET | `/categories` | — | Configured categories. |
| GET | `/mine` | vendor_owner | The vendor's products in every status. |
| POST | `/` | vendor_owner | Currency is the vendor's settlement currency. Status is `pending_review` until the vendor has 10 approved listings, then `active`. |
| PATCH | `/{id}` | vendor_owner (own) | Editing a rejected product sends it back to review. |
| DELETE | `/{id}` | vendor_owner (own) | Soft delete. |

## Internal API — `/api/internal/products`
| Method | Path | Used by | Notes |
|---|---|---|---|
| POST | `/lookup` | cart, order | `{ids: []}` → current name, price, currency, stock, vendor, `available`. |
| POST | `/reserve` | order | `{reservation_key, items: [{product_id, quantity}]}`. All or nothing; `409` with the short items. Idempotent per key. |
| POST | `/release` | order | `{reservation_key}`. Idempotent. |
| GET | `/` | admin | `?status=pending_review`. |
| POST | `/{id}/moderate` | admin | `{status: active\|rejected, reason}`. Publishes `product.moderated`. |

## Events
- **Publishes:** `product.moderated`.
- **Consumes:** `vendor.approved` (adds the vendor), `vendor.suspended` / `vendor.reinstated`
  (hides and shows its listings), `order.cancelled` (releases the reservation).
