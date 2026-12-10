# Milestone 06 final verification

Inventory Intelligence joins the existing Company Admin workspace. It reports fulfilled demand, computes a trailing moving-average forecast and chronological backtest, recommends eligible supplier quantities and exposes replenishment settings and alerts under existing authorization. The route audit counts 109 Company routes, 32 Platform routes and six auth/CSRF routes. The six Intelligence routes preserve the 46-key permission registry. [Business rules](milestone-06-business-rules.md) · [Frontend workflows](frontend-intelligence.md)

## Verification

| Fresh check | Result |
| --- | --- |
| SQLite regression | 130 tests, 2,574 assertions passed |
| Disposable MariaDB 10.4.32 regression | 130 tests, 2,468 assertions passed |
| Focused Laravel HTTP | Guest denied. Authorized demand returned 60 units across 30 eligible UTC days at 2 units/day, with 2.5 days of current stock coverage. The five-day forecast was 10 units with 60 evaluated days and zero error on steady demand. |
| Connected Chrome workflows | All six Intelligence integrations passed. Verified observed and forecast charts, accessible daily table, zero and insufficient states, strict purchased entitlement, warehouse isolation, settings persistence, explicit HTTP 419 retry, forecast network retry and the Company inbox alert. |
| Chrome 158.0.8127.108 and Edge 158.0.4370.61 | 96 layout checks per browser over six views, English LTR and Arabic RTL, light and dark themes, at 1440, 1024, 768 and 390 px. Chart resizing stayed within layout bounds in Edge. Zero application console errors, warnings or uncaught exceptions. |
| Route and permissions audit | 147 relevant routes, 46 permissions, six Intelligence contracts |
| Build and repository checks | Frontend lint, production build, PHP and Node syntax checks, and `git diff --check` passed. The three verified disposable schemas were removed and the owned listeners stopped. |

The regression suites cover UTC cutoff, observed zeros and incomplete history, leakage-safe chronological folds, MAE/WAPE and denominator handling, supplier eligibility and ranking, entitlements and warehouse scope, scheduler reopening, deduplication and cursor resume. The reversal example retained 56 usable folds, 119 observed units, MAE 0.161 units and WAPE 7.563%. The recommendation fixture kept five units on-hand and 12 outstanding separate. Six dated units met the lead-position trigger of 11, and target stock 31 left net need 20. MOQ raised it to 25 at an exact estimate of 486.250 JOD.

A live supplier term update changed the primary unit cost from 19.450 to 20.125 JOD after the browser loaded the recommendation. The stale handoff cleared the form. The fresh recommendation populated the same 25 units and showed 503.125 JOD. The browser observed zero order creates before manual submission and then exactly one HTTP 201 draft response. A separate DB check verified draft status, the exact unit price, zero accepted units and unchanged prior orders, inventory, movements, shipments and assignments. A scheduler invocation reused one alert and preserved its read state.

Representative Inventory, Procurement, Company and Platform regressions passed in the full suites. The connected smoke repeated workspace routing and the purchase-order workflow. The Phase 05 browser checks provide retained HTTP 200 coverage for the corresponding lists and movement history. [Phase 05 browser evidence](frontend-intelligence.md#browser-verification)

Phase 04's 831 successful Newman requests, 1,453 assertions and three observed MariaDB contention scenarios remain applicable. Newman and contention were reused without another run. Postman Desktop interaction remains untested. [HTTP, numerical and concurrency evidence](milestone-06-phase-04-verification.md)

## Final performance comparison

Phase 06 repeated the Phase 04 service benchmark on disposable MariaDB 10.4.32. Both used two tenants, four warehouses, 500 configured pairs, 100,000 movements and ten candidate suppliers. Each workload ran 30 warm samples. Phase 06 began after the test suites and browser traffic finished, while Phase 04 overlapped other regression work. Host timings and database statistics can vary even with equivalent fixtures and queries.

| Workload | Phase 04 p95 | Phase 06 median | Phase 06 p95 | SQL statements |
| --- | ---: | ---: | ---: | ---: |
| One overview row | 644 ms | 262 ms | 842 ms | 18 |
| 25 overview rows | 1,364 ms | 869 ms | 1,441 ms | 18 |
| Demand detail | 673 ms | 529 ms | 660 ms | 18 |
| Forecast and backtest | 719 ms | 544 ms | 876 ms | 18 |
| Recommendations | 445 ms | 515 ms | 653 ms | 36 |

The 25-row overview remained under the local two-second benchmark target with the same SQL count as one row. A deliberate over-budget statement returned 503 and restored the session setting. The figures are local fixture measurements. Application code was unchanged in Phase 06.

## Scheduler and data limits

Run the existing Laravel scheduler with `php artisan schedule:run` every minute in deployment, or use the project's equivalent persistent `schedule:work` process. The registered Intelligence command is hourly in UTC and uses the shared database cache for the overlap lease and cursor. Each invocation handles up to 500 settings pairs and 2,000 pair/recipient evaluations, and resumes after its committed cursor. Repeated active alerts retain their identity and read state. Resolution and recurrence reuse the same row. Use `inventory-intelligence:alerts --dry-run` to evaluate without writing alerts or advancing its cursor. Delivery timing depends on scheduler uptime and backlog.

Demand counts fulfilled stock issues. The ledger cannot quantify lost sales or reconstruct missing observations and historical availability, settings or warehouse assignments. Keep insufficient history, observed zero and missing WAPE separate. Preserve the writer's timestamp convention when importing ledger history. Current stock excludes open orders. Dated inbound positions are projections. The browser workspace preserves its existing Company Admin boundary.

## Milestone 07 Stripe & AI Chatbot handoff

- **Subscriptions and payment events.** Reuse the existing purchased plan snapshot, tenant subscription guards, lifecycle and manual activation path. `payments` has linked subscription, amount, currency, provider and lifecycle fields plus unique Stripe Checkout Session and Payment Intent identifiers. `payment_events` has a unique event ID, optional payment link, type, pending/processed/failed/ignored status, processed time and error. The existing Stripe service retrieves a Checkout Session and requires a test key. Checkout initiation, signed webhook handling and Stripe-driven activation are future work. Tie activation to verified provider events, corroborate tenant, price/currency and subscription, deduplicate in the database, and keep webhook replays and manual activation paths safe. [Subscription implementation](../backend/app/Services/Platform/SubscriptionService.php) · [Stripe service](../backend/app/Services/StripePaymentService.php) · [Payment event schema](../backend/database/migrations/2026_12_03_230004_create_payment_events_table.php)
- **Chat and authorized read-only data.** The existing provider abstraction, Ollama adapter and basic `AiChatService` are available. The `ai_chats` table stores tenant/user, conversation key, question and answer, optional warehouse, access-scope JSON, status and model. The current service forwards a question. Treat stored scope as an audit snapshot, and recompute authorization for each read and history request. Require active tenant/session, effective `company.ai.use` and the purchased boolean `has_ai_chatbot`. Any forecasting or priced recommendation context still needs the relevant Intelligence permissions, warehouse assignment and `has_forecasting`. Reuse authorized demand, forecast and supply services behind an allowlist of bounded read-only operations. Keep payment, inventory and purchase mutations outside model access, and avoid passing unrelated tenant records, secrets or sensitive operational fields to the provider. [AI schema](../backend/database/migrations/2026_12_03_230022_create_ai_chats_table.php) · [Provider service](../backend/app/Services/AI/AiChatService.php) · [Permission registry](../backend/config/permissions.php)

## Git checkpoint manifest

`main`, HEAD and the existing local `origin/main` reference are all at `6a55b33aeffe6e005b48562aded6ca5f1c11c4b2`. The range `6a55b33..HEAD` is empty. All Milestone 06 backend scopes still need checkpoints. The index is empty.

Use the following whole-path groups in order once authorized. Partial staging is unnecessary. The UTC correction is already in the untracked `AnalyticsSnapshot.php`, which analytics, forecasting and recommendations share. Keep those services and the correction together. Forecast tests also cover the scheduler and belong with the alert checkpoint. The dashboard, inbox and PO handoff share routing, localization and adapters, so keep them together.

### 1. `docs: plan STOCKMIND inventory intelligence`

```text
docs/inventory-intelligence-api-plan.md
docs/milestone-06-business-rules.md
docs/milestone-06-implementation-plan.md
```

### 2. `feat: add demand analytics, replenishment settings and forecasting`

```text
backend/app/Http/Controllers/Api/Company/InventoryIntelligenceController.php
backend/app/Http/Controllers/Api/Company/ReplenishmentSettingsController.php
backend/app/Http/Requests/Company/IntelligenceQuery.php
backend/app/Http/Requests/Company/ReplenishmentSettingsRequest.php
backend/app/Providers/AppServiceProvider.php
backend/app/Services/Company/Intelligence/AnalyticsSnapshot.php
backend/app/Services/Company/Intelligence/DemandAnalyticsService.php
backend/app/Services/Company/Intelligence/DemandForecastService.php
backend/app/Services/Company/Intelligence/DemandHistory.php
backend/app/Services/Company/Intelligence/IntelligenceScope.php
backend/app/Services/Company/Intelligence/IntelligenceSupplierTerms.php
backend/app/Services/Company/Intelligence/PurchaseRecommendationService.php
backend/app/Services/Company/Intelligence/ReplenishmentSettingsService.php
backend/app/Services/Company/Intelligence/SupplySnapshot.php
backend/routes/api.php
backend/routes/stockmind-intelligence-api.php
backend/tests/Feature/Company/DemandAnalyticsApiTest.php
```

### 3. `feat: schedule replenishment alerts and test Intelligence workflows`

```text
backend/app/Console/Commands/EvaluateInventoryIntelligenceAlerts.php
backend/app/Http/Resources/Platform/NotificationResource.php
backend/app/Services/Company/Intelligence/InventoryIntelligenceAlertService.php
backend/app/Services/Company/NotificationInboxService.php
backend/routes/console.php
backend/tests/Feature/Company/InventoryForecastingApiTest.php
```

### 4. `test: verify Intelligence HTTP and concurrency workflows`

```text
backend/postman/STOCKMIND_Intelligence.postman_collection.json
backend/postman/STOCKMIND_Intelligence_Local.postman_environment.json
backend/scripts/stockmind-intelligence-contention-worker.php
backend/scripts/stockmind-intelligence-contention.cjs
backend/scripts/stockmind-intelligence-newman.cjs
backend/scripts/stockmind-intelligence-test-support.php
```

### 5. `feat: add the Inventory Intelligence Company workspace`

```text
frontend/src/components/NotificationInbox.jsx
frontend/src/context/Preferences.jsx
frontend/src/layouts/CompanyLayout.jsx
frontend/src/layouts/WorkspaceLayout.jsx
frontend/src/locales/intelligence.js
frontend/src/pages/company/CompanyWorkspace.jsx
frontend/src/pages/company/intelligence/IntelligenceAnalytics.jsx
frontend/src/pages/company/intelligence/IntelligenceRecommendations.jsx
frontend/src/pages/company/intelligence/IntelligenceWorkspace.jsx
frontend/src/pages/company/intelligence/ReplenishmentSettings.jsx
frontend/src/pages/company/intelligence/intelligence.css
frontend/src/pages/company/procurement/PurchasingOrders.jsx
frontend/src/services/intelligence.js
frontend/src/utils/errors.js
```

### 6. `docs: finalize Milestone 06 verification and handoff`

```text
README.md
docs/demand-analytics-api.md
docs/frontend-intelligence.md
docs/intelligence-postman-guide.md
docs/inventory-forecasting-api.md
docs/milestone-06-final-verification.md
docs/milestone-06-phase-04-verification.md
docs/react-intelligence-handoff.md
```

### Excluded owner files

```text
frontend/src/index.css
frontend/src/locales/company.js
frontend/src/pages/auth/AuthPages.jsx
frontend/src/pages/company/Dashboard.jsx
frontend/src/pages/company/EmployeeDetails.jsx
frontend/src/pages/company/EmployeeForm.jsx
docs/milestone-01-study-guide.md
```

Exclude active environments, runtime credentials, private Postman exports, build output, browser profiles, databases, logs and temporary scripts. The 54 proposed paths passed the secret-pattern review. The exported environment contains blank credential and proof fields, with mutations disabled. The seven owner files matched their opening fingerprints. Keep the repository's configured authorship and attribution and review each staged diff only after separate checkpoint authorization.
