# STOCKMIND Purchase Orders API

Phase 02 implements nine routes under `/api/company/purchase-orders`. The route audit found 132 relevant routes (94 Company, 32 Platform, six auth/CSRF) and 46 existing permissions. This phase uses the existing procurement schema and leaves shipment writes and stock posting for Phase 03. [Approved business rules](milestone-05-business-rules.md) · [Route declarations](../backend/routes/stockmind-purchasing-api.php)

## Endpoints and permissions

All nine routes require `company.purchase_orders.view` and a valid stateful Sanctum tenant session, active account and company, changed temporary password, and an eligible purchased subscription. Mutations also require CSRF and the named effective permission. Company Admin can act within its tenant. Warehouse Managers and Purchasing Officers see orders in active assigned warehouses. Purchasing Officers can create and submit their own drafts with the default create permission. They need a valid manage grant to edit or manage orders. Approve and reject are Company Admin actions. [Authorization](authorization.md)

| Method and suffix | Additional permission | Body | Success |
| --- | --- | --- | --- |
| GET `/` | — | Query filters | 200 paginated summaries |
| GET `/{order}` | — | — | 200 detail |
| POST `/` | `company.purchase_orders.create` | Order number, supplier and warehouse IDs, items, optional delivery date and notes | 201 draft and `Location` |
| PATCH `/{order}` | `company.purchase_orders.manage` | Revision and at least one editable field | 200 draft |
| POST `/{order}/submit` | `company.purchase_orders.create` | Revision | 200 pending approval. Creator or Company Admin. |
| POST `/{order}/approve` | `company.purchase_orders.approve` | Revision | 200 approved, with approver and time |
| POST `/{order}/reject` | `company.purchase_orders.approve` | Revision and `rejection_reason` | 200 rejected |
| POST `/{order}/mark-ordered` | `company.purchase_orders.manage` | Revision | 200 ordered, with ordered time |
| POST `/{order}/cancel` | `company.purchase_orders.manage` | Revision and `cancellation_reason` | 200 cancelled |

The list accepts `warehouse_id`, `supplier_id`, `status`, exact `order_number`, and `search` (2–100 characters against normalized numbers). `page` is 1–1,000,000 and `per_page` is 1–100 (default 20). Sort fields are `id`, `status`, `created_at`, and `expected_delivery_date`, with an ID tie-breaker. Default ordering is ID descending. Warehouse scoping happens before pagination.

Send JSON objects for writes. IDs in JSON and filters are canonical positive decimal strings up to signed int64. Each order takes 1–100 distinct items with strict integer quantities from 1 to 4,294,967,295. The number is 1–64 ASCII characters, begins with an alphanumeric and permits dots, hyphens and underscores thereafter. The server trims and uppercases numbers, normalizes text line endings, and limits notes and reasons to 2,000 characters. `expected_delivery_date` accepts a valid `YYYY-MM-DD` or null. A draft patch can change `supplier_id`, `warehouse_id`, `expected_delivery_date`, `notes`, or the complete `items` list. Currency, costs, actor IDs and lifecycle status are server-owned fields.

Detail responses include `revision`, currencies and exact price strings, warehouse and supplier summaries, order-level lifecycle fields, and item quantities. In a line, `accepted_quantity` is the persisted confirmed-accepted counter. Confirmed gross received and rejected quantities are aggregate decimal strings. The detail includes outstanding and historically unfulfilled quantities. A terminal order has zero outstanding even if historical units remain unfulfilled. Only Company Admin detail exposes gross draft reservations and free receiving capacity. The API returns no embedded shipment identifiers, counts, locations or draft worksheet rows.

## Lifecycle and pricing

| Current state | Allowed action and next state |
| --- | --- |
| `draft` | Edit in place, submit to `pending_approval`, or cancel. |
| `pending_approval` | Approve to `approved`, reject to `rejected`, or cancel. Terms are frozen. |
| `approved` | Mark as `ordered` or cancel. Terms are frozen. |
| `ordered`, `partially_received` | Cancel the remaining quantity once all unfinished shipments are resolved. Phase 02 has no stock or receipt transition. |
| `received`, `rejected`, `cancelled` | Read only. |

Create validates the active tenant supplier, warehouse, part and category as well as each active supplier-part relationship and minimum quantity. Submission and approval recheck those terms without repricing. Marking ordered checks the saved approval metadata and current warehouse, parts and supplier. Retained draft lines keep their price if the supplier is unchanged. Switching suppliers reprices the draft, and new lines take the current term price. When copying a price, the company currency must match the order snapshot. Cancelling a partially received order preserves the accepted counter and confirmed records. This schema stores rejection and cancellation reasons on the order and has no dedicated actor/time fields for those actions.

The service copies validated cost strings into `DECIMAL(12,3)`. Brick Math performs exact decimal multiplication and addition. The API returns three decimal places without rounding. At 4,294,967,295 units and a unit cost of `999999999.999`, the exact line amount is `4294967294995705032.705`. The bounded 100-line sum can exceed a signed int64 even in whole currency units, so totals are derived as decimal strings. No balance or ledger entry is created by order operations.

## Conflicts and locking

| 409 code | Cause |
| --- | --- |
| `purchase_order_number_exists` | Tenant-unique normalized order number already exists. |
| `purchase_order_status_conflict`, `procurement_revision_conflict` | Transition unavailable in the current state, or a valid-state request carries an older revision. Invalid state is checked before revision for repeated transitions. |
| `supplier_inactive`, `part_inactive`, `category_inactive` | An applicable tenant resource is inactive and visible to the actor. |
| `supplier_part_ineligible`, `purchase_minimum_not_met`, `purchase_currency_conflict` | Missing or inactive purchasing terms, quantity below the supplier minimum, or a currency mismatch when capturing prices. |
| `purchase_order_has_unfinished_shipments` | Cancellation would strand an unfinished shipment. |
| `procurement_integrity_conflict` | Persisted procurement data is inconsistent, including a counter or same-tenant cross-order shipment reference. |

Tenant or parent-scope failures use 404. Explicit unassigned/inactive proposed warehouses use 403. Unsupported fields, invalid shapes and quantities, missing reasons and out-of-range IDs use 422. Authentication and CSRF use the existing status contract.

`OperationalWrite` locks company, actor and qualifying subscription first, then rechecks session, role and effective permissions. An existing write locks the order, its items and shipment headers in ascending ID order, checks the current status and SHA-256 revision, and rechecks procurement invariants. Affected warehouses, categories, parts, supplier and terms are then locked in that order, with IDs sorted within each set. Changes to supplier activation, part activation, permissions, assignments and subscription are serialized by the same company lock. Draft line edits are atomic, preserve retained IDs and remove only unreferenced draft lines. [Purchase order writer](../backend/app/Services/Company/Procurement/PurchaseOrderService.php)

## Creation and approval

With a valid tenant session, post a same-company supplier, an authorized active warehouse and a part covered by active supplier terms.

```http
POST /api/company/purchase-orders
Content-Type: application/json

{"order_number":"PO-104","supplier_id":"8","warehouse_id":"3","items":[{"part_id":"12","ordered_quantity":2}]}
```

Read `data.id` and `data.revision` from the 201 response, and POST `{"revision":"<draft revision>"}` to `/{order}/submit`. Use the returned pending revision in `/{order}/approve` as an eligible Company Admin. Inspect the resulting approver, timestamp, price and approved status. An attempt to edit the approved order returns 409. If the client loses a response, read the order first, using its ID or exact normalized number. There is no automatic write replay.

## Verification

The full SQLite 3.39.2 in-memory suite passed **114 tests and 2,181 assertions**. The focused MariaDB 10.4.32 suite passed **86 tests and 1,580 assertions**, including the purchase order, Inventory, Stock Operations, catalog, warehouse, authorization, authentication, permission and capacity tests. PHP syntax checks passed for all 14 changed PHP files. Route and permission counts, `git diff --check` and whitespace in new files passed. Full Newman verification remains in Phase 04.

The nine procurement feature tests exercise all nine routes, permission and tenant boundaries, exact monetary totals and revisions, inactive eligibility, rollback and historical cancellation. A controlled second-line persistence failure verified that no order header, line, balance or movement commits.

Seven guarded MariaDB races used two independent application connections per case. The separate observer saw both in `INNODB_TRX` `LOCK WAIT` on the company-row barrier before release. Outcomes below follow the order of competitors listed. These are service-level equivalents. The feature suite covers the HTTP contract.

| Race | Observed outcomes | Final state |
| --- | --- | --- |
| Approval vs approval | 409 `purchase_order_status_conflict`, 200 | One approver and approval timestamp, price unchanged |
| Approval vs edit | 200, 409 `purchase_order_status_conflict` | Approved order with original notes and line |
| Approval vs cancellation | 200, 409 `procurement_revision_conflict` | Approval won, with one approver and the original lines |
| Approval vs supplier deactivation | 200, 409 `supplier_has_open_purchase_orders` | Approved, supplier active |
| Approval vs part deactivation | 200, 409 `part_has_open_purchase_orders` | Approved, part active |
| Create vs supplier deactivation | 201, 409 `supplier_has_open_purchase_orders` | One draft, supplier active |
| Create vs part deactivation | 201, 409 `part_has_open_purchase_orders` | One draft, part active |

An earlier verified run also observed cancellation winning over approval, leaving the cancellation reason and no approval metadata. It observed supplier deactivation winning over creation and leaving zero orders. All seven races preserved the price and ordered quantity where a line committed, with zero accepted stock, balances or movements. Both disposable schemas finished with empty user, procurement and inventory tables, and the owned MariaDB listener was stopped. Test logs remain outside the repository. [Contention runner](../backend/scripts/stockmind-purchase-order-concurrency.php)
