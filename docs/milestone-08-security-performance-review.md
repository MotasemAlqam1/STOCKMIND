# Milestone 08 security and performance review

Phase 02 used the `816e3bc` baseline, the three Phase 01 plans and the retained Milestone 06–07 evidence. Verification used synthetic fixtures and a disposable MariaDB 10.4.32 instance on loopback. The development database and its running service were untouched. The audited API still has 153 relevant routes and 46 unique permissions. [Audit plan](milestone-08-final-audit.md) · [Deployment plan](milestone-08-deployment-plan.md) · [Phase gates](milestone-08-implementation-plan.md)

## Security findings

| Severity and status | Finding and disposition |
| --- | --- |
| Medium, fixed | The public database health handler logged the full exception object on failure, which could carry connection diagnostics and stack details into logs. It now emits only the exception class. A focused regression injects a synthetic DB failure and verifies exact log context and the original HTTP 503 body. |
| Medium and low, fixed | Composer initially reported 13 advisories on Laravel Framework, Carbon and Guzzle. Laravel's affected validation rules appear in authenticated request validators. The update fixed the affected package versions without attempting advisory reproduction. Laravel moved to 12.77.0, Carbon to 3.15.2 and Guzzle to 7.17.4 with its existing PSR-7 dependency at 2.13.7. The post-update audit returned zero advisories and platform requirements passed. |
| Low, fixed in the lockfile | The full npm audit found one advisory in ESLint's transitive development dependency `minimatch` 11.0.9. The production-only audit found zero. The lock now resolves 11.0.12 and the full npm audit returned zero. Lint and build passed from a clean isolated install with that version. |
| Hosted release gate, unverified | HTTPS and proxy trust, cookie flags, exact CORS/Sanctum bindings, debug-off and edge secret/log redaction require target verification. The checked-in template has a localhost origin and an insecure-cookie setting for local development. Review diagnostic handling across Platform and ingress logs and restrict their access. Confirm ingress body-size and timeout limits and scheduled-alert behavior on the actual topology. |

The patch updates existing packages only. Neither manifest gained dependencies. The tracked-file scan found only environment templates and no matches for the targeted provider key, private-key and common token patterns. Active environment contents were outside the scan. [Health controller](../backend/app/Http/Controllers/Api/HealthController.php) · [Laravel validation advisory](https://github.com/laravel/framework/security/advisories/GHSA-95r9-r7qm-3h5q) · [Guzzle advisory](https://github.com/guzzle/guzzle/security/advisories/GHSA-q8xj-qg45-4pvq) · [Carbon advisory](https://github.com/CarbonPHP/carbon/security/advisories/GHSA-2v85-79j8-g549) · [minimatch advisory](https://github.com/advisories/GHSA-3924-r96c-gp9w)

### Reviewed application boundaries

- Tenant identity comes from the current account. Company-scoped queries and policies check nested ownership and warehouse assignments. Role defaults, override ceilings, active lifecycle gates and strict purchased plan flags govern permissions. Regression coverage includes transfer visibility, scope revocation and subscription expiry.
- Sanctum stateful requests use session and CSRF middleware. Login regenerates the session and tenant password changes invalidate prior credentials. Validation bounds collection sizes and selectors. Registration, login, password changes, Checkout, Intelligence and AI have route-level limits. CORS uses one explicit credentialed frontend origin. Actual hosted cookie and ingress behavior remain unverified. [Sanctum](https://laravel.com/docs/12.x/sanctum)
- Reviewed dynamic SQL uses bound values or controlled aliases and allowlisted sorting. Writes use validated attributes or explicit server-owned fields. React renders untrusted names, answers and notifications as text, and Checkout redirects use an explicit hosted origin. No additional SQL injection, unsafe rendering, mass assignment or object-authority defect was confirmed in these reviewed paths. Independent penetration testing was outside this review.
- Stripe verifies signatures on the raw body and rejects non-sandbox or inconsistent events. Provider corroboration, exact USD amounts, company-first fulfillment, durable deduplication and reconciliation protect subscription activation. Retained real sandbox evidence includes the USD 1.25 payment and signed duplicate delivery with one activation. Fresh tests used mocks and signed synthetic fixtures. [Webhook evidence](stripe-webhooks-api.md)
- AI uses server-selected intents, bounded read-only context, current entitlements and scope, owner-bound conversations, structured outputs and deterministic grounded rendering. Fresh regression coverage exercised malformed output, instruction isolation, scope revocation, provider failures and 30-day history. Physical chat deletion remains outside the approved policy. [AI contract](ai-assistant-api.md)

## Intelligence benchmark

Reused the Milestone 06 fixture generator with two tenants, four warehouses, 500 replenishment pairs, 100,000 movements and ten supplier choices. The same schema and fixture stayed in place for both runs on MariaDB 10.4.32 and PHP 8.2.12 on the local i7-1355U host. Each workload discarded one warm-up and measured 30 sequential calls using the same service entry points before and after the Composer patch. These timings include Laravel service and local database time. They exclude HTTP transport and represent a small sample with no concurrent load. Each cell shows p50 / p95 / p99 in milliseconds (nearest-rank p99 is the maximum in 30 samples).

| Workload | Before | After | SQL statements |
| --- | ---: | ---: | ---: |
| Overview, 1 row | 71.31 / 80.59 / 103.06 | 70.84 / 92.62 / 149.87 | 18 |
| Overview, 25 rows | 156.81 / 186.91 / 194.03 | 153.07 / 173.93 / 180.57 | 18 |
| Demand detail | 79.56 / 84.85 / 85.80 | 80.01 / 108.10 / 109.71 | 18 |
| Forecast and backtest | 100.58 / 120.71 / 130.25 | 102.42 / 108.70 / 108.80 | 18 |
| Recommendations | 76.08 / 80.47 / 82.59 | 88.68 / 97.06 / 99.51 | 36 |

All timed calls completed. The deliberate budget overrun returned 503 and restored the session settings in both runs. The after-only page-five check returned 25 rows at 57.68 / 60.69 / 65.27 ms with 18 statements. This page has lighter data than the hot first page, so the figures do not establish general deep-offset performance.

The ledger uses a range on `stock_movements_company_id_part_id_occurred_at_index` and indexed reversal references. Daily grouping uses a temporary table and filesort. Page-five `ANALYZE` observed 2,500 ledger rows per anchor branch and 2,051 for the daily range. Reversal lookups averaged zero matched rows in this reversal-free fixture, despite the larger optimizer estimate. Existing tenant/shelf/part balance and replenishment keys support grouped reads. Query counts are flat between one and 25 overview rows in this fixture, with 36 statements for recommendations through the additional read path. The 25-row p95 remained well under the retained two-second reference. No optimization or new index was justified. Timing differences across runs also provide no evidence of a speedup from the patches. [Milestone 06 comparison](milestone-06-final-verification.md#final-performance-comparison)

## Ollama and regression verification

Two fresh synthetic structured responses through the Ollama adapter returned exactly 17 units. English took 9.31 s and Arabic 1.31 s for these sequential provider calls. The first call's model residency was uncontrolled. Retained full bilingual workflows took 3.58–15.07 s with a 6.32 s median. Source and tests verify loopback only, no redirects, a 2-second maximum connect budget, 20-second request budget and bounded output. The fresh calls did not measure saturated or cold-start performance. Provider failure, timeout mapping and safe application fallback are covered by deterministic regression. Production concurrency and cold load remain open.

| Fresh check | Result |
| --- | --- |
| Full SQLite in memory | 158 passed, 3,018 assertions |
| Full disposable MariaDB | 158 passed, 2,885 assertions |
| Frontend with new lock | Clean isolated install, lint and production build passed |
| Route and permission audit | 153 relevant out of 158 route entries, 46 unique keys |
| Syntax and whitespace | PHP syntax passed for 272 application, bootstrap, config, route and test files. Git diff and the new report passed whitespace checks. |

Retained local Chrome/Edge, Newman, real Stripe and lock-contention evidence provided context. This phase ran no new Stripe payment, Newman collection, browser matrix or provider load test. The disposable MariaDB process was stopped. The benchmark, fixture data and isolated frontend build remain under `%TEMP%/stockmind-m08p02-128febe0ca19`. Existing owner files remain outside this phase. Phase 03 can use these measurements after separate authorization. Hosted release retains the configuration and recovery gates, cold and concurrent measurements, and Postman Desktop verification. [Retained verification](milestone-07-final-verification.md)
