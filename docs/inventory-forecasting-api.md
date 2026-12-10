# Inventory Forecasting & Purchase Recommendations

Phase 03 adds two GET endpoints under `/api/company/inventory-intelligence/warehouses/{warehouse}/parts/{part}`. The existing four Intelligence endpoints remain available. Both routes use Sanctum, the active tenant account/session and password guards, operational company/subscription rules, and the 30-read-per-minute Intelligence limit. Warehouse assignments apply to employee roles. The forecasting permission requires JSON boolean true in the purchased subscription snapshot.

| Endpoint | Effective permissions | Request |
| --- | --- | --- |
| `GET /forecast` | `company.inventory.view`, `company.forecasting.view` | Optional `window_days` (7–180, default from settings) and `horizon_days` (1–90, default 30) |
| `GET /recommendations` | `company.inventory.view`, `company.forecasting.view`, `company.purchase_orders.view`, `company.suppliers.view` | Optional `window_days` and tenant supplier ID `supplier_id` |

Successful responses use `{"data": {...}}`. Read guards return existing 401/403 responses, including `feature_unavailable` when forecasting entitlement is missing. Foreign IDs return 404. Unsupported parameters return 422, throttling returns 429, and inconsistent persisted inputs return 409 `intelligence_integrity_conflict`. A MariaDB statement over two seconds returns 503 `intelligence_query_budget_exceeded`. Insufficient history, unavailable terms, timing risks and quantity overflow are successful, explicitly classified analysis results. [Phase 02 data and settings](demand-analytics-api.md)

## Forecast

The response contains observed UTC bounds, anchor and coverage counts, source-shelf depletion indicators, physical stockout and classification. It adds the `trailing_simple_moving_average` method, `forecast_start`, `horizon_days`, `forecast_total`, and an `evaluation` object with bounds, evaluated/skipped days, actual units, MAE, WAPE and null reasons.

- Every eligible complete UTC day contributes to the denominator, including zero demand. Use only committed demand Stock Issues. The exact rate is total units divided by eligible days. Multiply this rate by the horizon before rounding to three places. Today starts the forecast and today's partial issues are outside training.
- Evaluate the last 60 completed targets in order. Each training fold ends at its target's midnight and the actual is observed through the following midnight. The single bounded history query retains the earliest visible reversal date for each issue day. This date invalidates the day only once it falls before the applicable cutoff. Training and target coverage must both be usable.
- MAE is the sum of absolute errors divided by evaluated days. WAPE is 100 times the sum of absolute errors divided by evaluated actual units. Both require seven evaluated folds. If actual units sum to zero, WAPE is null with `zero_actual_total`, including when MAE is `"0.000"`. Fewer than seven folds yields null metrics with `insufficient_evaluation_history`.

In the chronology fixture, daily demand was two units except for an additional seven on December 12. The trailing seven-day average was `"3.000"`, giving `"15.000"` over five days. A later December 14 reversal invalidated that issue day for subsequent cuts. Four later folds were skipped. The unchanged earlier folds contributed to 56 usable days, 119 actual units, MAE `"0.161"` and WAPE `"7.563"` percent. The current forecast had `incomplete_history`.

## Recommendations

The response separates on-hand, dated, overdue, unknown and later outstanding. `dated_quantities` covers supply up to 455 days ahead. Physical `stockout`, observed-demand `immediate_stockout_risk`, uncertain same-day arrival, coverage and supplier timing gaps have distinct fields. `proposals` returns supplier identity, preferred flag, lead and target days, unit cost, positions, reorder trigger, thresholds, net quantity, MOQ increment, recommended quantity, estimated cost and result status. No order or shipment identities are included.

- Coverage is on-hand divided by a positive usable rate. PO outstanding uses ordered less confirmed accepted quantities for ordered and partially received lines in the anchor warehouse. A draft reservation has no separate contribution. Overdue and undated supply count toward outstanding totals and stay outside dated inventory positions.
- With daily rate `D`, lead `L`, safety `B`, minimum `M`, and target days `T`, reorder point is `max(M, ceil(D × L + B))`. Target stock is `max(reorder point, ceil(D × (L + T) + B))`. For day `t`, position adds on-hand and dated outstanding expected through that day. Compare it before arrivals against elapsed demand to flag a timing gap.
- Trigger when the lead position is at or below the reorder point. Net is target stock less target position, floored at zero. Apply MOQ only to a positive net. A covered target with an expected gap can return `review_inbound_timing` and zero new units. Above the PO quantity limit, return `quantity_overflow` and null purchasable quantity and cost.
- Current active suppliers and active supplier-part links qualify with usable exact price, lead (0–365), positive MOQ, and company currency. Rank positive proposals by lead, exact extended cost, MOQ, then supplier ID, all ascending. Preferred supplier is marked separately. More than 100 active candidate links requires `supplier_id` before evaluating proposals. Return at most 25 rows. An explicit tenant supplier with unusable terms returns the corresponding unavailable status. The API only reads purchasing data.

In the worked fixture, rate `"2.000"` and on-hand 5 gave coverage `"2.500"` days. An order for 14 had 8 confirmed accepted, leaving 6 dated units despite the draft reservation of 4. Another 6 were overdue. With lead 4, target 10, safety 3 and minimum 4, reorder point was 11, lead and target positions were both 11, and target stock was 31. Net 20 increased to 25 at MOQ. Unit cost `"19.450"` yielded `"486.250"` in company currency.

## Alerts

Laravel schedules `inventory-intelligence:alerts` hourly in UTC using the database cache and overlap locks. Running the command manually uses the same shared command lock. `--dry-run` leaves alerts and cursor untouched. Each invocation processes at most 500 saved pairs and 2,000 pair/recipient evaluations. The database cursor advances after committed batches and can resume within a pair. It wraps at the end of the scan.

Saved active pairs qualify for `stockout` at zero on-hand with positive minimum or sufficient positive demand. `below_minimum` applies to positive stock below minimum. The company row locks first, followed by recipient users in ID order. Existing notification uniqueness ensures one row per recipient, pair and condition. An active recipient must be a same-tenant Company Admin with forecasting entitlement and a changed temporary password when applicable. Resolution sets `resolved_at`. Recurrence clears resolution and read state on the original row. Repeated active evaluations preserve read state.

Company inbox alerts use generic text, an empty data payload and active/resolved state. Resolved rows remain in entitled recipients' history and are excluded from unread views and counts. Loss of entitlement removes Intelligence alerts from list, recent, unread and read actions while preserving other notification types. The scheduler subsequently resolves their open rows. Alert processing creates no purchase orders and makes no inventory mutations.

## Verification and limits

- Full SQLite passed 130 tests and 2,574 assertions. Focused disposable MariaDB 10.4.32 passed 44 tests and 1,061 assertions across Intelligence, Company, inventory, purchase orders and shipments. Tests exercised the hourly scheduler, alert replay and reopening, entitlement loss, command overlap and resumption after the 2,000-recipient cap. A separate MariaDB scheduler smoke ran at the UTC hour, created one alert and preserved its ID on replay with inventory and procurement unchanged.
- The repeated disposable benchmark used the Phase 02 workload of two tenants, four warehouses, 500 configured pairs and 100,000 movements, with ten candidate suppliers for recommendations. Measurements are 30 warm service-level samples per workload. SQL counts include authorization and connection setup/reset.

| Workload | Phase 02 p95 | Phase 03 median | Phase 03 p95 | SQL statements |
| --- | ---: | ---: | ---: | ---: |
| One overview row | 676 ms | 135 ms | 171 ms | 20 |
| 25 overview rows | 969 ms | 266 ms | 340 ms | 20 |
| Demand detail | 525 ms | 132 ms | 151 ms | 20 |
| Forecast and backtest | — | 172 ms | 188 ms | 20 |
| Recommendations | — | 159 ms | 180 ms | 38 |

The first Phase 03 run selected a company-only ledger index and measured 1,966 ms p95 on the 25-row overview. The final implementation uses the existing company/part/time and company/reversal indexes. At the skewed forecast part, MariaDB `ANALYZE` showed 10,361 qualifying outer rows and the same number of point lookups on the reversal key, with zero matching reversal rows on this performance fixture. Reversal behavior was tested separately. An induced statement timeout returned 503 and restored connection settings. These timings are local measurements and vary with database statistics, cache warmth and fixture load.

PHP syntax and Git whitespace checks passed. The route audit confirmed 147 relevant routes (109 Company, 32 Platform and six auth/CSRF) and all 46 permission keys.

Forecasts describe observed fulfilled issues. The schema cannot estimate lost sales or reconstruct earlier warehouse activation, observation gaps, settings or permission history. Dated inbound remains uncertain and does not add current stock. The alert interval depends on the deployed scheduler, shared database cache and scan backlog. The notification table retains one row across episodes. Full HTTP/Newman and dedicated multi-process contention verification are planned for Phase 04.

## Proposed commit groups

Keep the earlier planning and Phase 02 scopes separately reviewable. Group temporal demand history, forecast and purchase recommendation services, shared route registration/validation and reusable supplier terms in a coherent backend checkpoint. Group the scheduler, inbox visibility and alert lifecycle next. Include numerical and alert tests with their dependencies, then this verification guide. Export no fixtures, environments or logs. [Implementation plan](milestone-06-implementation-plan.md)
