# Demand Analytics & Replenishment Settings

Phase 02 implements four routes. The application has 145 relevant routes (107 Company, 32 Platform and six auth/CSRF) and 46 permission keys. The new routes use the existing Sanctum, active account, tenant session, tenant, temporary-password, active company and subscription middleware. Warehouses must be active and assigned for employees. Parts and categories must be active. A foreign warehouse or part returns 404. An existing same-company warehouse outside the operational scope returns 403.

| Method and path relative to `/api/company/inventory-intelligence/warehouses/{warehouse}` | Effective permissions | Request and 200 response |
| --- | --- | --- |
| GET `/overview` | `company.reports.view`, `company.inventory.view` | `part_id`, `window_days` (7–180), `page` (1–1000), `per_page` (1–25, default 15). Returns `data`, `links` and `meta`. Lists persisted settings pairs by part ID with demand, availability and classification. |
| GET `/parts/{part}/demand` | `company.reports.view`, `company.inventory.view` | Optional `window_days` (7–180). Returns `data` with the overview fields and daily `series`. Direct lookup includes an active pair with no saved settings. |
| GET `/parts/{part}/settings` | `company.inventory.view`, `company.forecasting.view` | No query parameters. Returns `data` with settings, IDs, `persisted` and nullable `preferred_supplier_eligible`. No row is created by reading virtual defaults. |
| PUT `/parts/{part}/settings` | `company.inventory.view`, `company.forecasting.view`, `company.settings.manage`, Company Admin role | Complete JSON object. Returns the saved settings envelope and uses the same response for an identical retry. |

Observed-demand endpoints require a valid operational subscription. Settings additionally require JSON boolean true for `has_forecasting` in the **purchased** subscription snapshot. IDs in responses are strings. Unsupported query/body fields and invalid inputs return 422. Missing credentials return 401, including invalid tenant sessions. Existing authorization failures return 403, with `feature_unavailable` for a missing forecasting entitlement after the permission check. Same-tenant ineligible preferred terms return `replenishment_preference_ineligible` (409). Invalid persisted data that prevents calculation returns `intelligence_integrity_conflict` (409). Cookie-based PUT uses existing CSRF protection. The tenant/user limit is 30 reads and 10 writes per minute (429). MariaDB analytics statements exceeding two seconds return `intelligence_query_budget_exceeded` (503).

### Settings example

```json
{
  "minimum_stock": 4,
  "safety_stock": 3,
  "demand_window_days": 30,
  "target_coverage_days": 10,
  "dead_stock_days": 90,
  "preferred_supplier_id": null
}
```

Stock values accept integers 0–4,294,967,295. Demand and dead-stock windows accept 7–180 days, and target coverage accepts 1–90. Set preference to an eligible same-tenant supplier ID or explicit null. An inactive or invalidated saved preference remains visible and is flagged false. Defaults are zero minimum/safety, 30-day demand/target, 90-day dead stock and null preference. PUT rechecks the company, account, session, subscription, permissions, active pair and supplier terms through the company-first write transaction. A unique company/warehouse/part key protects storage. Identical writes preserve the prior timestamp. Distinct writes serialize with last-writer-wins semantics.

### Demand and procurement examples

UTC ranges are half-open. The analysis stops at today's midnight and begins no earlier than the first complete day after the earliest visible ledger touch in the 360-day anchor scan. Employee transfer visibility requires both endpoints inside their assigned active hierarchy. Admin history can include the scoped warehouse's inactive descendants. Availability always uses only the active hierarchy. Count only `issue` with `issue_reason=demand`. An eligible day without genuine demand contributes zero. An unobserved or incomplete day returns null and leaves the denominator. A visible same-warehouse reversal invalidates the linked issue day, with reversal visibility bounded by the date cutoff.

Sufficiency requires at least seven complete days and at least the ceiling of 75% of the requested days. A day invalidated inside the demand window yields `incomplete_history`. With 7 units over 7 eligible days and 15 units on hand, `average_daily_demand` is `"1.000"`, `stock_coverage_days` is `"15.000"`, and classification is `fast_moving`. Six covered days in a seven-day request yield `insufficient_history`. Nine zero-issue days in a 12-day request yield `zero_observed_demand`, average `"0.000"` and null coverage. Stock with a complete 90-day period of no demand is dead stock. The exact ratio drives the 1-unit/day fast-moving threshold before display rounding. A recorded issue that empties one shelf is reported as a potential depletion signal.

Overview and demand expose no procurement quantities. `SupplySnapshot::procurement()` provides an authorized, tenant- and warehouse-scoped internal input for Phase 03. Read stock and open PO counters in one consistent snapshot. For `ordered` and `partially_received` lines, outstanding is ordered less confirmed accepted. Draft shipment reservations and rejected pieces add no availability. In the test, 14 ordered minus 8 accepted leaves 6 dated units in the anchor warehouse, despite a draft reservation of 4. Adding 6 overdue, 3 undated and 4 beyond day 455 yields 19 outstanding and 10 dated. On-hand remains 8. The method returns individual due-date buckets up to day 455, plus the later, overdue and undated totals. It does not read draft shipments or disclose multi-location details.

## Verification

- Full in-memory SQLite passed 123 tests with 2,440 assertions. Focused disposable MariaDB passed 21 tests with 530 assertions. Coverage includes UTC boundaries, genuine issue filtering, observation coverage, reversal linkage, warehouse assignments, permissions, strict entitlement, settings inputs and idempotence, PO counters and shipment regressions.
- On MariaDB 10.4.32, a disposable two-tenant, four-warehouse fixture contained 500 configured pairs and 100,000 movements, including a high-volume part. Across 30 warm runs, p95 was 676 ms for one overview row, 969 ms for 25 rows and 525 ms for detail. All used 20 SQL statements including access checks and connection setup/reset. EXPLAIN used existing tenant/shelf/time and tenant/part/time ledger indexes and the tenant/reversal index. An initial MariaDB plan timed out because the dependent reversal lookup used only the tenant prefix. The implementation directs that lookup to the existing reversal index. An induced statement timeout returned 503 and the connection's settings were restored. The measured timings describe this local fixture.
- PHP lint, route and permission audit, and whitespace review were run. No development database was used. Full Postman, Newman and dedicated contention verification are planned for Phase 04.

## Limits and checkpoint scopes

These metrics describe fulfilled issues. The schema does not record unmet demand or prove full historical availability. A touch older than the anchor scan or a missing creation date can leave a pair without enough observed history. Today is excluded even when stock and outstanding quantities have already changed today. The saved-pair overview does not expand all possible warehouse/part combinations.

Proposed checkpoints are the three existing planning documents, then the Phase 02 backend and tests, then this API guide. Keep demand analytics, settings and the shared route registration in the same backend checkpoint so every endpoint resolves at that checkpoint. Preserve unrelated UI polish and the owner's study guide outside the manifest. Forecasts, recommendations, alerts and React remain later phases. [Phase plan](milestone-06-implementation-plan.md)
