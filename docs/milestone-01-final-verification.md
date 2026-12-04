# STOCKMIND Milestone 01 — Foundation and Super Admin Dashboard

Phase 09 verification was run on December 4, 2026. This milestone delivers the shared database and application foundation, session authentication, tenant authorization, and the Super Admin workspace.

**Checkpoint status: PASS.** The local integration, regression, and data integrity checks passed. Deployment and the tenant operations modules remain future milestones.

## Completed work

| Phase | Deliverable |
| --- | --- |
| 01 | MariaDB schema with 25 business tables, eight infrastructure tables, and 29 migrations |
| 02 | 25 Eloquent models and 14 backed enums |
| 03 | Account, plan, and demo seeders with model factories |
| 04 | Company registration and Sanctum SPA authentication |
| 05 | Hybrid RBAC, tenant isolation, account eligibility, and subscription entitlements |
| 06 | 32 Super Admin API endpoints |
| 07 | API and Postman review, legacy subscription disposition, and React handoff |
| 08 | React Super Admin Dashboard with English and Arabic, light and dark themes, and responsive layouts |
| 09 | Integration regression, database integrity and contention checks, browser review, and Git checkpoint preparation |

## Architecture and API

Laravel 12 and PHP 8.2 provide the modular monolith. MariaDB is the development datastore and SQLite supports fast tests. The React 19 SPA uses Vite, React Router, Tailwind CSS, Axios, Lucide, and Recharts. PHPUnit and Newman cover PHP behavior and live API contracts.

The five authentication routes initialize CSRF, log in, look up the current user, register a company, and log out. Axios sends credentials and the XSRF header for the configured first-party API. Sanctum restores a Laravel database session and active-account middleware checks account eligibility. React restores the current user on reload and uses role guards for navigation. Laravel enforces authorization through role and permission middleware, policies, tenant-aware lookups, and composite foreign keys. Fixed role defaults, permission ceilings, and scoped grants or revokes preserve the tenant boundary.

The 32 platform routes and eight React modules cover Dashboard, Companies, Users, Plans, Subscriptions, Payments, Notifications, and Profile. List endpoints use bounded server-side pagination and allowlisted sorting. They return filtered results through resources. Password and session internals remain private. The client handles validation, forbidden access, lost sessions, CSRF expiry, and business conflicts. A fresh CSRF cookie is fetched for recovery from 419. Sensitive requests require deliberate resubmission after refreshing.

Platform activation requires an eligible company, an explicit manual subscription, and manual payment confirmation. Activation and its local payment and notification effects are transactional. Stripe-category subscriptions require a separate verified payment flow. Dashboard revenue stays grouped by currency and monetary fields preserve decimal strings. Notification reads are scoped to the signed-in owner.

API details and Postman Desktop import steps are in the [Super Admin API reference](super-admin-api.md). Frontend workflows are in the [platform frontend guide](frontend-platform.md). For policy and permission contracts, see the [authorization guide](authorization.md).

## Verification results

| Check | Phase 09 result |
| --- | --- |
| Laravel / SQLite in memory | 46 passed, 554 assertions, zero failures or skips |
| Laravel / isolated MariaDB 10.4.32 | 46 passed, 516 assertions, zero failures or skips |
| Authentication Newman | 21 requests, 36 assertions, zero failures or skips |
| Platform Newman | 65 requests, 141 assertions, zero failures or skips |
| Frontend ESLint and Vite production build | Both passed, zero build warnings |
| Development database | Read-only audit confirmed 33 tables, 29 applied migrations, 38 tenant composite foreign keys, and the permission and notification unique indexes |

Newman exercised real HTTP, database sessions, cookies, and CSRF. The combined Laravel and Newman runs covered all 32 platform and all five authentication routes, including permission denials, cross-tenant and notification boundaries, password change, manual subscription activation, conflict responses, and decimal currency totals. The development data checks found no invalid tenant relationships in the audited records, overlapping active subscriptions, missing pending activation methods, inconsistent payment amounts or refunds, or duplicate notification deduplication keys. Orbit subscription 4 remains pending with a manual activation method, and its USD 29.00 payment remains pending. The earlier approved correction was only inspected during this phase.

No critical or high-severity security defect was identified in the reviewed paths. The checkpoint scan found no matching local secret values or recognized secret formats. Postman template credentials remain blank, and the local Vite file exposes only the API URL. The security review covers the implemented milestone and local configuration.

## MariaDB contention

Each scenario launched two distinct Laravel worker processes. A coordinating connection held a test lock until both workers appeared simultaneously in InnoDB's `LOCK WAIT` state. The tests then checked final state, side effects, and error codes.

| Scenario | Observed result |
| --- | --- |
| Activate the same subscription twice | One activation, one manual payment, one notification, and one `409 subscription_activation_invalid`. Dates and payment details matched. |
| Activate two pending subscriptions for one company | One activation, one manual payment, one notification, and one `409 subscription_overlap`. The losing subscription stayed pending. |
| Approve and reject one pending company | Approval won and produced one notification. Rejection returned `409 company_transition_invalid`. Company metadata matched the winner. |
| Grant and revoke one employee permission | Revoke committed before grant in the recorded run. The one persisted override and effective permission matched the final grant. Tenant and permission-ceiling violations were denied. |
| Retry the same notification twice | Both retries completed. One notification row retained the original content. |

The contention, Newman, and browser runs verified fixture cleanup in their disposable schemas. The test-owned database and browser processes were stopped and their Phase 09 temporary artifacts were removed. No development records were written and no schema files or dependencies changed.

## Browsers and accessibility

Phase 09 verified headless Chrome 158 and Microsoft Edge 158 at 1440, 1024, 768, and 390 px against real Laravel sessions. The smoke covered invalid and valid login, reload restoration, protected direct URLs, dashboard data, navigation across the platform, company search and paging, dialog validation, notification badges and read actions, logout, and tenant denial. English LTR, Arabic RTL, light and dark themes, and mobile navigation were exercised. The application console reported no uncaught exceptions or application errors. The broader Phase 08 Chrome walkthrough and owner acceptance are prior evidence.

The browser and source review covered headings, form labels, icon-button names, keyboard focus, modal focus and Escape, status text, table scrolling, and reduced-motion settings. Dialog Escape now restores focus to its trigger. Charts with visual series have accessible tables with localized data and currency values. Representative foreground/background contrast pairs ranged from 4.55:1 to 12.02:1 across the themes. This was a spot check. Dedicated screen-reader and high-zoom testing remain open.

Firefox and Safari were outside the executed browser coverage. A manual cross-browser check can use the local startup steps below. In each browser, verify direct-route login and reload, dashboard charts and navigation, company pagination and search, keyboard dismissal of a confirmation dialog, English and Arabic at desktop and phone widths, theme switching, unread badge refresh, and logout.

## Performance

These are single Laravel kernel samples on a small disposable fixture dataset, with no HTTP transport, browser timing, or production load. Bytes are uncompressed JSON.

| Request | SQL queries | PHP time | Response |
| --- | ---: | ---: | ---: |
| Dashboard overview | 27 | 55.26 ms | 6,118 B |
| Companies list | 6 | 8.78 ms | 2,387 B |
| Users list | 6 | 5.74 ms | 2,852 B |
| Subscriptions list | 8 | 7.92 ms | 3,250 B |
| Payments list | 7 | 5.53 ms | 1,964 B |
| Notifications list | 5 | 4.61 ms | 785 B |
| Company detail | 12 | 9.83 ms | 1,479 B |
| Subscription detail | 8 | 5.38 ms | 795 B |

Lists paginate and eager-load their resource relationships. The client debounces search, cancels stale list requests, and loads dashboard charts separately. Local MariaDB EXPLAIN showed selected indexes for subscription validity, filtered payments, and per-user notifications. The company list default order used a filesort, and currency aggregation used a scan and temporary grouping on the small demo dataset. Evaluate those plans with realistic row counts before proposing changes.

Vite emitted 409.88 kB initial JavaScript (129.39 kB gzip), 472.11 kB dashboard JavaScript (132.36 kB gzip), and 27.33 kB CSS (7.13 kB gzip). Recharts remains in the lazy dashboard chunk. CDN and real-user performance remain outside the local sample.

## Start the application locally

1. Start MySQL through XAMPP. For the existing installation, keep `stockmind_db` and `backend/.env`. Confirm the local DB settings, database sessions, `APP_URL=http://localhost:8000`, `FRONTEND_URL=http://localhost:5173`, and `SANCTUM_STATEFUL_DOMAINS=localhost:5173`. Local cookies use a host-only domain with both processes on `localhost`.
2. From `backend`, run `php artisan serve --host=localhost --port=8000`.
3. From `frontend`, run `npm.cmd ci` if dependencies are absent. Create `.env` from the example if needed and set `VITE_API_URL=http://localhost:8000`. Run `npm.cmd run dev -- --host localhost --port 5173 --strictPort`.
4. Open `http://localhost:5173/login` and sign in with the locally configured Super Admin account.

For a fresh local installation, first create an empty MariaDB database. In `backend`, run `composer install`, copy `.env.example` to `.env`, configure the database and the local `STOCKMIND_ADMIN_EMAIL` and `STOCKMIND_ADMIN_PASSWORD`, then run `php artisan key:generate`, `php artisan migrate`, and `php artisan db:seed`. Set `STOCKMIND_DEMO_PASSWORD` locally if deliberately running the demo seeder. Keep existing installations on their existing application key and database.

## Reproduce verification

From `backend`, run the SQLite suite in a dedicated terminal with these overrides:

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = ''
php artisan test
```

For MariaDB, provision a disposable loopback instance on a dedicated port above 3306 and an empty schema named `stockmind_phase05_test_<12 hex digits>`. In a dedicated terminal, set `APP_ENV=testing`, `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, that instance's `DB_PORT`, the dedicated `DB_DATABASE`, and its disposable credentials. Clear any prior `DB_URL` or supply a matching isolated DSN. Confirm the resolved schema, port, and data directory against the disposable instance before migrating with `php artisan migrate`. Run:

```powershell
php artisan test
php scripts/stockmind-concurrency-check.php
node scripts/stockmind-platform-newman.cjs
```

Both scripts require empty fixture tables. The contention runner needs permission to inspect InnoDB transaction state in the disposable instance. The Newman runner requires a locally available Newman module. Set `NEWMAN_MODULE` to its location if needed. Review fixture cleanup on each run. From `frontend`, use `npm.cmd run lint` and `npm.cmd run build`.

## Git checkpoint and remaining scope

The milestone worktree is on `main`. `git diff --check` passed, and the staged set is empty. The proposed checkpoint includes the existing Phase 01–08 source, migrations, tests, Postman templates and scripts, React files, and Phase 09 verification work. Exclude active `.env` files, private Postman environments and cookies, logs, dependency folders, cached and generated output, browser profiles, database files, and temporary test artifacts. The worktree is ready for owner review and approved staging. Suggested commit message is `feat: complete STOCKMIND foundation and super admin dashboard`.

The next milestone can start with the Company Admin Dashboard and tenant-scoped employee and warehouse assignments. Follow with warehouse, floor, and shelf setup, product catalog and suppliers, then inventory and stock movements. Purchasing, receiving, forecasting, the AI assistant, Stripe checkout and webhooks, automatic billing, and deployment remain future work.
