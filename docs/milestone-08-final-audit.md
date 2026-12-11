# Milestone 08 final audit

Phase 01 is a feature freeze at `816e3bcf1c122efef919de623fcff158fdfc36aa` on `main`. The existing local `origin/main` reference matches, and the index was empty at inspection. The route inventory has 114 Company, 32 Platform, six auth/CSRF and one Stripe webhook route. Five utility routes sit outside that count (root, two health routes and two framework storage routes). The permission registry has 15 Platform and 31 Company keys. Preserve current contracts, lifecycle behavior and purchased entitlements. Limit release changes to confirmed defects, hardening and rehearsals. [README](../README.md) · [Routes](../backend/routes/api.php) · [Permissions](../backend/config/permissions.php)

## Security and release priorities

| Priority and disposition | Observed boundary and next verification |
| --- | --- |
| P0 public release gate | The local template sets `SESSION_SECURE_COOKIE=false`. CORS permits credentials for one configured frontend origin and defaults to localhost. The bootstrap enables Sanctum stateful middleware and declares no application-specific trusted proxies. Verify the final ingress, selected proxy trust, HTTPS, exact origin/host, secure cookies, CSRF, private environment files and debug-off configuration on the actual target. Review the framework storage routes and permit only required exposure. |
| P0 authorization and lifecycle | Middleware applies active account, tenant session, tenant resolution, password change, company/subscription eligibility and effective permissions. Warehouse and company checks also apply at the query/write boundary. Verify guest, restricted tenant, employee and Super Admin role matrices with disposable principals, including stale credentials, permission changes, expired subscriptions, purchased flags and unauthorized warehouse aggregates and history. Preserve the Company Admin browser boundary and restricted account routes. |
| P0 Stripe sandbox | Checkout derives fixed-term USD amounts from trusted data, reconciles provider identity and waits for signed, corroborated events. Review exact amounts, event/session deduplication, account mismatch, delayed delivery, overlapping activation and manual billing, then rehearse reconciliation. The CSRF exemption is specific to the signed webhook. Live billing and refunds remain outside scope. |
| P0 AI privacy | The provider uses loopback, and Laravel selects bounded, permission-scoped facts and validates outputs. Verify conversation ownership, purchased AI and underlying feature permissions, live warehouse scope and safe fallback with synthetic records. Preserve the 30-day application visibility cutoff. Physical deletion, including its backup implications, requires separate approval. |
| P1 logs and supply chain | The API health controller logs the caught exception object on DB failure. Review sanitized failure logging and access to diagnostics on staging, especially Platform exceptions and edge/provider logs. Only environment templates are tracked and active backend/frontend environment files are ignored. Review manifests, lockfiles, artifact inputs and dependency advisories in Phase 02, using approved network access and reporting findings without printing values. |

No critical application defect was confirmed in this planning review. Public release is gated on the target configuration, recovery rehearsal and applicable verification. The source review did not use active credentials or validate an external deployment. [Middleware](../backend/bootstrap/app.php) · [CORS](../backend/config/cors.php) · [Database health](../backend/app/Http/Controllers/Api/HealthController.php) · [Stripe webhook](stripe-webhooks-api.md) · [AI boundaries](ai-assistant-api.md)

## Retained evidence and performance

Read the [Milestone 01](milestone-01-final-verification.md), [02](milestone-02-final-verification.md), [03](milestone-03-final-verification.md), [04](milestone-04-final-verification.md), [05](milestone-05-final-verification.md), [06](milestone-06-final-verification.md) and [07 final reports](milestone-07-final-verification.md). The latest retained regressions passed 157 tests on each engine, with 3,014 SQLite assertions and 2,881 MariaDB assertions. Stripe and AI Newman passed 20 and 22 requests respectively. The earlier nine collections covered 831 requests. Retained evidence includes genuine database contention, Chrome and Edge browser checks, a real USD 1.25 Stripe sandbox payment and duplicate signed delivery with one fulfillment. Postman Desktop and hosted production behavior remain unverified. No full suite was repeated in Phase 01. [Integration evidence](milestone-07-final-verification.md)

| Retained local workload | p95 | SQL statements |
| --- | ---: | ---: |
| Intelligence overview, 1 and 25 rows | 842 ms and 1,441 ms | 18 for each |
| Demand detail | 660 ms | 18 |
| Forecast and backtest | 876 ms | 18 |
| Recommendations | 653 ms | 36 |

These are 30 warm samples per workload on disposable MariaDB 10.4.32 with 100,000 movements, 500 configured pairs, two tenants and four warehouses. The earlier run overlapped regression traffic. Repeat comparable workloads and report cold and warm samples, p50/p95/p99, error and timeout rates, query counts and rows read, host limits and competing traffic. Inspect query plans on the candidate database. The movement ledger already indexes company with part, movement type or source/destination shelf and timestamp. Balances have company/part/shelf uniqueness and a company/shelf/part index. Replenishment settings are unique per company, warehouse and part. Compare first and deep pages within documented limits, including Intelligence's 25-row cap. Propose an index, pagination change or query optimization only after profiling isolates a bottleneck and explains the write/contract impact. [Benchmark](milestone-06-final-verification.md#final-performance-comparison) · [Movement indexes](../backend/database/migrations/2026_12_03_230020_create_stock_movements_table.php)

The retained bilingual Ollama run measured 3.58–15.07 seconds with a 6.32-second median across ten workflows. Measure cold model load, warm inference, concurrency and saturation separately from database time. Verify safe completion or fallback within the provider deadline and check for employee capacity, inventory and fulfillment regressions under representative contention. Preserve UTC analytics, fulfilled-demand limitations and the separation of stock from outstanding supply. [Inference evidence](ai-assistant-api.md) · [Analytics limitations](milestone-06-final-verification.md#scheduler-and-data-limits)

## Owner UI work

| Preserved path | Existing change inspected |
| --- | --- |
| `frontend/src/index.css` | Account-status spacing, cards and responsive actions, plus workspace layout hooks |
| `frontend/src/locales/company.js` | Arabic Dashboard action label |
| `frontend/src/pages/auth/AuthPages.jsx` | Shared auth layout hook, account/subscription grouping and eligible/restricted actions |
| `frontend/src/pages/company/Dashboard.jsx` | Chart layout hook |
| `frontend/src/pages/company/EmployeeDetails.jsx` | Details page layout hook |
| `frontend/src/pages/company/EmployeeForm.jsx` | Role selector inside the shared field group |

Verify these working changes and the permission, billing and settings views with real API data at 1440, 1024, 768 and 390 px in Chrome and Edge, in English LTR and Arabic RTL with both themes. Check overflow, long translated labels, action hierarchy, keyboard focus, chart resizing and account eligibility behavior. Record screen-specific issues before changing anything. Keep the six changes and `docs/milestone-01-study-guide.md` outside the Milestone 08 scopes pending separate owner authorization. Optional polish is secondary to completing the demo and passing release gates. [Implementation plan](milestone-08-implementation-plan.md)
