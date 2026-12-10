# Milestone 06 Phase 04 verification

The verified API surface is six Intelligence contracts using the existing tenant, role, assignment, reporting, inventory, settings, purchasing, supplier and forecasting permissions. [Endpoint contracts and UI handoff](react-intelligence-handoff.md) · [Postman workflow](intelligence-postman-guide.md)

## Independent numerical checks

| Fixture | Hand result |
| --- | --- |
| Eligible daily quantities 5, 0, 0, 0, 0, 0, 2 | 7 units over 7 days gives `1.000` per day. On-hand 15 gives 15 coverage days. |
| 30 complete days with two demand units each | 60 ÷ 30 = `2.000` per day. Five days forecast `10.000`. Sixty matching chronological targets total 120. MAE and WAPE are zero. Current-day issues are outside the window. |
| Later reversal of a seven-unit spike | Before the cutoff where the reversal is visible, the target error is 7 and the next two errors are 1 each. Four later folds are skipped. MAE = 9 ÷ 56 = `0.161`. WAPE = 900 ÷ 119 = `7.563%`. The current forecast returns incomplete history. |
| All eligible actuals are zero | Forecast and MAE are zero with enough history. WAPE is null with `zero_actual_total`. Insufficient observed history yields a null forecast and fewer than seven usable folds yields null metrics. |
| Shortfall and exact cost | 25 × 19,450 thousandths = 486,250 thousandths, or `486.250 JOD`. A lead-five supplier at `19.449` ranks behind a lead-four supplier, even when 25 units would cost `486.225 JOD`. Equal lead/cost/MOQ ties use the supplier ID. |

In the recommendation fixture, `14 ordered − 8 confirmed accepted = 6` dated units. The gross draft reservation of four is part of those six. Six overdue units bring outstanding to 12. Only the dated six, due on day two, count in the lead and target inventory positions. Current on-hand is five, so immediate coverage is 5 ÷ 2 = 2.5 days.

With lead 4, safety 3, minimum 4 and target coverage 10, `reorder = max(4, ceil(2 × 4 + 3)) = 11`. Lead position is `5 + 6 = 11`. The approved `position ≤ reorder` test therefore triggers at equality. Target stock is `max(11, ceil(2 × (4 + 10) + 3)) = 31`, with no new eligible arrivals before day 14. Net need is 31 − 11 = 20. MOQ 25 adds five units to make the final proposal 25.

## Confirmed defect

Real HTTP exposed a mismatch hidden by transaction-wrapped tests. The application writes UTC date/time literals through the default MariaDB session. The analytics snapshot changed only its reader session to UTC. With the disposable server's default `SYSTEM` zone at UTC+03:00, that change moved a 99-unit midnight issue to the previous date. Demand came back as 157 units instead of 60. Analytics now preserves the writer's session convention and retains repeatable-read isolation and the MariaDB statement budget. UTC bounds come from the application clock. The change needs no data rewrite. Mixed conventions in independently imported timestamps cannot be reconstructed.

## Real HTTP and Newman

The Intelligence run covered each of the six contracts through real Laravel HTTP and verified a 60-unit UTC period after the fix. It exercised distinct Company Admin, Purchasing Officer, Warehouse Manager, revoked, forced-password, foreign, expired, unentitled and Platform sessions. It verified purchased entitlement, warehouse assignment, lifecycle restrictions and the generic alert's recipient boundary. A live subscription cancellation hid the old alert and denied its direct read action. Independent database checks found one settings row after the identical retry, the same alert ID, and unchanged procurement, inventory, movement, shipment and assignment hashes.

| Collection | Requests | Assertions |
| --- | ---: | ---: |
| Intelligence | 72 | 102 |
| Auth | 21 | 36 |
| Platform | 65 | 141 |
| Company | 168 | 295 |
| Warehouse | 147 | 254 |
| Catalog | 147 | 270 |
| Inventory | 97 | 166 |
| Purchase Orders | 41 | 65 |
| Shipments | 73 | 124 |
| Total | 831 | 1,453 |

The seven existing runner entries include the combined Auth and Platform runner, so they exercise eight prior collections. All final runs had zero failures, skips or runtime errors. An initial Company run ended without an HTTP response and passed on retry. The Intelligence exports passed guard checks for default opt-out, wrong base or destination, proof mismatch, absent CSRF and a valid disposable opt-in. Newman executed the collection. Postman Desktop interaction remains untested.

## Scheduler and lock evidence

Three guarded scenarios observed independent InnoDB waiters against the company row. Two competing settings writes both succeeded and left exactly one row. During overlapping alert evaluation, the first worker waited for the company row and the second returned busy on the shared command lease. The single alert kept its identity. In the authorization race, cancellation committed while a settings request was blocked. The request then returned 403 `subscription_inactive`, with no new settings row. The scheduler resolved the original alert after entitlement loss. Inventory, procurement and assignments retained their original hashes. Scheduler lifecycle, recur-on-same-row, dry-run and cursor-cap tests are part of the full regression.

| Final contention run | Blocker connection | Waiter connections | First observed | Committed outcome |
| --- | ---: | --- | ---: | --- |
| Duplicate alert evaluation | 932 | 934 | 281 ms | Second worker reported the lease busy. One active alert retained its ID. |
| Concurrent settings upserts | 944 | 946, 947 | 227 ms | Both returned 200. One row persisted with minimum 12 on this run. |
| Cancellation versus settings | 952 | 954 | 213 ms | Settings returned 403 and inserted zero rows. The existing alert resolved. |

The times are observer detection times. They are independent of the workers' total wait durations.

## Regression and performance

Full in-memory SQLite passed **130 tests / 2,574 assertions**. Full disposable MariaDB 10.4.32 passed **130 tests / 2,468 assertions**. PHP syntax, JavaScript syntax and `git diff --check` passed. The audit found **147 relevant routes** (109 Company, 32 Platform and six auth/CSRF) and **46 permissions**.

The 100,000-movement service benchmark was rerun on the same fixture shape as Phase 03, with 500 configured pairs, four warehouses, two tenants and ten candidate suppliers. This run overlapped other local regression work. Each value is from 30 warm samples.

| Workload | Phase 03 p95 | Phase 04 p95 | Phase 04 SQL statements |
| --- | ---: | ---: | ---: |
| One overview row | 171 ms | 644 ms | 18 |
| 25 overview rows | 340 ms | 1,364 ms | 18 |
| Demand detail | 151 ms | 673 ms | 18 |
| Forecast and chronological backtest | 188 ms | 719 ms | 18 |
| Recommendations | 180 ms | 445 ms | 36 |

The overview statement count is flat across the tested page sizes. The ledger and reversal paths used the existing composite indexes. A deliberate over-budget statement returned 503 and the connection setting was restored. The timings are fixture measurements. Request workload, index statistics, contention and cache warmth affect production latency.

## Backend checkpoint scopes

Group planning documents, then Phase 02 analytics/settings and their tests. Follow with Phase 03 forecasting/recommendations and scheduler/inbox behavior, including their tests. Keep the UTC boundary fix, its real HTTP regression fixture, and the related Postman/Newman and contention tools in buildable verification checkpoints. The final documentation can follow those backend checkpoints. Review exact paths before staging. The six unrelated UI changes, owner study guide and all disposable exports/logs stay outside the checkpoint. [Implementation phase plan](milestone-06-implementation-plan.md)
