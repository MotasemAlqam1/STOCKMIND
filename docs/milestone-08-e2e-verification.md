# Milestone 08 end-to-end verification

Phase 04 rehearsed the graduation workflows against isolated loopback MariaDB 10.4.32 and the existing React and Laravel apps. The dataset was built from the existing seeders, user factory, migrations and business services. The guarded setup and ledger verifier are CLI scripts. The reset rehearsal selected a fresh empty schema and preserved the previous schemas. [Demo guide](graduation-demo-guide.md) · [Phase 02 review](milestone-08-security-performance-review.md) · [Phase 03 browser matrix](milestone-08-ui-polish.md)

## Opening dataset

| Records | Counts |
| --- | --- |
| Companies, plans, subscriptions, payment records | 6, 3, 4, 4 |
| Accounts and warehouse assignments | 10 accounts across all five roles, 3 assignments |
| Warehouses, floors, shelves | 3, 4, 4 |
| Categories, parts, suppliers, supplier terms | 3, 6, 2, 4 |
| Balances and movements | 5 locations, 51 units total, 226 movements |
| Procurement | 1 purchase order, 1 line, 2 shipments (1 confirmed, 1 draft), 2 shipment items, 4 allocations |
| Replenishment and inbox | 5 settings, 1 alert, 0 seeded AI turns |

The ledger verifier reproduced every before/after stock balance, matched confirmed allocation receipts and reconciled accepted purchase order counters. Two independent builds on empty schemas produced the same counts and analytics for the same UTC day. The CLI rejected a populated schema, a wrong data directory and the development schema name. [Setup and guards](../backend/scripts/stockmind-graduation-demo.php) · [Fixture and ledger logic](../backend/scripts/stockmind-graduation-fixtures.php)

| Amman Central part | Verified 100-day view |
| --- | --- |
| BRK-204 brake pads | 200 fulfilled units over 100 eligible days, fast moving, 8 opening-demo units on hand. Seven-day forecast 14.000 with 60 evaluated backtest days. |
| OIL-108 oil filters | 20 fulfilled units over 100 eligible days, slow moving, 25 units on hand. |
| DRM-030 brake drums | 100 eligible days with observed zero demand. Dead stock, 18 units on hand. |
| CAB-022 cabin filters | 100 fulfilled units over 100 eligible days, zero on hand, immediate stockout risk. Preferred supplier targets 19 units, MOQ raises it to 24 at 198.000 JOD. |
| SPK-710 spark plugs | No eligible observations. Insufficient history. |

## Workflow evidence

| Layer | Actual result |
| --- | --- |
| Real Laravel HTTP, 58 requests | Registered a synthetic company, confirmed restricted access, approved through Platform, activated a manual subscription and verified access and paid billing. Exercised employee permission revoke/reset, warehouse-assignment denial and foreign-tenant 404. Created warehouse, floor, shelf, category and part. |
| Inventory and procurement over HTTP | Opening Stock replay returned the original movement. Ten opening units, an internal transfer of three and an issue of one left balances of 7 and 2. Confirmed the draft brake-pad shipment and replayed the same revision. Accepted and inventory rose from 8 to 11. Outstanding fell from 12 to 9. The persisted ledger reconciled 231 movements, 7 locations, 63 units and 4 allocation receipts after the rehearsal. |
| Intelligence and alerts | Verified forecast, exact recommendation and the seeded inbox alert. The production alert command dry run checked five pairs and five recipients with zero changes. |
| Real local Ollama over Laravel HTTP | English and Arabic answers both reported the verified 11 brake-pad units with source references. Requests completed in 11.25 s and 3.75 s. Atlas's AI history request returned 403. |
| Stripe and AI Newman | The existing guarded runner used a separate disposable schema, real HTTP and provider doubles. Stripe passed 20 requests and 35 assertions. AI passed 22 requests and 34 assertions. It verified signed payment fulfillment and duplicate safety, purchased AI and persistence invariants. The demo also verified a Stripe status read and disabled initiation. |
| Chrome 158.0.8127.108 | Forecast chart, exact recommendation, alert inbox and Arabic RTL assistant passed with zero application console errors or uncaught exceptions. Opening the handoff produced zero order POSTs. Explicit submission produced one draft with 24 units at 8.250 JOD each, verified in MariaDB. The Phase 03 Chrome and Edge layout results remain applicable. |
| Regression and repository checks | SQLite passed 158 tests and 3,018 assertions. Disposable MariaDB passed 158 tests and 2,885 assertions. Frontend lint and production build, syntax for both CLI scripts, route and permission audit (153 and 46), and whitespace checks passed. |

The previous USD 1.25 real Stripe sandbox payment and duplicate signed delivery remain the evidence for live sandbox behavior. No additional payment was made. Postman Desktop interaction has a manual checklist and remains unverified. The browser rehearsal used a single headless Chrome workflow and retained the two-browser matrix from Phase 03. Phase 04 left local scheduler and backup/recovery rehearsal to Phase 05. Production TLS and hosted load verification are outside the approved local deployment. [Real Stripe evidence](stripe-webhooks-api.md#stripe-sandbox-verification) · [Deployment plan](milestone-08-deployment-plan.md)

The disposable listener processes were stopped. Synthetic schemas and private process settings remain outside the repository in `%TEMP%/stockmind-graduation-m08p04`. Only the two CLI scripts and these two documents belong to this phase. The owner files, patches and development database were preserved. The local graduation demo is ready for rehearsal and Phase 05 is ready for separate authorization.
