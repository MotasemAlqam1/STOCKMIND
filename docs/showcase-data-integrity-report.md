# Showcase data integrity report

**Historical verification.** This report records the initial isolated showcase fixture before the final jury package added representative images. Financial figures, history, and clone mutations are synthetic demonstration records.

## Reconciliation

| Check | Verified baseline |
| --- | --- |
| Tenant setup | Seven fictional companies, 17 subscription records, 12 main-tenant employees, 11 active, 12 warehouse assignments |
| Catalog and locations | 17 categories, 500 parts, 15 suppliers, 500 supplier-part offers, 3 warehouses, 6 floors, 60 shelves |
| Closing balances | 500 of 500 matched the manifest by part and shelf. 18,139 units total, 71 zero balances, no negative balance. |
| Chronological movements | 500 openings, 16,071 demand issues, 1,001 receipts. All 17,572 reconciled by timestamp date, source, destination, and before and after quantities. |
| Linked receipts | 60 shipment allocations each posted one confirmed receipt. The remaining 941 receipts matched the standalone synthetic events. |
| Procurement | 80 orders and 80 items. 60 received orders and 20 drafts. 60 confirmed shipments, 60 inspected items, and 60 shelf allocations. |
| Exact order totals | Received orders JOD 155,268.806. Draft orders JOD 13,068.300. Costs matched the supplier-offer snapshots and used exact decimal arithmetic. |
| Scope and capacity | The baseline manager's assigned warehouse exposed 6,078 units. The separate Business tenant's read returned zero stock. The primary purchased Enterprise snapshot has unlimited capacity and both forecasting and AI. |
| Repeat setup | Verified the existing rows as a repeat run with identical counts, balances, and shipment linkage. |

The loader verified manifest uniqueness and valid references before database writes. The live checks also checked names and generated SKU format, supplier terms, the active location hierarchy, date-ordered movement snapshots, and confirmation linkage. All billing records are synthetic manual entries.

## Forecast and recommendation results

The actual Laravel services ran with a fixture-only UTC cutoff on 2026-12-12 and seven-day forecast horizons. These are fulfilled-demand simulations. They do not estimate lost demand.

| Input label | Eligible days | Observed units | Actual classification or sufficiency | Seven-day forecast | Actual recommendation |
| --- | ---: | ---: | --- | ---: | --- |
| Fast | 90 | 134 | Fast moving | 10.422 | 68 units, JOD 3,745.236 |
| Steady | 90 | 26 | Slow moving | 2.022 | No order needed |
| Slow | 90 | 3 | Slow moving | 0.233 | No order needed |
| Seasonal | 90 | 13 | Slow moving | 1.011 | No order needed |
| Dead | 0 | 0 | Insufficient history | Unavailable | Insufficient history |
| Stockout | 90 | 0 | No observed demand | 0.000 | 10 units, JOD 185.050 |
| Insufficient | 6 | 0 | Insufficient history | Unavailable | Insufficient history |

The neutral input profile labels are scenario descriptions. They are not forced classifications. In particular, the prepared dead sample did not establish an eligible window. The stockout sample has zero on hand and zero observed demand. Its replenishment policy and supplier minimum produce a recommendation through the real algorithm.

## Regression

- Full isolated MariaDB PHPUnit run completed with 164 reported tests, 4 SQLite-only tests skipped, 160 executed tests passed, and 2,946 assertions. It used a separate dedicated regression schema. The skipped tests exercise committed image-file effects on in-memory SQLite.
- Focused SQLite catalog, bilingual images, inventory, procurement, and Intelligence checks passed with 41 tests and 1,183 assertions.
- Frontend lint, five frontend tests, and production build passed. PHP syntax and route/permission audits passed. The existing 156 relevant routes and 46 permissions were verified.

## Browser, real AI, and clone mutations

- Chrome 158 and Edge 158 each passed 16 Platform and 16 Company renders at 390 and 1440 px. The combinations covered English LTR, Arabic RTL, light mode, and dark mode. Each run checked the page heading, loaded resource, and overflow. No application console errors were recorded. Raw captures and result files remain in the private verification record.
- The restored clone used real local Ollama `qwen3.5:4b` through Laravel HTTP. English and Arabic each returned the verified stock fact of 11 units for the selected part and warehouse, with one source reference and outcome `answered`. Observed times were 11.93 s and 4.02 s respectively. These are individual observations.
- The clone posted a two-unit stock receipt. The first request returned 201 and its idempotent replay returned 200 with the same movement ID. Stock rose from 11 to 13 once. Starter could create its first warehouse and received 409 `warehouse_limit_reached` on the second. The Business tenant received 404 for the primary tenant's part and saw zero stock. After the manager changed their temporary password on the clone, assigned warehouse stock was 6,080 units and an unassigned warehouse returned 403.
- The private SQL backup and its SHA-256 manifest verified and restored into a fresh isolated database. After clone mutations, the baseline independently reverified at 17,572 movements, 18,139 units, and 60 linked receipts. The script-owned services were stopped. The backup and runtime evidence were retained privately.

The dated history tests use synthetic records. Stripe stayed disabled. The checks cover local deployment and do not assert public hosting readiness.
