# payout-service (with the ledger)

**Owns:** the double-entry ledger, vendor balances, holds and payout runs (decision D4).
**PRD:** FR-18 (pending → available → paid out), FR-19 (double-entry ledger), NFR-09 (append-only).

## Ledger
- Every movement is a **journal entry** with lines whose debits equal credits **per currency**.
- Entries are append-only. A correction is a reversing entry.
- Each entry has a unique `idempotency_key` (for example `order.paid:511`), so a replayed event
  cannot post twice.

### Accounts (`code`)
| Account | Meaning |
|---|---|
| `clearing:{CUR}` | Money held at gateways |
| `fx:{CUR}` | FX conversion between currencies (net position = FX exposure and spread) |
| `revenue:commission:{CUR}` | Convie's commission |
| `vendor:{id}:pending:{CUR}` | Earned, not yet releasable |
| `vendor:{id}:available:{CUR}` | Releasable to the vendor |
| `vendor:{id}:in_transit:{CUR}` | Sent in a payout, awaiting confirmation |

### Postings
| Trigger | Same currency (C = V) | Cross-currency (C ≠ V) |
|---|---|---|
| `order.paid` (per sub-order) | Dr clearing:C charged · Cr vendor pending net · Cr commission | Dr clearing:C · Cr fx:C (charged) · Dr fx:V (subtotal + shipping) · Cr vendor pending:V net · Cr commission:V |
| Release (hold over) | Dr vendor pending · Cr vendor available | same |
| `payment.refunded` | Dr vendor pending (or available if already released) · Dr commission · Cr clearing | V side through fx:V, C side Dr fx:C · Cr clearing:C |
| Payout sent | Dr vendor available · Cr vendor in_transit | same |
| `transfer.succeeded` | Dr vendor in_transit · Cr clearing:V | same |
| `transfer.failed` | Dr vendor in_transit · Cr vendor available | same |

## Holds and schedule
- Funds become releasable `HOLD_DAYS` (7) after delivery, `NEW_VENDOR_HOLD_DAYS` (14) for vendors
  approved less than 60 days earlier.
- Weekly payout run (Monday 09:00 Africa/Lagos) pays every approved, un-held vendor whose
  available balance meets the minimum: NGN 500,000 kobo (₦5,000), GHS 5,000, KES 50,000.
- A suspended vendor or a manual hold stops payouts; balances keep accruing.

## Data
`ledger_accounts`, `journal_entries`, `journal_lines`, `releases` (`sub_order_id`, `vendor_id`,
`amount_minor`, `currency`, `release_at`, `released_at`), `payouts` (`vendor_id`, `amount_minor`,
`currency`, `status` `in_transit|paid|failed`, `transfer_reference`, `failure_reason`),
`vendors` projection (`vendor_id`, `owner_user_id`, `currency`, `approved_at`, `suspended`, `held`, `hold_reason`).

## Public API
| Method | Path | Auth | Notes |
|---|---|---|---|
| GET | `/api/payouts/balance` | vendor_owner | Pending, available, in transit; hold status. |
| GET | `/api/payouts` | vendor_owner | Payout history. |
| GET | `/api/payouts/statement` | vendor_owner | `?from&to`. CSV of the vendor's ledger lines (FR-23). |
| GET | `/api/finance/trial-balance` | finance, admin | Balance of every account; per-currency totals must be zero. |
| GET | `/api/finance/journal` | finance, admin | Entries with lines, `?type&from&to`. |
| POST | `/api/finance/payout-runs` | finance, admin | Runs payouts now. |

## Internal API — `/api/internal/payouts`
| Method | Path | Used by |
|---|---|---|
| POST | `/vendors/{id}/hold` | admin — `{reason}` |
| DELETE | `/vendors/{id}/hold` | admin |

## Events
- **Publishes:** `payout.paid`, `payout.failed`.
- **Consumes:** `vendor.approved`, `vendor.suspended`, `vendor.reinstated`, `order.paid`,
  `order.delivered`, `payment.refunded`, `transfer.succeeded`, `transfer.failed`.

## Scheduled
- Hourly: release due funds. Weekly: payout run.
