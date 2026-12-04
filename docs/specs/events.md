# Event catalogue

All events travel on the Redis Stream `convie:events`. See [README.md](README.md#events) for the
outbox, consumer groups, idempotency and retry rules.

## Envelope

```json
{
  "id": "0b8f6c1e-6f2e-4a51-9a39-1f7f3a7f9c11",
  "type": "order.paid",
  "version": 1,
  "occurred_at": "2026-12-04T10:15:00Z",
  "producer": "order",
  "request_id": "c1f0…",
  "data": { }
}
```

Rules:
- `id` is unique per event and is the idempotency key for consumers.
- Adding a field to `data` is backwards compatible. Renaming or removing one needs `version + 1`
  and a period where both versions are published.
- **Secrets never go on the bus.** Verification codes, password-reset tokens and bank account numbers
  travel only over authenticated internal HTTP calls to the one service that needs them.
- Amounts are integers in minor units, always next to their currency.

## Catalogue

| Event | Producer | Consumers |
|---|---|---|
| `user.registered` | auth | user, notification |
| `vendor.applied` | vendor | notification |
| `vendor.approved` | vendor | auth, product, order, payment, payout, notification |
| `vendor.rejected` | vendor | notification |
| `vendor.suspended` | vendor | product, payout, notification |
| `vendor.reinstated` | vendor | product, payout, notification |
| `product.moderated` | product | notification |
| `order.paid` | order | cart, payout, notification |
| `order.cancelled` | order | product, notification |
| `order.shipped` | order | notification |
| `order.delivered` | order | payout, review, notification |
| `payment.succeeded` | payment | order |
| `payment.failed` | payment | order |
| `payment.refunded` | payment | order, payout, notification |
| `transfer.succeeded` | payment | payout |
| `transfer.failed` | payment | payout |
| `payout.paid` | payout | notification |
| `payout.failed` | payout | notification |

## Payloads

### `user.registered`
```json
{ "user_id": 12, "name": "Ada Obi", "email": "ada@example.com" }
```

### `vendor.applied`
```json
{ "vendor_id": 4, "owner_user_id": 12, "business_name": "Ada Crafts", "country": "NG",
  "currency": "NGN", "email": "shop@adacrafts.ng", "phone": "+2348012345678" }
```

### `vendor.approved`
```json
{ "vendor_id": 4, "owner_user_id": 12, "business_name": "Ada Crafts", "slug": "ada-crafts",
  "country": "NG", "currency": "NGN", "email": "shop@adacrafts.ng", "phone": "+2348012345678",
  "payout_method": "bank", "payout_destination_masked": "GTBank ••••6789",
  "approved_at": "2026-12-04T10:00:00Z" }
```
Payout-service fetches the full destination over internal HTTP at payout time.

### `vendor.rejected`
```json
{ "vendor_id": 4, "owner_user_id": 12, "reason": "ID number does not match business name" }
```

### `vendor.suspended` / `vendor.reinstated`
```json
{ "vendor_id": 4, "owner_user_id": 12, "reason": "Repeated non-delivery" }
```

### `product.moderated`
```json
{ "product_id": 88, "vendor_id": 4, "name": "Ankara tote", "status": "active", "reason": null }
```
`status` is `active` (approved) or `rejected`.

### `order.paid`
```json
{
  "order_id": 301, "number": "CNV-7K2Q9X", "buyer_id": 12,
  "currency": "GBP", "total_minor": 6315, "payment_reference": "pay_9f2c…", "gateway": "flutterwave",
  "paid_at": "2026-12-04T10:20:00Z",
  "sub_orders": [
    {
      "sub_order_id": 511, "vendor_id": 4, "vendor_currency": "NGN",
      "items": [ { "product_id": 88, "name": "Ankara tote", "quantity": 2, "unit_price_minor": 2500000 } ],
      "subtotal_minor": 5000000, "shipping_minor": 300000,
      "commission_minor": 400000, "vendor_net_minor": 4900000,
      "charged_total_minor": 3092, "fx_rate": "0.000601", "fx_spread": "0.015"
    }
  ]
}
```
Vendor-side amounts (`subtotal`, `shipping`, `commission`, `vendor_net`) are in `vendor_currency`.
`charged_total_minor` is in the order `currency`. `vendor_net = subtotal + shipping − commission`.

### `order.cancelled`
```json
{ "order_id": 301, "number": "CNV-7K2Q9X", "buyer_id": 12, "reason": "payment_failed",
  "items": [ { "product_id": 88, "quantity": 2 } ] }
```
`reason` is `payment_failed`, `expired`, `buyer_cancelled` or `payment_unavailable` (no gateway
could start the payment). Product-service releases the stock reserved under `number`.

### `order.shipped`
```json
{ "order_id": 301, "number": "CNV-7K2Q9X", "sub_order_id": 511, "buyer_id": 12, "vendor_id": 4,
  "carrier": "GIG Logistics", "tracking_number": "GIG123456" }
```

### `order.delivered`
```json
{ "order_id": 301, "number": "CNV-7K2Q9X", "sub_order_id": 511, "buyer_id": 12, "vendor_id": 4,
  "delivered_at": "2026-12-08T09:00:00Z", "auto_confirmed": false,
  "product_ids": [88] }
```

### `payment.succeeded`
```json
{ "reference": "pay_9f2c…", "order_id": 301, "amount_minor": 6315, "currency": "GBP",
  "gateway": "flutterwave", "paid_at": "2026-12-04T10:20:00Z" }
```
Published only after payment-service re-queried the gateway and matched amount and currency.

### `payment.failed`
```json
{ "reference": "pay_9f2c…", "order_id": 301, "reason": "Declined by issuer" }
```

### `payment.refunded`
```json
{ "refund_id": 17, "reference": "pay_9f2c…", "order_id": 301, "order_number": "CNV-7K2Q9X", "sub_order_id": 511,
  "buyer_id": 12, "vendor_id": 4,
  "amount_minor": 3092, "currency": "GBP",
  "vendor_currency": "NGN", "vendor_amount_minor": 4900000, "commission_reversed_minor": 400000,
  "reason": "Item not delivered" }
```
`vendor_amount_minor` and `commission_reversed_minor` are worked out by order-service when it asks
for the refund and are echoed here so payout-service can reverse the ledger exactly.

### `transfer.succeeded` / `transfer.failed`
```json
{ "reference": "trf_51ab…", "payout_id": 22, "vendor_id": 4, "gateway": "paystack", "reason": null }
```

### `payout.paid` / `payout.failed`
```json
{ "payout_id": 22, "vendor_id": 4, "amount_minor": 4900000, "currency": "NGN",
  "reference": "trf_51ab…", "reason": null }
```
