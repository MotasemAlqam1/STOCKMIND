# STOCKMIND Purchasing and Shipments API plan

Plan 18 new Company endpoints under `/api/company`. Phase 02 adds nine purchase-order routes, bringing the relevant total from 123 to 132. Phase 03 adds nine shipment routes, bringing it to 141 (103 Company, 32 Platform, six auth/CSRF). Preserve the 46 existing permission keys. [Lifecycle and quantities](milestone-05-business-rules.md)

## Access and routes

All routes use stateful Sanctum cookies and CSRF for writes. Apply `auth:sanctum`, `user.active`, the tenant role gate (`company_admin,warehouse_manager,warehouse_employee,purchasing_officer`), `tenant.session`, `tenant`, `password.changed`, `company.active`, `subscription.active` and every listed effective `permission` check. Resolve numeric route parameters in a scoped service query. Use `WarehouseAccessService` for resources derived from the order or allocations. Check read visibility in SQL before paging and authorize the entire affected graph inside each write transaction. [Existing authorization contract](authorization.md)

In the matrices, `PO` stands for `company.purchase_orders.`, and `S` stands for `company.shipments.`. A plus sign requires both keys. Route names start with `company.purchasing.` and end with the controller method under `orders.` or `shipments.`. Place fixed paths before numeric paths. All write results use a resource under `data`.

| Method and suffix | Effective permissions | Controller method → service | Validation contract | Success |
| --- | --- | --- | --- | --- |
| GET `/purchase-orders` | PO view | `PurchaseOrderController@index` → `ProcurementReadService::orders` | Order query | 200 paginated order summaries |
| GET `/purchase-orders/{order}` | PO view | `PurchaseOrderController@show` → `ProcurementReadService::order` | ID | 200 order detail |
| POST `/purchase-orders` | PO view + create | `PurchaseOrderController@store` → `PurchaseOrderService::create` | New order | 201 draft detail and `Location` |
| PATCH `/purchase-orders/{order}` | PO view + manage | `PurchaseOrderController@update` → `PurchaseOrderService::update` | Draft update | 200 draft detail |
| POST `/purchase-orders/{order}/submit` | PO view + create | `PurchaseOrderController@submit` → `PurchaseOrderService::submit` | Revision | 200 pending detail. Creator or Company Admin only. |
| POST `/purchase-orders/{order}/approve` | PO view + approve | `PurchaseOrderController@approve` → `PurchaseOrderService::approve` | Revision | 200 approved detail |
| POST `/purchase-orders/{order}/reject` | PO view + approve | `PurchaseOrderController@reject` → `PurchaseOrderService::reject` | Revision and rejection reason | 200 rejected detail |
| POST `/purchase-orders/{order}/mark-ordered` | PO view + manage | `PurchaseOrderController@markOrdered` → `PurchaseOrderService::markOrdered` | Revision | 200 ordered detail |
| POST `/purchase-orders/{order}/cancel` | PO view + manage | `PurchaseOrderController@cancel` → `PurchaseOrderService::cancel` | Revision and cancellation reason | 200 cancelled detail |
| GET `/shipments` | S view | `ShipmentController@index` → `ProcurementReadService::shipments` | Shipment query | 200 paginated shipment summaries |
| GET `/shipments/order-options` | S view + receive | `ShipmentController@orderOptions` → `ProcurementReadService::receivableOrders` | Receiver options query | 200 paginated scoped order options |
| GET `/shipments/{shipment}` | S view | `ShipmentController@show` → `ProcurementReadService::shipment` | ID | 200 shipment detail and confirmation receipt when confirmed |
| POST `/shipments` | S view + receive | `ShipmentController@store` → `ShipmentService::create` | New shipment | 201 draft detail and `Location` |
| PATCH `/shipments/{shipment}` | S view + receive | `ShipmentController@update` → `ShipmentService::update` | Revision and notes | 200 draft detail |
| PUT `/shipments/{shipment}/inspection` | S view + receive | `ShipmentController@inspect` → `ShipmentService::inspect` | Inspection worksheet | 200 draft detail |
| PUT `/shipments/{shipment}/allocations` | S view + receive | `ShipmentController@allocate` → `ShipmentService::allocate` | Allocation worksheet | 200 draft detail |
| PUT `/shipments/{shipment}/confirmation` | S view + confirm | `ShipmentController@confirm` → `ShipmentConfirmationService::confirm` | Revision only | 200 original confirmation receipt, `meta.replayed` false on commit and true on replay |
| POST `/shipments/{shipment}/cancel` | S view + receive | `ShipmentController@cancel` → `ShipmentService::cancel` | Revision only | 200 cancelled detail |

Company Admin has all seven keys. Warehouse Manager defaults include PO view plus all three shipment keys. Warehouse Employee defaults include S view and receive. Purchasing Officer defaults include PO view, create, and S view, and can be granted PO manage under the existing ceiling. Approval remains non-delegable. Each key is individually effective, and an explicit revocation can block a multi-key action. A shipment confirmation uses the shipment authority, with the inventory write performed internally. The manual receipt permission and existing Inventory HTTP contracts stay independent. Super Admin has no tenant route access. [Registry](../backend/config/permissions.php)

## Validation and representations

`ProcurementQuery` allowlists query fields by route name. Lists use existing paginator `data,links,meta`, `page` 1–1,000,000 and `per_page` 1–100 (default 20). Apply a stable ID tie-breaker. Accept `direction=asc|desc`, and `search` of 2–100 characters matching the normalized number. Unknown query fields and unknown JSON fields yield 422.

| Query | Additional filters | Sort |
| --- | --- | --- |
| Orders | `status` actual PO enum, `warehouse_id`, `supplier_id`, `order_number` exact normalized number | `id`, `status`, `created_at`, `expected_delivery_date`. Default ID descending. |
| Shipments | `status` actual shipment enum, `purchase_order_id`, `shipment_number` exact normalized number | `id`, `status`, `arrived_at`. Default ID descending. |
| Receiver order options | Optional `purchase_order_id`. With an ID, return the matching visible receivable order with scoped line summaries. Otherwise return only eligible order options and their anchors. | Fixed ID descending. |

Use dedicated `PurchaseOrderMutation` and `ShipmentMutation` request classes. Body and filter IDs are canonical positive decimal strings within signed 64-bit range to match current PHP model casts. Return all IDs as decimal strings. Use strict JSON integers for item quantities and reject floats, booleans and numeric strings. Positive quantities are 1–4,294,967,295, and rejected quantities also permit zero. Validate all nested keys, prohibit duplicate item or allocation identities, normalize notes/reasons to LF and trim, and bound each text field to 2,000 characters after normalization. Optional blank notes become null. Order and shipment numbers are caller-supplied ASCII, trim and uppercase, length 1–64, first character alphanumeric, subsequent characters alphanumeric, dot, hyphen or underscore. A normalized tenant collision returns 409 even if it matches a pre-existing case variant. Preserve existing stored identifiers. UI values preserve exact identifier strings and money strings.

| Body contract | JSON fields |
| --- | --- |
| New order | Required `order_number,supplier_id,warehouse_id,items`. Optional nullable `expected_delivery_date` (valid `YYYY-MM-DD`, years 1000–9999) and `notes`. Each line is `{part_id,ordered_quantity}`, 1–100 distinct parts. Currency and unit costs come from the server. |
| Draft update | Required `revision` and at least one supplied editable field from `supplier_id,warehouse_id,expected_delivery_date,notes,items`. Omitted fields are kept. A supplied `items` list replaces the draft line set with 1–100 distinct parts. |
| Revision and reasons | `revision` is 64 lowercase hexadecimal characters issued in the corresponding detail. Reject order requires nonblank `rejection_reason`. Cancel order requires nonblank `cancellation_reason`. Cancel shipment accepts only revision. |
| New shipment | Required `purchase_order_id,shipment_number`, optional nullable `notes`. Arrival time and receiver are server-assigned. |
| Inspection worksheet | `revision,items`, full replacement with 1–100 unique `{purchase_order_item_id,received_quantity,rejected_quantity,rejection_reason?}` rows. Require a reason when rejected > 0 and store null when rejection is zero. Check exact order parentage. Preserve retained shipment item IDs. |
| Allocation worksheet | `revision,allocations`, full replacement with 0–400 unique `{shipment_item_id,shelf_id,quantity}` rows, maximum 20 shelves per shipment item. Validate parentage, authorize both current and proposed locations, and preserve retained allocation IDs. Use empty array to clear draft allocations. |
| Confirmation | `{"revision":"<64 lowercase hexadecimal characters>"}`. No quantities, actor, timestamps or client-generated request UUID. Idempotency follows the reviewed shipment resource and revision. |

- Order summary exposes ID, order number, supplier/warehouse IDs and current display labels, status, currency, derived exact total, expected date and timestamps. Detail adds notes, actor IDs, approval/ordered timestamps, reason fields, revision, and ordered lines with part reference, historical cost, exact line total, ordered and accepted counters, gross/rejected confirmed totals, and outstanding quantities. Only Company Admin gets reserved and available-to-receive totals. Terminal outstanding is zero; historical unfulfilled quantity stays available as ordered minus accepted. Gross/rejected aggregates are decimal strings because repeated replacement can exceed an unsigned row. Monetary amounts are decimal strings fixed to scale three. No linked shipment children or counts in PO responses.
- Shipment summary exposes shipment ID/number, order ID/number, anchor warehouse reference, status and arrival time. Detail adds notes, receiver, confirmer and confirmation timestamps, revision, inspected rows with gross/accepted/rejected and rejection reason, and allocation IDs, quantities and scoped shelf references. Include stock movement snapshots in a dedicated `confirmation` object on confirmed detail. Shipment and receiver resources omit supplier and purchase prices. The confirmation mutation returns `data` with shipment ID, confirmed status, original confirmer/time, agreed revision and original allocation-linked movement IDs, part/shelf IDs, quantities and before/after totals. An all-rejected shipment returns an empty movements array. Read access to this receipt follows the shipment gate; separate inventory movement detail still follows Inventory rules.
- ID-only resource lookups accept numeric route parameters and normalize them before lookup. A foreign, hidden or mismatched descendant returns a scoped 404. Never pass model state from a controller or Form Request as authority for a write. Authenticated account and operation invariants are rechecked under the company lock.

## Errors and conflict matrix

Use the existing JSON error envelope. Conflicts return `{"message":"…","code":"…"}` and 409. Error messages and validation metadata do not reveal hidden identities, locations, available units or linked shipment counts.

| Status and code | Operations and conditions |
| --- | --- |
| 401, 403, 404, 419, 422, 429 | Existing session, role, permission, operational, CSRF, validation and throttling responses. Submitted same-tenant unassigned or inactive anchor/shelf gives 403. Missing/foreign IDs, wrong parentage and rows outside the read scope give 404 `resource_not_found`. Shape, bounds and required reasons give 422. |
| 409 `purchase_order_number_exists`, `shipment_number_exists` | Create collides with the tenant's normalized number. Catch only the relevant uniqueness constraint. |
| 409 `purchase_order_status_conflict`, `shipment_status_conflict` | Action not valid in the current state. Includes shipment creation/updates after an order is terminal and updates after shipment finalization. |
| 409 `procurement_revision_conflict` | A pending write or first confirmation was based on an older order or shipment snapshot. Show current detail and require review. |
| 409 `supplier_inactive`, `part_inactive`, `category_inactive` | Current resources required for the action fail lifecycle checks and are visible to the actor. Employee-hidden catalog references use 404. |
| 409 `supplier_part_ineligible`, `purchase_minimum_not_met`, `purchase_currency_conflict` | Create, edit, submit or approve detects missing/inactive terms or insufficient order quantity. Create/edit copying prices checks the source currency and currency syntax. |
| 409 `purchase_order_has_unfinished_shipments` | Order cancellation requires the existing unfinished shipments to be resolved. |
| 409 `shipment_receiving_limit_exceeded` | No unreserved outstanding capacity when recording arrival, or an inspection/confirmation exceeds outstanding less competing reservations. |
| 409 `shipment_inspection_required`, `shipment_allocation_mismatch` | Confirmation has no inspected lines, or per-line allocation does not equal accepted. Also covers allocating too much or editing inspection with incompatible allocations. |
| 409 `inventory_quantity_limit_exceeded` | Confirmation would overflow any destination balance. |
| 409 `shipment_confirmation_conflict` | Already confirmed with a different revision or by another actor, after authorization and visibility checks. |
| 409 `procurement_integrity_conflict` | Unexpected legacy status, inconsistent counters, broken scoped lineage or movement identity. Preserve rows and investigate instead of rewriting them. Public wrong-parent input still gives 404. |

## Review and recovery example

Create order `PO-104` for ten units, submit, approve and mark ordered, using each current order revision. Record shipment `SH-104-A` and save inspection of six gross with two rejected and a reason. Allocate three accepted units to one authorized shelf and one to a second. Save returns the final worksheet revision. Confirm with that revision. Two receipt movements and four accepted units commit together, leaving the order partially received and six units outstanding. After a lost confirmation response, read the shipment detail or explicitly resend the same revision. A matching replay returns those two movement IDs. Create can be reconciled by exact scoped number after a lost response and must never be retried automatically. [Business rules and idempotency](milestone-05-business-rules.md#durable-confirmation-identity)
