# STOCKMIND Milestone 05 final verification

The Company workspace integrates purchase orders, receiving, inspection, multi-shelf allocation and reviewed-revision shipment confirmation. The backend checkpoint contains all 18 procurement routes. [Purchase Orders API](purchase-orders-api.md) · [Shipments API](shipments-api.md) · [Frontend workflows](frontend-procurement.md)

## Final verification

The route audit confirmed 141 relevant routes, comprising 103 Company, 32 Platform and six auth/CSRF routes. Each procurement group has nine routes. All 46 permissions were preserved.

| New check | Result |
| --- | --- |
| SQLite 3.39.2, isolated in memory | 118 tests passed, 2,334 assertions |
| MariaDB 10.4.32, verified disposable regression schema | 118 tests passed, 2,241 assertions |
| Focused HTTP, verified disposable Laravel and MariaDB | Guest access returned 401. The authorized detail returned an exact `170.150` order total and three allocated draft units. A second tenant received 404. |
| Chrome 158, live React, Laravel and disposable MariaDB | All 18 procurement endpoints succeeded through the workspace. The smoke also covered Inventory balances and movement history, Company employees, restricted account routing, and Platform companies and users. |
| Chrome 158 and Edge 158, responsive and accessibility smoke | 96 checks per browser across six screens, four widths (1440, 1024, 768 and 390 px), English LTR, Arabic RTL, and both themes. The checks passed with zero uncaught exceptions and zero application console errors in both browsers. Chrome verified keyboard dismissal and focus restoration in the approval dialog. |
| Frontend and Git | `npm.cmd run lint`, `npm.cmd run build` and `git diff --check` passed. The manifest review included whitespace checks on its new files. |

The browser smoke verified the historical unit price of `19.450` and order total of `194.500` after the supplier price changed to `27.125`. One shipment accepted four of six inspected units. A separate draft reserved four units and released its reservation on cancellation. The replacement shipment accepted the remaining six units. Allocation above accepted quantity was rejected. A stale worksheet received 409 and could reload the current revision. After simulating a dropped confirmation response, the same reviewed revision succeeded on explicit retry with one inventory posting. The browser also recovered from an actual 419 through an explicit retry. MariaDB verified a received order, final shelf balances of 9 and 1, three linked movements, and unchanged protected rows. The full regression suites covered atomic rollback and database integrity.

The first Chrome run timed out in the browser automation connection. The retry passed after increasing automation timeouts and preventing background throttling. Both disposable MariaDB schemas were checked for leftover test records and triggers before the test instance shut down. Accessibility verification was a focused smoke check.

## Reused evidence

Phase 04 used Newman against real Laravel and disposable MariaDB. Eight suites passed with 759 requests and 1,351 assertions. Its 14 Inventory reruns and two new procurement races had two independent InnoDB waiters each. The 16 earlier procurement contention cases remain valid. There is no backend change after the seven backend checkpoints. Newman and contention tests were reused. Postman Desktop interaction remains untested. [Backend and HTTP verification](milestone-05-phase-04-verification.md)

Phase 05 exercised all 18 frontend routes, a real lost confirmation response, stale revisions, HTTP 419 recovery, and 96 layout checks per browser. Shipment cancellation and inspection retain their documented schema audit limits. [Phase 05 browser verification](frontend-procurement.md#browser-verification)

## Existing backend checkpoints

On `main`, the base is `6beee0f0b4f04ac4ef86408c1fa8978dc077986d`. The seven commits below are present and cover 40 unique paths. Current HEAD is `9365c54e36b493b70c05365f18aacf58c07e8e21`. The local branch is seven commits ahead of its existing `origin/main` tracking reference and zero behind.

| Commit | Committed scope |
| --- | --- |
| `9157568` | Procurement business rules and API planning |
| `6986864` | Purchase Order backend |
| `8572062` | Purchase Order feature tests |
| `7f16fdb` | Shipment inspection, allocation, atomic confirmation and shared inventory posting |
| `01f991a` | Shipment tests and procurement contention |
| `34b775a` | Guarded Postman and Newman coverage |
| `9365c54` | Procurement API guides, backend verification and React handoff |

## Remaining 17-path checkpoint manifest

The two proposed commits depend on the existing backend checkpoints. Shipments and Purchase Orders share the adapter, lazy route module, navigation, translations and cross-links. Keep those frontend changes together so the first commit has a complete workspace. The documentation commit follows it. Whole paths can be staged. No partial staging is required.

### 1. `feat: add purchasing and shipments to the Company workspace`

```text
frontend/src/context/Preferences.jsx
frontend/src/layouts/CompanyLayout.jsx
frontend/src/locales/procurement.js
frontend/src/pages/company/CompanyWorkspace.jsx
frontend/src/pages/company/operations/RecordPicker.jsx
frontend/src/pages/company/procurement/ProcurementUI.jsx
frontend/src/pages/company/procurement/ProcurementWorkspace.jsx
frontend/src/pages/company/procurement/PurchasingOrders.jsx
frontend/src/pages/company/procurement/ShipmentWorksheets.jsx
frontend/src/pages/company/procurement/Shipments.jsx
frontend/src/pages/company/procurement/options.js
frontend/src/pages/company/procurement/procurement.css
frontend/src/services/procurement.js
frontend/src/utils/errors.js
```

### 2. `docs: finalize procurement verification and inventory intelligence handoff`

```text
README.md
docs/frontend-procurement.md
docs/milestone-05-final-verification.md
```

The six Milestone 02 UI polish paths remain separate.

- `frontend/src/index.css`
- `frontend/src/locales/company.js`
- `frontend/src/pages/auth/AuthPages.jsx`
- `frontend/src/pages/company/Dashboard.jsx`
- `frontend/src/pages/company/EmployeeDetails.jsx`
- `frontend/src/pages/company/EmployeeForm.jsx`

The owner's `docs/milestone-01-study-guide.md` remains untracked and outside the manifest. The review of the 17 paths found no credentials, private keys or active session values. Exclude active environment files, private exports, dependencies, build output, databases, browser profiles and temporary verification logs. Before any owner-approved checkpoint, compare staged paths with the literal group list, verify the staged diff and secret scan, and retain the configured author and committer attribution. The index is currently empty.

## Milestone 06 Smart Inventory Intelligence handoff

- **Demand history.** Use committed `stock_movements` where `movement_type=issue` and `issue_reason=demand`. Attribute demand to the source shelf's floor and warehouse, and use `occurred_at` with explicit UTC window boundaries. Internal use, other issues, receipts, opening balances, transfers and adjustments have different semantics. Reversal linkage exists in the schema. Current endpoints create no reversals. Decide how any existing reversal-linked data should affect demand before publishing a forecast. [Inventory operation contracts](inventory-stock-operations-api.md)
- **Outstanding inbound.** For `ordered` and `partially_received` lines, use `ordered_quantity - received_quantity`, where the stored received counter represents confirmed accepted units. Draft gross reservations constrain receiving capacity and are already within outstanding. Rejected units remain outstanding until accepted replacement. Exclude cancelled, rejected, received, draft, pending approval and unreleased approved orders from committed inbound. Attribute outstanding inbound to the order's warehouse and use its expected delivery date. The confirmed movement records the actual destination. [Purchasing business rules](milestone-05-business-rules.md#shipment-lifecycle-and-receiving-policy)
- **Stock availability.** Aggregate `inventory.quantity` across tenant- and assignment-scoped warehouse, floor and shelf rows. Keep confirmed inbound and on-hand distinct so a receipt is counted once. A missing balance contributes zero for availability while stored zero balances remain useful for history. Current stock balances have no separate outbound reservation field. [Inventory read and quantity rules](milestone-04-business-rules.md)
- **Replenishment settings.** The existing table has one row per tenant, warehouse and part. It stores minimum and safety stock, demand window default 30 days, required target coverage, dead-stock window default 90 days, and an optional preferred supplier. Tenant-composite foreign keys and the unique key already exist. MariaDB requires positive day settings. Validate active supplier-part terms, minimum quantity and lead time when using a preferred supplier. [Replenishment schema](../backend/database/migrations/2026_12_03_230021_create_replenishment_settings_table.php) · [Supplier terms](catalog-supplier-api.md)
- **Authorization and scope.** Start with existing tenant, operational and assignment guards. Review `company.reports.view` and the entitlement-backed `company.forecasting.view` with the purchased `has_forecasting` snapshot. The current schema provides the history, settings and inbound data for on-demand calculations. Forecast model persistence, setting defaults when rows are missing, scheduling, and automated ordering remain separate Milestone 06 decisions. [Permission registry](../backend/config/permissions.php)
