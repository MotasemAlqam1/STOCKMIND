# Milestone 08 final verification

**Release decision.** The proposed STOCKMIND v1.0.0 is ready for the authorized Windows loopback graduation release. The scope has zero hosting cost. Public hosting remains deferred. Release documentation and the six proposed checkpoints are prepared for separate owner approval. This phase made documentation changes only. [README](../README.md) · [Proposed changelog](../CHANGELOG.md) · [Local runbook](milestone-08-local-deployment.md)

## Fresh Phase 06 checks

| Check | Result |
| --- | --- |
| Git baseline | `main` and the local `origin/main` tracking ref both resolve to `816e3bcf1c122efef919de623fcff158fdfc36aa`. The index is empty. Author attribution comes from the existing history. |
| Route and permission inventory | 153 relevant routes out of 158 entries. The relevant count includes 114 Company, 32 Platform, six auth/CSRF and one Stripe webhook. The registry contains 15 Platform and 31 Company keys. |
| Dependency and advisory review | Composer validation, locked Composer audit and full npm audit passed. Both audits reported zero known advisories. There are no added or removed locked package names relative to the baseline. The patched versions are Laravel 12.77.0, Guzzle 7.17.4, Guzzle PSR-7 2.13.7, Carbon 3.15.2 and minimatch 11.0.12. |
| Source and package verification | PHP syntax passed for the changed controller, regression test and both demo CLI scripts. The two local PowerShell scripts parsed without errors. Frontend source and lockfile match the previously verified patched build inputs. |
| Documentation and secret safety | Verified 104 repository-relative links, including 18 heading anchors, and opened the 11 external references. Checked whitespace, non-overlapping Git scopes and targeted credential patterns across the proposed paths. Owner files and dependency lockfiles matched their preserved fingerprints. Active secrets, private exports and runtime artifacts are outside the manifest. |

## Retained Milestone 08 evidence

These results were executed during earlier phases on the same application changes. Phase 06 did not rerun the full suites or repeat the payment, browser matrix, model inference or recovery rehearsal.

| Evidence | Result |
| --- | --- |
| Security and performance | Phase 02 replaced full database health exceptions in logs with the exception class and patched existing locked packages. It resolved 13 Composer advisories and one npm dev advisory. A 100,000-movement MariaDB benchmark measured 25-row overview p95 at 187 ms before and 174 ms after the dependency patches, with 18 statements both times. Other runs varied. No query optimization was warranted. [Security and performance](milestone-08-security-performance-review.md) |
| SQLite and MariaDB | Phase 04 passed 158 tests and 3,018 assertions on SQLite in memory, and 158 tests and 2,885 assertions on disposable MariaDB 10.4.32. Frontend lint and production build passed with the patched lockfile. [End-to-end results](milestone-08-e2e-verification.md) |
| Browser | Phase 03 passed 304 layout checks per browser in Chrome and Edge across 19 views at 1440, 1024, 768 and 390 px, both directions and themes. The matrix reported zero checked overflow or console errors. Phase 04 verified the forecast chart and purchase-order handoff in Chrome, including one manually submitted recommendation draft and zero automatic order creates. [UI verification](milestone-08-ui-polish.md) · [End-to-end results](milestone-08-e2e-verification.md) |
| HTTP and Newman | Phase 04 passed 58 real Laravel HTTP requests covering registration to activation, tenant and warehouse restrictions, stock replay, procurement, forecasts, alerts, billing and bilingual AI. Stripe Newman passed 20 requests and 35 assertions. AI Newman passed 22 and 34 using disposable data and provider doubles. Milestone 07 retained the earlier nine regression collections. [End-to-end results](milestone-08-e2e-verification.md) · [Retained collection evidence](milestone-07-final-verification.md#retained-integration-and-regression-evidence) |
| Real Stripe sandbox and Ollama | Milestone 07 verified the USD 1.25 Stripe sandbox payment and signed replay with one activation, payment, event receipt and notification. The local launcher keeps Stripe disabled. Phase 04 real Ollama answers reported 11 brake-pad units in English and Arabic with references in 11.25 s and 3.75 s. Phase 05 returned a grounded 8-unit answer in 11.10 s under the browser network restriction. [Stripe sandbox](stripe-webhooks-api.md#stripe-sandbox-verification) · [AI and deployment results](milestone-08-local-deployment.md#verified-rehearsal) |
| Demo and ledger | Phase 04 verified an opening dataset of six companies, three plans, ten users, three warehouses, six parts, two shipments and 226 movements with 51 units. Four relevant parts had 100 eligible demand days each. After the end-to-end mutations, 231 movements, seven balances, 63 units and four allocation receipts reconciled. [Demo guide](graduation-demo-guide.md) · [Fixture verification](milestone-08-e2e-verification.md#opening-dataset) |
| Windows local deployment | Phase 05 verified MariaDB, Laravel, a built React SPA, Sanctum, Ollama, health, scheduler and owned process shutdown. Restart took 13.98 s. Fresh-schema restore took 6.58 s and preserved 226 movements, 51 units and the saved answer and reference. The scheduled callback completed and left the inbox at one alert. Chrome verified core inventory, procurement, forecast and billing with non-loopback requests blocked. [Local rehearsal](milestone-08-local-deployment.md#verified-rehearsal) |

## Release limitations

- The release targets Windows loopback. Public hosting and production HTTPS, ingress and secure-cookie verification are outside the approved scope.
- Postman Desktop interaction remains pending. The guarded runner exercised Newman.
- Intelligence timings describe warm local fixtures. Cold-start, sustained concurrency and production sizing are unverified.
- The browser blocked non-loopback requests while the host network remained enabled. A full host-network offline rehearsal remains unverified. Hosted Stripe Checkout requires internet.
- The 30-day application visibility rule remains in force for AI history. Physical deletion has no owner approval.
- Forecasts use fulfilled demand and cannot quantify lost demand. The local demo backup is plaintext and remains private.

## Exact proposed commit manifest

**22 paths across six commits**, ordered by dependency. Stage whole paths only after separate authorization. No partial staging is needed. An approved release checkpoint should use the existing Git attribution, verify each staged scope and preserve the original worktree exclusions.

### 1. `docs: record STOCKMIND release audit and deployment scope` — 3 paths

~~~text
docs/milestone-08-deployment-plan.md
docs/milestone-08-final-audit.md
docs/milestone-08-implementation-plan.md
~~~

### 2. `fix: harden health logging and patch installed dependency versions` — 5 paths

~~~text
backend/app/Http/Controllers/Api/HealthController.php
backend/composer.lock
backend/tests/Feature/ExampleTest.php
docs/milestone-08-security-performance-review.md
frontend/package-lock.json
~~~

### 3. `fix: polish responsive workspace navigation and form feedback` — 4 paths

~~~text
docs/milestone-08-ui-polish.md
frontend/src/components/ui.jsx
frontend/src/layouts/WorkspaceLayout.jsx
frontend/src/layouts/workspace.css
~~~

### 4. `test: add guarded graduation fixtures and end-to-end evidence` — 4 paths

~~~text
backend/scripts/stockmind-graduation-demo.php
backend/scripts/stockmind-graduation-fixtures.php
docs/graduation-demo-guide.md
docs/milestone-08-e2e-verification.md
~~~

### 5. `chore: add guarded Windows graduation deployment` — 3 paths

Depends on the fixture verifier in group 4.

~~~text
backend/scripts/stockmind-local-scheduler.ps1
backend/scripts/stockmind-local.ps1
docs/milestone-08-local-deployment.md
~~~

### 6. `docs: prepare the STOCKMIND v1.0.0 local release` — 3 paths

~~~text
CHANGELOG.md
README.md
docs/milestone-08-final-verification.md
~~~

### Excluded owner paths

~~~text
docs/milestone-01-study-guide.md
frontend/src/index.css
frontend/src/locales/company.js
frontend/src/pages/auth/AuthPages.jsx
frontend/src/pages/company/Dashboard.jsx
frontend/src/pages/company/EmployeeDetails.jsx
frontend/src/pages/company/EmployeeForm.jsx
~~~

Also exclude active environment files, private keys and credentials, real Stripe or session material, private Postman exports, demo databases and dumps, lock/state and runtime files, logs, browser profiles, installed dependencies, build output and temporary verification artifacts. The worktree remains unstaged. No commit, tag, push, deployment or cleanup was performed in Phase 06.
