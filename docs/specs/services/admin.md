# admin-service

**Owns:** back-office actions and their audit log. It holds no other domain data: every action is
carried out by the owning service through its internal API.
**PRD:** FR-24, NFR-09 (admin actions on money logged with actor and reason). BRD: BR-12.

## Data
| Table | Key columns |
|---|---|
| `audit_logs` | `actor_id`, `actor_email`, `action`, `target_type`, `target_id`, `reason`, `payload`, `outcome` (`succeeded`, `failed`), `error`, `created_at` |

## Public API — `/api/admin` (role `admin`)
| Method | Path | Calls | Reason required |
|---|---|---|---|
| GET | `/vendors` | vendor | |
| GET | `/vendors/{id}` | vendor | |
| POST | `/vendors/{id}/approve` · `/reject` · `/suspend` · `/reinstate` | vendor | reject, suspend |
| GET | `/products` | product (`?status=pending_review`) | |
| POST | `/products/{id}/approve` · `/reject` | product | reject |
| GET | `/orders/{id}` | order | |
| POST | `/orders/{id}/sub-orders/{sub}/refund` | order → payment | ✓ |
| POST | `/payouts/vendors/{id}/hold` · DELETE same path | payout | ✓ |
| POST | `/reviews/{id}/hide` | review | ✓ |
| POST | `/users/{id}/roles` | auth | ✓ |
| GET | `/audit-log` | — | |

Every mutating call writes an audit row, including failed attempts. A downstream failure returns
`502` with the downstream message.
