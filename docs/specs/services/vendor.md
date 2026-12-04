# vendor-service

**Owns:** vendor businesses, KYC/KYB data and payout destinations.
**PRD:** FR-03 (application), FR-04 (KYC with approve/reject), FR-23 (vendor profile; dashboard
figures come from order and payout).

## Data
| Table | Key columns |
|---|---|
| `vendors` | `owner_user_id` (unique), `business_name`, `slug`, `business_type` (`individual`, `company`), `country` (`NG`, `GH`, `KE`), `currency`, `email`, `phone`, `address`, `description`, `status`, `kyc_id_type`, `kyc_id_number` (encrypted), `payout_method` (`bank`, `mobile_money`), `payout_bank_code`, `payout_account_number` (encrypted), `payout_account_name`, `payout_provider`, `approved_at`, `status_reason` |
| `vendor_status_changes` | `vendor_id`, `from`, `to`, `reason`, `actor_id`, `created_at` |

### Rules
- Settlement currency follows country: NG → NGN, GH → GHS, KE → KES.
- KYC ID by country: NG `bvn` or `nin` (11 digits); GH `ghana_card` (`GHA-#########-#`);
  KE `kra_pin` (`A#########Z`).
- Mobile money payouts only in GH and KE.
- States: `pending → approved | rejected`, `approved → suspended → approved`. A rejected vendor can
  edit and resubmit, which returns it to `pending`.

## Public API — `/api/vendors`
| Method | Path | Auth | Notes |
|---|---|---|---|
| POST | `/` | token, verified email | One vendor per user. Publishes `vendor.applied`. |
| GET | `/me` | token | Own vendor, ID and account numbers masked. |
| PATCH | `/me` | token | Pending or rejected: any field (rejected → resubmitted). Approved: contact details and description only. |
| GET | `/{slug}` | — | Public store profile of an approved vendor. |

## Internal API — `/api/internal/vendors`
| Method | Path | Used by | Notes |
|---|---|---|---|
| GET | `/` | admin | `?status=pending`. |
| GET | `/{id}` | admin | Full record, sensitive numbers masked. |
| POST | `/{id}/approve` · `/reject` · `/suspend` · `/reinstate` | admin | `{reason, actor_id}`. Records the change, publishes the event. |
| GET | `/{id}/payout-destination` | payout, payment | Decrypted payout details. Never logged. |

## Events
- **Publishes:** `vendor.applied`, `vendor.approved`, `vendor.rejected`, `vendor.suspended`, `vendor.reinstated`.
