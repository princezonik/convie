# review-service

**Owns:** ratings and reviews, limited to verified purchases. **PRD:** FR-25 (P2).

## Data
| Table | Key columns |
|---|---|
| `review_eligibilities` | `buyer_id`, `product_id`, `sub_order_id`, `reviewed_at`; unique `(buyer_id, product_id, sub_order_id)` |
| `reviews` | `product_id`, `buyer_id`, `buyer_name`, `sub_order_id`, `rating` (1–5), `title`, `body`, `status` (`published`, `hidden`), `hidden_reason` |

## Public API — `/api/reviews`
| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/` | — | `?product_id=` (required). Published reviews and `summary {average, count, distribution}`. |
| GET | `/eligible` | token | Products the buyer can review. |
| POST | `/` | token | `{product_id, rating, title?, body?}`. `403` without a delivered purchase, `409` if already reviewed for that purchase. |

## Internal API
| Method | Path | Used by |
|---|---|---|
| POST | `/api/internal/reviews/{id}/hide` | admin — `{reason}` |

## Events
- **Consumes:** `order.delivered` → one eligibility per product in the sub-order.
