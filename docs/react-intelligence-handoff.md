# React Intelligence handoff

Use the Company operational workspace, authenticated Axios client, current permissions, shared pagination and forms, existing Recharts dependency, English LTR, Arabic RTL, both themes and keyboard-accessible controls. Derive feature access from live account/session and backend responses. Warehouse assignments and the purchased snapshot remain server-authoritative.

All paths below are relative to `/api/company/inventory-intelligence/warehouses/{warehouse}`. Every route requires operational tenant access and an active authorized warehouse.

| Endpoint | Permissions and UI |
| --- | --- |
| GET `/overview` | `company.inventory.view` and `company.reports.view`. Fixed part sort. `part_id`, `window_days=7..180`, `page=1..1000`, `per_page=1..25` (default 15). List configured pairs from `data/links/meta`. A searchable part picker can open a direct pair outside the list. |
| GET `/parts/{part}/demand` | Same permissions. Optional `window_days`. Daily chart and table use `series[].date`, `quantity` and `eligible`. Zero and null are distinct. Show UTC range, eligible days, history scope, current stock and classification. |
| GET `/parts/{part}/settings` | `company.inventory.view` and `company.forecasting.view`. No query. Distinguish virtual defaults from persisted settings. A stale preferred supplier remains visible and flagged. |
| PUT `/parts/{part}/settings` | GET permissions plus `company.settings.manage` and Company Admin. Send all six fields as JSON. Min/safety 0–4,294,967,295, demand/dead 7–180, target 1–90 and explicit nullable preferred supplier ID. On success reread affected results. |
| GET `/parts/{part}/forecast` | `company.inventory.view` and `company.forecasting.view`. Optional `window_days` and `horizon_days=1..90` (default 30). Show the method, rate, horizon total, UTC start, fold count, MAE and WAPE with null reasons. Forecast-only employees can use the part picker without reports access. |
| GET `/parts/{part}/recommendations` | Forecast permissions plus `company.purchase_orders.view` and `company.suppliers.view`. Optional `window_days`, `supplier_id`. Show dated, overdue and undated supply separately from on-hand, positions, safety, target and MOQ. Use supplier filtering when the API returns `supplier_filter_required`. |

Forecasting, settings and recommendations check JSON boolean `has_forecasting: true` on the valid purchased subscription. Reports can work without it. Use 401 for session handling, 403 for permission, feature or operational routing, 404 for missing or inaccessible resources, 409 for conflicts, 419 for CSRF refresh with explicit write retry, 422 for fields, 429 for rate limits, and 503 for query-budget guidance. Cancel stale reads on warehouse or account changes.

## Charts and calculations

Use demand bars with accessible values and a visibly separate future line from `forecast_start`, based on the constant daily forecast rate. Avoid joining a factual point to a missing historical day. The exact horizon total is the API value because the displayed rate is rounded. Show UTC dates independently of display locale. Label the result as a forecast of recorded fulfilled issues. Display incomplete or insufficient history, zeros, potential shelf depletion, and unavailable WAPE without percentages that imply confidence. Provide tabular equivalents.

Stock coverage divides current stock by positive usable rate. In the verified case, coverage is 5 ÷ 2 = 2.5 days. Six of 12 open units are dated and enter the lead position. At lead position 11 and threshold 11, the purchase trigger fires. Show target 31, target position 11, net 20, MOQ increment 5 and exact estimate `486.250 JOD`. The six overdue units remain in the outstanding total. Render exact quantities and costs from the response. Distinguish timing review, ineligible and insufficient cases, and overflow. Only offer an authorized link into the existing draft PO form with supplier, warehouse, part and suggested quantity. Revalidate current terms and require manual submission. [Actual formulas and examples](inventory-forecasting-api.md)

## Alerts

Reuse Company Admin notifications with the existing read actions. Intelligence entries have generic text, `type=inventory_intelligence`, empty `data`, and `resolved` / `resolved_at`. Link to the Intelligence workspace and let it recheck authorization. No pair IDs are needed in the alert payload. Active alerts can be read independently of resolution. Resolved alerts leave unread views. Entitlement loss hides these rows and leaves unrelated inbox access intact.

Deployment must run Laravel scheduling, with the existing shared database cache and an hourly UTC entry. The bounded evaluator resumes work using its cursor. Notification timing depends on schedule health and backlog. Phase 05 can reuse the verified HTTP, math and scope evidence. [Final backend verification](milestone-06-phase-04-verification.md)
