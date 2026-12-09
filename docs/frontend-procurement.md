# STOCKMIND React procurement

Purchase Orders and Shipments run inside the Company Admin operational workspace. Company eligibility, session, password-change and backend permission checks use the existing guards. Platform and restricted tenant routes retain their established behavior. [Purchase Order API](purchase-orders-api.md) · [Shipments API](shipments-api.md)

## Connected endpoints

All paths below are relative to `/api/company`. Each client method uses the existing Axios and cookie-based Sanctum stack.

| Endpoint | React workflow |
| --- | --- |
| GET `/purchase-orders` | Purchase Order list with filters and pagination |
| GET `/purchase-orders/{order}` | Detail, edit form, and shipment quantity context |
| POST `/purchase-orders` | New order page |
| PATCH `/purchase-orders/{order}` | Draft edit page |
| POST `/purchase-orders/{order}/submit` | Submit for approval dialog |
| POST `/purchase-orders/{order}/approve` | Approve dialog |
| POST `/purchase-orders/{order}/reject` | Reject with a reason |
| POST `/purchase-orders/{order}/mark-ordered` | Release for receiving |
| POST `/purchase-orders/{order}/cancel` | Cancel the remaining order quantity |
| GET `/shipments` | Shipment list and order filter |
| GET `/shipments/order-options` | Bounded receivable order picker or deep-linked arrival prefill |
| GET `/shipments/{shipment}` | Worksheet, status and committed receipt |
| POST `/shipments` | Arrival page |
| PATCH `/shipments/{shipment}` | Arrival notes dialog |
| PUT `/shipments/{shipment}/inspection` | Inspection page |
| PUT `/shipments/{shipment}/allocations` | Allocation page |
| PUT `/shipments/{shipment}/confirmation` | Reviewed-revision confirmation dialog |
| POST `/shipments/{shipment}/cancel` | Cancel shipment and release its draft reservation |

## Components and workflows

- `ProcurementWorkspace.jsx` mounts lazy order and shipment routes beneath the Company operational guard. `services/procurement.js` defines the HTTP methods. The shared list, section, form, modal, record picker and resource components handle pagination, loading, field labels, focus, and feedback.
- `PurchasingOrders.jsx` renders the list, details and full create/edit form. The form fetches active suppliers and eligible terms and keeps IDs as decimal strings. A different supplier clears the draft line selection. The API snapshots prices. The frontend displays currency and exact three-place totals from the server and does no money arithmetic. Saved detail shows accepted, rejected, outstanding, unfulfilled and authorized reservation quantities.
- `Shipments.jsx` displays the list, full arrival page, shipment detail and confirmation receipt. Arrival notes and cancellation use dialogs. The receipt links to immutable Inventory movement details. `ShipmentWorksheets.jsx` renders full inspection and allocation pages. Inspection validates gross, rejected, reason, available capacity and prior allocations. Allocation uses dependent warehouse, floor and shelf pickers, supports drafts and displays the quantity left to allocate per item.
- Confirmation shows the accepted quantity and every destination before posting. The dialog freezes the shipment ID and exact reviewed revision before the first request. Network failures, HTTP 419, 429 and server errors require an explicit retry using that same body while the dialog stays open. The shared interceptor refreshes CSRF without replaying the request. A stale or conflicting command offers status refresh for a new review. The dialog also offers a read-only status check after an ambiguous failure.
- After a lost result or browser reload, shipment detail is authoritative. It shows the existing receipt if committed, or the draft with its latest revision for explicit review. Revisions and private notes are kept out of persistent browser storage. Successful changes refresh their detail, and order, shipment, Inventory and movement views fetch live data when opened. The existing authentication and operational redirects handle 401 and applicable 403 responses. Scoped 404, conflict, field validation and waiting-period messages use the shared error UI.

Shipment history has no separate cancellation actor, cancellation reason or inspection audit state in the current schema. The frontend uses the available worksheet data and confirmation receipt. [Backend verification and schema limits](milestone-05-phase-04-verification.md)

## Browser verification

The production preview used real Laravel HTTP with a verified disposable MariaDB 10.4.32 schema, database-backed sessions and cache, and loopback origin. Chrome observed successful requests for all 18 procurement endpoints. The browser created, edited, submitted, approved, ordered, rejected and cancelled orders. An independent supplier-term change from `19.450` to `27.125` left the existing order line at `19.450` and its saved ten-unit total at `194.500`.

The shipment run rejected a stale worksheet revision, prevented a gross count above available capacity, cancelled a competing reservation, and blocked allocation above accepted quantity. It allocated four acceptable units across two shelves from six received and two rejected. The later replacement shipment posted six and completed the order. Independent database reads found shelf balances of 9 and 1, three immutable allocation-linked receipts, accepted order quantity 10, and unchanged protected rows.

Chrome dropped a real committed first confirmation response before React received it. The view kept the reviewed revision and sent the same body only after the tester selected **Retry confirmation**. The API returned the original receipt. The second confirmation exercised real HTTP 419 and required an explicit retry after CSRF refresh. Chrome also checked Company Employees, restricted account routing, Inventory totals and movement history, Platform Companies and Users, login and logout.

Chrome 158.0.8127.108 and Edge 158.0.4370.61 each passed 96 layout checks. The matrix covered the order list, new order form with supplier selected, shipment list, arrival form, inspection and allocation at 1440, 1024, 768 and 390 px. Each page was checked in English LTR and Arabic RTL, with light and dark themes. The final matrix checked translated form labels, associated controls, page width and action bounds. The Chrome workflow also used Escape to close a dialog and verified that focus returned to its trigger. Both browsers reported zero uncaught exceptions and application console errors. These were focused accessibility checks.

`npm.cmd run lint`, `npm.cmd run build` and `git diff --check` passed. Backend verification from Phase 04 was reused. Disposable fixtures and the test trigger were removed, and the owned listeners closed. Browser evidence remains outside the repository.

The final integration recheck, checkpoint manifest and Smart Inventory Intelligence handoff are documented in the [Milestone 05 final report](milestone-05-final-verification.md).
