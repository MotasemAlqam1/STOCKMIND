# STOCKMIND Shipments API

The v1.3.0 candidate has ten routes under `/api/company/shipments`, including the restricted draft worksheet, and uses the 46 existing permission keys. The Purchase Order API and the manual Inventory API retain their contracts. [Purchase Orders API](purchase-orders-api.md) · [Inventory Stock Operations](inventory-stock-operations-api.md)

## Endpoints and access

All routes require `company.shipments.view`, a stateful Sanctum session, active tenant actor and company, changed temporary password, and a qualifying subscription. Writes require CSRF. Company Admin, Warehouse Manager and Warehouse Employee can receive with the effective receive key. Confirmation requires the effective confirm key and Company Admin or Warehouse Manager role. A Purchasing Officer can read within assigned active warehouse scope. Super Admin has no tenant shipment access.

| Method and suffix | Additional permission | Body or query | Success |
| --- | --- | --- | --- |
| GET `/` | — | Paginated filters | 200 shipment summary page |
| GET `/order-options` | `company.shipments.receive` | Pagination and optional `purchase_order_id` | 200 receivable order options |
| GET `/{shipment}` | — | — | 200 shipment detail and confirmation when posted |
| GET `/{shipment}/worksheet` | `company.shipments.receive` | — | 200 restricted draft worksheet |
| POST `/` | `company.shipments.receive` | `purchase_order_id,shipment_number,notes?` | 201 empty draft and `Location` |
| PATCH `/{shipment}` | `company.shipments.receive` | `revision,notes` | 200 revised draft |
| PUT `/{shipment}/inspection` | `company.shipments.receive` | `revision,items` | 200 revised draft |
| PUT `/{shipment}/allocations` | `company.shipments.receive` | `revision,allocations` | 200 revised draft |
| PUT `/{shipment}/confirmation` | `company.shipments.confirm` | `revision` | 200 confirmation, `meta.replayed` false or true |
| POST `/{shipment}/cancel` | `company.shipments.receive` | `revision` | 200 cancelled detail |

List filters are `purchase_order_id`, `status`, exact `shipment_number`, and `search` against the normalized shipment number. Sort by `id`, `status` or `arrived_at`, with ID as the stable tie-breaker. Default ID descending. Both lists accept `page` from 1 to 1,000,000 and `per_page` from 1 to 100, default 20. Order options accept only orders in active warehouse scope with available lines. With an order ID, they include eligible part references and ordered, accepted and outstanding quantities. Shipment summaries expose the order and anchor warehouse references, shipment number, status and arrival time. Options and shipment resources omit commercial costs and supplier fields.

Employee list and detail queries check the assigned active anchor and every destination hierarchy in SQL before pagination or serialization. A hidden allocation hides the shipment as a whole. The Company Admin can read its historical inactive locations. A write requires current access and active hierarchy at the anchor and all persisted or newly proposed destinations.

## Restricted worksheet

`GET /api/company/shipments/{shipment}/worksheet` requires both shipment view and receive, a draft, and access to the assigned active warehouse hierarchy for the order and every existing allocation destination. It does not require purchase-order view. A visible non-draft or an unavailable order or supplier returns `409`. The route uses the same tenant, current session, password and subscription checks as receiving. The server checks scope and selects the worksheet projection before serializing it.

The `data` object contains `id`, `shipment_number`, `status`, `revision`, `lines` and `items`. Lines contain IDs, part names, outstanding quantity and availability after other draft reservations. Inspected items contain line and part IDs, received, rejected, accepted and allocated quantities, the rejection reason and allocations with shelf locations. Supplier and cost fields are absent. Use the returned shipment revision for the existing receiving write APIs. [Worksheet read service](../backend/app/Services/Company/Procurement/ShipmentReadService.php) · [Response resource](../backend/app/Http/Resources/Company/ShipmentWorksheetResource.php)

## Worksheet and lifecycle

Send strict JSON. IDs are positive canonical decimal strings within the supported int64 range. Quantities are JSON integers, with positive fields bounded by 4,294,967,295. Numbers are normalized to uppercase ASCII. Names begin with an alphanumeric and may include dots, underscores and hyphens, up to 64 characters. Notes and rejection reasons use normalized newlines and a 2,000-character limit. Revisions are lowercase 64-digit hexadecimal strings.

- A draft can be created only for an `ordered` or `partially_received` PO with receiving capacity. The server stamps the receiver and arrival time. An empty worksheet reserves zero.
- Inspection replaces the list with 1–100 unique `{purchase_order_item_id, received_quantity, rejected_quantity, rejection_reason?}` rows for the same order. Rejected quantity is 0–gross, with a reason required above zero. Gross reserves outstanding capacity until confirmation, cancellation or revision of the draft. Other drafts' gross reservations reduce the maximum for a new inspection or confirmation. Confirmed accepted units satisfy the order. Rejected units become available for replacement when their draft is confirmed.
- Allocation replaces the list with 0–400 `{shipment_item_id, shelf_id, quantity}` rows, up to 20 distinct shelves for one item. Retained item/shelf pairs preserve IDs. The sum for each line may be below accepted in draft and must equal accepted on confirmation. Clear or reduce existing allocations before dropping or reducing an inspected line below its assigned quantity.
- Confirmation freezes the complete worksheet, sets the confirmer and time, and posts only accepted quantities. A fully rejected shipment can confirm with no allocations or movements. Cancellation is available on drafts, preserves their worksheet and releases its reservation, including an empty draft left after another shipment completes the order. Confirmed and cancelled worksheets are terminal. Shipment cancellation has no separate actor, timestamp or reason fields in this schema.

## Confirmation and replay

`OperationalWrite` owns the transaction. It locks the company, current actor and subscription, and rechecks eligibility and effective permissions. The shipment writer locks PO, lines, shipment headers, inspection items and allocations by ID within each type. Confirmation checks movement identities and locks the anchor, warehouses, floors, shelves, categories, parts and supplier. It locks exact balance pairs in part/shelf order and calculates every resulting balance before the first stock write. The transaction-owned Inventory balance writer is shared with manual operations.

Same-order lineage, inspected gross, remaining receiving capacity, accepted totals and allocations are checked under the company lock. Each positive allocation generates one `receipt` movement with the shipment allocation ID, a UUID v5 in the URL namespace derived from `urn:stockmind:shipment-allocation:v1:<company_id>:<allocation_id>`, and the original before/after balance. Confirmation adds accepted units to each PO line and moves the order to `partially_received` or `received` as appropriate. An all-rejected worksheet leaves the order `ordered` when no prior units were accepted. Each posted receipt closes its part's opening-stock window, including at untouched shelves.

The shipment ID and reviewed worksheet revision identify the confirmation. On an authorized matching retry, the service verifies the original confirmer and every movement's linkage and snapshots, then returns the same `data` with `meta.replayed: true`. A different revision or actor receives a conflict. No client-generated inventory key is needed. After a lost response, read shipment detail for its receipt or explicitly resend the same confirmation. MariaDB 10.4 can give the first timestamp column an automatic update default. Header updates explicitly retain the stored `arrived_at` so a confirmation never changes the approved revision.

## Conflicts

| 409 code | Cause |
| --- | --- |
| `shipment_number_exists` | Normalized shipment number is already used in the tenant. |
| `purchase_order_status_conflict`, `shipment_status_conflict` | Ineligible order state or a mutation on a finalized shipment. |
| `procurement_revision_conflict` | The draft changed since review. |
| `shipment_receiving_limit_exceeded` | No receiving capacity remains or gross exceeds outstanding less competing reservations. |
| `shipment_inspection_required`, `shipment_allocation_mismatch` | Inspection is missing, or allocation totals disagree with the accepted worksheet. |
| `supplier_inactive`, `part_inactive`, `category_inactive` | A required visible resource is inactive. |
| `inventory_quantity_limit_exceeded` | Any destination would overflow its unsigned balance. |
| `shipment_confirmation_conflict` | A committed confirmation belongs to another authorized actor or revision. |
| `procurement_integrity_conflict` | Inconsistent stored shipment, order or movement lineage. |

Missing, foreign, hidden or wrong-parent references return scoped 404. Submitted inactive or unassigned storage locations return 403. Invalid field shapes and bounds return 422. Session, permission and CSRF errors follow the existing Company API.

## Inspection to confirmation

Record arrival with `{"purchase_order_id":"31","shipment_number":"SH-104-A"}`. Using the returned revision, save inspection with `{"revision":"<draft revision>","items":[{"purchase_order_item_id":"42","received_quantity":6,"rejected_quantity":2,"rejection_reason":"Damaged"}]}`. The draft now reserves six and shows four accepted. Use the returned shipment item ID and revision to allocate three on one authorized shelf and one on another. Confirm with `{"revision":"<allocation revision>"}`. The receipt includes the shipment ID, original confirmer/time, worksheet revision, and two movement IDs with their part, destination, quantity and snapshots. Four units post and six of the original ten remain outstanding.

## Verification

| Check | Result |
| --- | --- |
| Full SQLite 3.39.2 in-memory suite | 118 passed, 2,334 assertions |
| Focused disposable MariaDB 10.4.32 suite | 90 passed, 1,729 assertions |
| Route, registry and source checks | Nine shipment and nine purchase-order routes within 141 relevant routes. All 46 permissions, PHP syntax checks and `git diff --check` passed. |

Feature tests cover all nine shipment routes, assignment and permission changes, draft reservations, partial receipts, rejected replacements, order completion, deterministic movement IDs, stale revision handling, lost-response reconciliation, and replay at the original revision. An overflow left the entire batch unchanged. An injected failure on the second ledger entry rolled back the first movement, balances, order counter and shipment state. Explicit retry then posted the two expected entries. Existing inventory, procurement, catalog, warehouse, authorization and capacity tests passed in the focused MariaDB run. Full Newman verification remains in Phase 04.

The MariaDB observer saw **two distinct waiting InnoDB connections in all nine races** before releasing the company-row barrier. These worker outcomes use service-level HTTP status equivalents. [Contention runner](../backend/scripts/stockmind-shipment-concurrency.php)

| Race | Observed outcomes and committed invariant |
| --- | --- |
| Duplicate confirmation | 200 and 200. One replay, one linked movement and six accepted units. |
| Competing reservations | 409 and 200. Exactly six gross reserved and zero stock movements. |
| Confirmation vs inspection on another shipment | 200 and 409. Six accepted and the competitor exceeded remaining capacity. |
| Confirmation vs inspection on the same shipment | 200 and 409. The original worksheet confirmed and the change was denied. |
| Confirmation vs allocation change | 200 and 409. The original allocation posted once. |
| Confirmation vs cancellation | 409 and 200. Cancellation won, leaving zero accepted units and zero movements. |
| Confirmation vs shelf deactivation | 200 and 409. The shelf stayed active with six units after confirmation. |
| Confirmation vs part deactivation | 200 and 409. The open order protected the part and one receipt committed. |
| Confirmation vs manual receipt at a missing balance | 200 and 201. One balance of 11 and two consecutive ledger snapshots. Only the shipment receipt increased the PO accepted counter, by six. |

Both isolated schemas finished with empty user, procurement, and inventory tables. The dedicated MariaDB listener was stopped.
