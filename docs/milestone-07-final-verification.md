# Milestone 07 final verification

STOCKMIND now has two Stripe Checkout endpoints, one signed Stripe webhook and three AI endpoints. The route audit found **153 relevant routes** and **46 permissions**. The five tenant endpoints are connected to React. Webhook delivery stays server-side.

## Verification evidence

| Check | Result |
| --- | --- |
| Full SQLite regression | 157 tests, 3,014 assertions. |
| Full disposable MariaDB 10.4.32 regression | 157 tests, 2,881 assertions. |
| New Stripe Newman collection | 20 requests, 35 assertions, zero failures or skips. |
| New AI Newman collection | 22 requests, 34 assertions, zero failures or skips. |
| Chrome and Edge smoke checks | Four layout checks per browser, plus representative workspace regressions. Zero application console errors, warnings or uncaught exceptions. |
| Frontend lint, production build, PHP and Node syntax, Git whitespace | Passed. |

The final Newman runs used real Laravel HTTP, cookie sessions, CSRF and disposable MariaDB on loopback. Stripe used synthetic signed events and deterministic provider responses. The collection verified invalid signatures, trusted exact USD amounts, retry reuse, redirect claims, one activation and notification, the purchased AI flag, and safe reconciliation. The final database state had one paid activation, one pending Checkout attempt, one paid payment held for review after company suspension, two preserved manual payments, and three distinct webhook receipts. Repeating the paid event produced no additional receipt or activation.

The AI collection covered the three endpoints, a foreign warehouse, an unsupported selector, unpurchased Forecasting, peer conversation denial, missing AI entitlement, safe handling of unsupported model facts, provider failure and the request budget. Real Laravel data produced the same 17-unit balance in the English and Arabic fixture responses. Only the four intended chat turns changed during the AI run. Billing, procurement, inventory, movements and notifications remained unchanged. Full backend suites cover assignment revocation during inference, expired history, rate and in-flight limits, and transaction rollback.

Chrome 158.0.8127.108 and Edge 158.0.4370.61 checked the paid subscription and assistant views at 1440 px in English LTR and light mode, and at 390 px in Arabic RTL and dark mode. Both exercised Inventory, Purchase Orders, Company Employees, Platform Companies and sign-in redirection after browser session loss. The broader 48-check matrix per browser and the five React endpoint workflows are retained from Phase 05. The final smoke used a paid fixture and opened no new Checkout Session. [Phase 05 browser evidence](frontend-payments-ai.md#browser-verification)

## Retained integration and regression evidence

- The real Stripe sandbox payment of USD 1.25, signed CLI delivery and exact signed replay both returned 204. The purchased terms were preserved and the same payment, subscription, event and notification remained after replay. Phase 05 also verified real hosted Session initiation and reuse without making another payment. No runtime Stripe code changed in Phase 06. [Sandbox evidence](stripe-webhooks-api.md#stripe-sandbox-verification) · [React evidence](frontend-payments-ai.md#browser-verification)
- The retained real Ollama 0.40.21 run used the installed local `qwen3.5:4b`. Ten workflows across five intents validated synthetic English and Arabic facts, with 129 assertions. Workflow time was 3.58–15.07 s, median 6.32 s. Prompts used 79–212 tokens and output used 29–78. Phase 05 independently exercised real bilingual stock answers through React. Phase 06 kept the provider and UI code unchanged. [AI contracts and measurements](ai-assistant-api.md#verification-and-commit-scopes) · [React evidence](frontend-payments-ai.md#browser-verification)
- Retained MariaDB contention evidence includes two Checkout waiters converging on one pending payment and Stripe key, and three signed webhook workers converging on one fulfillment with two receipts. The relevant locks and business code stayed in place. [Checkout contention](stripe-checkout-api.md#verification-and-commit-scopes) · [Webhook contention](stripe-webhooks-api.md#verification-and-commit-scopes)
- Retained the Milestone 06 results for Auth, Platform, Company, Warehouse, Catalog, Inventory, Purchase Orders, Shipments and Intelligence. Those nine collections ran 831 requests and 1,453 assertions. Existing endpoint contracts and the shared authorization infrastructure remain compatible. The new Platform cancellation guard is exercised by the current Checkout regressions, and complete backend suites and fresh representative browser reads cover the integrated workspace. The prior collections were not rerun. Newman executed the current and retained collections. Postman Desktop interaction remains untested. [Previous collection evidence](milestone-06-phase-04-verification.md#real-http-and-newman)

## Reproduce the guarded HTTP checks

Start with an empty migrated disposable schema named `stockmind_phase06_test_<12 hex digits>` on a verified loopback MariaDB instance above port 3306. Configure `DB_*` and `STOCKMIND_TEST_DATADIR` for that instance. Set `PHP_BINARY` or `NEWMAN_MODULE` to the existing local executables when needed. Run `node scripts/stockmind-m07-newman.cjs` from `backend`.

The runner checks the actual database, data directory, cache, sessions and HTTP nonce before sending requests. It keeps fixture passwords and signing material in memory, uses test-only provider doubles and removes its fixture rows after stopping Laravel. The shared Postman environment exports blank proof, identity and signature fields and defaults to `allow_mutations=false`. Use the runner’s disposable verification path for these collections. There is no need for a Stripe key or a model download to exercise them.

Ten collection guard cases passed. Each collection blocked writes with mutations disabled, an invalid target, a bad proof nonce, or missing CSRF. The verified opt-in passed in both collections.

## Deployment readiness and Milestone 08 handoff

- **Stripe.** Use a dedicated sandbox account, a matching test-only server key, the exact trusted frontend return origin, and the signing secret for the matching snapshot endpoint. Keep `STRIPE_CHECKOUT_ENABLED` off until the environment and end-to-end sandbox flow are verified. Register an HTTPS snapshot endpoint for `/api/webhooks/stripe`, verify account/API version, clock synchronization, ingress size and retry monitoring, and define operator reconciliation. CLI forwarding is for local verification. Live billing, recurring renewal, refunds and dispute workflows require separate scope and approval. [Checkout configuration](stripe-checkout-api.md#configuration-and-rollout) · [Webhook prerequisites](stripe-webhooks-api.md#http-contract-and-configuration)
- **Ollama.** Run the already installed `qwen3.5:4b` on protected loopback with no public exposure. The local GGUF Q4_K_M artifact was about 3.32 GB on disk. Budget additional disk, RAM or VRAM, CPU/GPU and cache capacity for the loaded model, a 4,096-token context and the configured concurrent requests. Benchmark cold and warm starts, tail latency, concurrency and host capacity before setting operational budgets. Keep the provider connect deadline at at most 2 s and request deadline at at most 20 s. Use a shared lock and rate-limit cache for Laravel replicas. [AI deployment and measured latency](ai-assistant-api.md#failure-handling-and-deployment)
- **Retention.** Application reads hide turns older than 30 days. Physical deletion and backup expiry policy still need owner approval and production procedures. The authenticated scope payload depends on the applicable Laravel encryption keys. Plan key rotation, backup retention and controlled recovery together.
- **Scheduler and queues.** Keep `php artisan schedule:run` invoked once per minute by the host or use the equivalent managed scheduler. The existing Intelligence job runs hourly in UTC with the database cache and overlap suppression. Checkout, signed fulfillment and AI inference are synchronous and add no queue or scheduler job. Run an appropriately supervised queue worker only for any other deployed features that dispatch asynchronous jobs. Review queue persistence, retries, shutdown behavior and monitoring as part of deployment.
- **Milestone 08.** Verify production ingress, HTTPS, secure cookies, proxy trust, CORS/Sanctum origins, secret rotation and logs. Exercise access boundaries, backups and recovery on staging. Measure qualifying database and Ollama workloads under sustained concurrency and cold restarts, verify webhook delivery and reconciliation monitoring, and document incident and rollback procedures. Start with reviewed local checkpoints and deploy only after owner's authorization. Current evidence is local and sandbox only.

Known disposable folders are under `%TEMP%`: `stockmind-checkout-0db17ceffcba`, `stockmind-webhooks-d07fd19d8780`, `stockmind-stripe-sandbox-41e26a35a097`, `stockmind-ai-77b55f0f2c10`, `stockmind-payment-ai-b3f7a22313e1` and `stockmind-m07p06-9662ec92237e`. The Phase 06 disposable listeners are stopped. Development MariaDB, Vite and Ollama stayed on their existing processes. The directories remain outside the workspace. Remove a folder only through a permitted process after verifying its absolute path, instance ownership and shutdown. Retain any folder that cannot be safely removed under command policy.

## Exact checkpoint manifests

The work is relative to `22ecfee350735492a3d1c175a1357611dbc72a3d` on `main`. The worktree contains **57 proposed paths** across seven groups and seven excluded owner paths. The index is empty. All 57 proposed paths passed the targeted credential and hosted-link scan, and the new Postman environment contains blank sensitive fields. Follow the group order. The only paths that recur are the shared files described below. The configured Git author and committer both resolve without environment overrides. Preserve existing attribution and use normal Git timestamps.

1. In the Checkout group, use only the Stripe Checkout additions in `backend/.env.example`, the two Checkout limiters in `backend/app/Providers/AppServiceProvider.php` and the Checkout registration in `backend/routes/api.php`. The final Stripe adapter can travel whole with the Checkout group. Its hosted contract and sandbox account checks work independently of webhooks.
2. In the webhook group, add only the Stripe webhook registration to `backend/routes/api.php`.
3. In the AI group, take the remaining Ollama example defaults and final newline in `backend/.env.example`, the two AI limiter registrations in `backend/app/Providers/AppServiceProvider.php` and the AI route registration in `backend/routes/api.php`.

For each shared path, review the index diff at the designated checkpoint. Checkout and AI defaults or limiters are adjacent in the working diff, so use a verified edited patch or combine dependent backend groups if a clean partial stage is unavailable. Verify staged whitespace, secret safety and tests when the owner authorizes checkpoint creation.

### Exclusions

Preserve the six Milestone 02 UI polish files and the owner's study guide outside all groups.

```text
frontend/src/index.css
frontend/src/locales/company.js
frontend/src/pages/auth/AuthPages.jsx
frontend/src/pages/company/Dashboard.jsx
frontend/src/pages/company/EmployeeDetails.jsx
frontend/src/pages/company/EmployeeForm.jsx
docs/milestone-01-study-guide.md
```

Also exclude active environment files, real Stripe and signing credentials, private Postman exports, hosted Session URLs, prompt or event payload archives, databases, browser profiles, logs, dependencies and build output.

### 1. docs: plan STOCKMIND Stripe and AI architecture

```text
docs/ai-assistant-architecture.md
docs/milestone-07-api-plan.md
docs/milestone-07-business-rules.md
docs/milestone-07-implementation-plan.md
docs/stripe-integration-plan.md
```

### 2. feat: add fixed-term Stripe sandbox Checkout

```text
backend/.env.example
backend/app/Http/Controllers/Api/Company/SubscriptionCheckoutController.php
backend/app/Providers/AppServiceProvider.php
backend/app/Services/Company/SubscriptionCheckoutService.php
backend/app/Services/Platform/SubscriptionService.php
backend/app/Services/StripePaymentService.php
backend/config/services.php
backend/routes/api.php
backend/routes/stockmind-checkout-api.php
backend/scripts/stockmind-checkout-contention.php
backend/tests/Feature/Company/SubscriptionCheckoutApiTest.php
```

### 3. feat: fulfill Stripe payments from signed webhooks

```text
backend/app/Http/Controllers/Api/StripeWebhookController.php
backend/app/Services/Platform/NotificationService.php
backend/app/Services/StripeWebhookService.php
backend/routes/api.php
backend/routes/stockmind-stripe-webhook-api.php
backend/scripts/stockmind-stripe-webhook-contention.php
backend/tests/Feature/StripeWebhookApiTest.php
```

### 4. feat: add the authorized local AI assistant API

```text
backend/.env.example
backend/app/Contracts/AiProviderInterface.php
backend/app/Enums/AiIntent.php
backend/app/Http/Controllers/Api/Company/AiConversationController.php
backend/app/Http/Controllers/Api/Company/AiMessageController.php
backend/app/Http/Requests/Company/AiMessageRequest.php
backend/app/Providers/AppServiceProvider.php
backend/app/Services/AI/AiAnswer.php
backend/app/Services/AI/AiChatService.php
backend/app/Services/AI/AiConversationService.php
backend/app/Services/AI/AiFacts.php
backend/app/Services/AI/AiProviderFailure.php
backend/app/Services/AI/OllamaProvider.php
backend/config/ai.php
backend/routes/api.php
backend/routes/stockmind-ai-api.php
backend/tests/Feature/Company/AiAssistantApiTest.php
```

### 5. test: verify Milestone 07 HTTP contracts

```text
backend/postman/STOCKMIND_AI.postman_collection.json
backend/postman/STOCKMIND_Milestone_07_Local.postman_environment.json
backend/postman/STOCKMIND_Stripe.postman_collection.json
backend/scripts/stockmind-m07-newman.cjs
backend/scripts/stockmind-m07-test-router.php
backend/scripts/stockmind-m07-test-support.php
```

### 6. feat: add the Company Checkout and AI workspace

```text
frontend/src/context/Preferences.jsx
frontend/src/layouts/CompanyLayout.jsx
frontend/src/locales/paymentsAi.js
frontend/src/pages/company/Billing.jsx
frontend/src/pages/company/CompanyWorkspace.jsx
frontend/src/pages/company/SubscriptionCheckout.jsx
frontend/src/pages/company/assistant/AssistantWorkspace.jsx
frontend/src/pages/company/assistant/assistant.css
frontend/src/services/paymentsAi.js
```

### 7. docs: finalize Milestone 07 verification and handoff

```text
README.md
docs/ai-assistant-api.md
docs/frontend-payments-ai.md
docs/milestone-07-final-verification.md
docs/stripe-checkout-api.md
docs/stripe-webhooks-api.md
```
