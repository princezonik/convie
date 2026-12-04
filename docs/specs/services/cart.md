# cart-service

**Owns:** buyers' persistent carts. **PRD:** FR-10.

## Data
| Table | Key columns |
|---|---|
| `carts` | `user_id` (unique) |
| `cart_items` | `cart_id`, `product_id`, `vendor_id`, `quantity`, `price_minor_at_add`, `currency` |

## Public API — `/api/cart` (token)
| Method | Path | Notes |
|---|---|---|
| GET | `/` | Items grouped by vendor with **current** price and stock from product-service. Each line flags `unavailable`, `insufficient_stock` or `price_changed`. |
| POST | `/items` | `{product_id, quantity}`. Checks the product is visible and in stock. Adding an existing product increases its quantity. Max 20 per line. |
| PATCH | `/items/{id}` | `{quantity}`, checked against stock. |
| DELETE | `/items/{id}` | Removes a line. |
| DELETE | `/` | Empties the cart. |

## Internal API
| Method | Path | Used by |
|---|---|---|
| GET | `/api/internal/cart/{user_id}` | order (checkout) |

## Events
- **Consumes:** `order.paid` → removes the purchased products from the buyer's cart. Items added
  after checkout started stay.
