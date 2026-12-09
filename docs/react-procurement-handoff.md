# STOCKMIND React Procurement handoff

Phase 05 can integrate the 18 implemented procurement endpoints in the existing Company Admin workspace. Reuse Axios/Sanctum, company eligibility and forced-password guards, shared pagination, forms, resource pickers, loading and error states, React Router and locale/theme controls. Keep backend Warehouse Manager, Warehouse Employee and Purchasing Officer authorization intact while using the existing Company Admin React workspace. [Authorization](authorization.md)

## Endpoint mapping

The paths below are relative to `/api/company`. Order actions require order view plus their create, manage or approve key. Shipment actions require shipment view plus receive or confirm where listed. Backend role, assignment and eligibility checks remain authoritative.

| UI action | Method and path | Wiring |
| --- | --- | --- |
| Browse purchase orders | GET `/purchase-orders` | Server pagination, status, supplier, warehouse and number filters |
| View order | GET `/purchase-orders/{order}` | Prices, revisions, order lines, status, dates, outstanding quantities |
| Create order | POST `/purchase-orders` | Supplier, warehouse, eligible supplier parts and quantities |
| Edit draft | PATCH `/purchase-orders/{order}` | Editable fields and current revision. A supplied items list replaces the draft list. |
| Submit draft | POST `/purchase-orders/{order}/submit` | Current revision, create permission, creator or Company Admin |
| Approve | POST `/purchase-orders/{order}/approve` | Current revision, approve permission and explicit review |
| Reject | POST `/purchase-orders/{order}/reject` | Current revision, approve permission and required reason |
| Mark ordered | POST `/purchase-orders/{order}/mark-ordered` | Current revision and manage permission |
| Cancel order | POST `/purchase-orders/{order}/cancel` | Current revision, manage permission and required reason |
| Browse shipments | GET `/shipments` | Paginated list and order, status and number filters |
| Pick receivable order | GET `/shipments/order-options` | Receive permission. Select one order ID to load eligible lines. |
| View shipment | GET `/shipments/{shipment}` | Worksheet, immutable arrival time, revision and receipt if confirmed |
| Record arrival | POST `/shipments` | Order ID, shipment number and optional notes |
| Edit arrival notes | PATCH `/shipments/{shipment}` | Latest revision and nullable notes |
| Inspect | PUT `/shipments/{shipment}/inspection` | Latest revision and complete gross/rejected worksheet |
| Allocate | PUT `/shipments/{shipment}/allocations` | Latest revision and complete array of item/shelf allocations |
| Confirm | PUT `/shipments/{shipment}/confirmation` | Confirm permission and reviewed revision |
| Cancel draft | POST `/shipments/{shipment}/cancel` | Receive permission and latest revision |

## Company workspace workflows

- Add a bounded order list and draft editor. Use the existing warehouse and supplier-term endpoints for active options. Send IDs as canonical decimal strings and quantities as bounded integers. Show captured currency and unit costs from the order, with fixed three-place decimal totals as strings. Display localized grouping from string parts or exact integerized values and avoid `Number` for monetary amounts. A saved price stays historical when live supplier terms change.
- Render controls by returned order status and effective permissions. Drafts can be edited and submitted, pending orders approved or rejected, approved orders marked ordered, and terminal states viewed. Explain when unfinished shipments block cancellation, especially after partial receiving. Show per-line ordered, confirmed accepted, rejected, outstanding and unfulfilled quantities according to scope.
- In shipment inspection, start from receiver order options. Distinguish gross, rejected and derived accepted. Collect a reason for any rejection. In allocation, use dependent warehouse → floor → shelf pickers on each row and request existing active scoped storage endpoints. Label each destination and show per-item accepted, allocated and remaining-to-allocate values. Require equality for confirmation, support multiple shelves, and show the all-rejected path with no stock movements. Display reserved and available-to-receive only where the backend exposes them.
- Review the final worksheet before confirmation and freeze its shipment ID and revision until the result is known. Never automatically replay a write. On HTTP 200, show the committed receipt and distinguish `meta.replayed`. Refetch order, balances, and movement history. After a lost response or reload, read shipment detail first. Show the committed receipt if present. If still draft, require an explicit review and retry of the same revision when unchanged. The mutation accepts only the revision, with no Inventory Idempotency-Key header. Never persist notes or credentials in retry state.
- Surface 422 field-level errors and scoped 404s. Refresh CSRF after 419, then require explicit retry. For stale revision or confirmation conflicts, refetch and show the authoritative worksheet or receipt. Keep capacity and allocation limit errors actionable and avoid repeating failed writes. Follow existing 401/403 operational redirects and preserve restricted workspace navigation. [Order errors](purchase-orders-api.md#conflicts-and-locking) · [Shipment errors](shipments-api.md#conflicts)
- Preserve English LTR, Arabic RTL, light/dark themes and accessible controls. Use wrapping labels and responsive controls for 1440, 1024, 768 and 390 px. Preserve exact IDs in mixed-direction text and use LTR number inputs where needed. Keep shipment cancellation and inspection audit fields limited to what the API returns. [Order API](purchase-orders-api.md) · [Shipment API](shipments-api.md)
