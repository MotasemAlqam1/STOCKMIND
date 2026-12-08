# STOCKMIND Milestone 02 final verification

Verification report dated December 8, 2026, Asia/Amman. Milestone 02 delivers the Company Admin workspace in the existing Laravel and React application and preserves the existing Super Admin workspace. This is the local milestone verification and owner checkpoint handoff.

## Completed phases

| Phase | Deliverable |
| --- | --- |
| 01 | Owner-approved business rules, Company route and permission matrix, and implementation plan |
| 02 | Company API and shared tenant password flow, including shared employee capacity enforcement |
| 03 | Isolated Laravel, Newman, security, MariaDB contention and session replay verification |
| 04 | Company Admin React workspace and browser integration |
| 05 | Final contract and integration checks, test tooling stabilization, documentation, and proposed Git checkpoint |

See the [approved rules](milestone-02-business-rules.md), [implementation plan](milestone-02-implementation-plan.md), [Phase 03 report](milestone-02-phase-03-verification.md), and [Phase 04 frontend report](frontend-company.md#phase-04-verification).

## Verified scope and architecture

Laravel registers **32 Platform endpoints, 32 Company endpoints, five original auth entry points, and one shared tenant password endpoint**. The original auth routes are `GET /sanctum/csrf-cookie`, `POST /api/auth/register-company`, `POST /login`, `POST /logout`, and `GET /api/auth/me`. The shared route is `PATCH /api/auth/password`. The 46-permission registry and five fixed roles remain in place. The isolated migrated MariaDB schema contains 33 tables, including 25 business tables, from the existing 29 migrations. Source contains 25 Eloquent models.

The Company API follows explicit route groups, account and tenant middleware, Form Requests, controllers, services, scoped Eloquent queries, and API Resources. Company identity comes from the authenticated session. Tenant-owned lookups, employee role ceilings, actor authority, and notification recipient ownership are enforced on the backend. Cross-tenant and missing protected resources use the same safe 404 response. Billing reads use scoped records and preserve original currency and decimal precision. See the [Company API contract](company-admin-api.md).

Super Admin retains the Platform workspace. Operational Company Admins reach their Company dashboard after the backend confirms eligibility. Restricted Company Admins reach account status with approved account-level navigation. Eligible tenant users with a required temporary password change go through the shared password form. Employees with no pending password change see their supported account status. The Axios client uses Sanctum cookies and XSRF, cancels obsolete reads through the existing resource hooks, and refreshes CSRF on 419 for an explicit user retry. Employee creation and other sensitive writes are never replayed automatically.

## Approved business rules verified

- Company Admins manage their own employees in the three employee roles. Employee lifecycle actions preserve historical references through deactivation. Temporary password resets require the employee to change the password and invalidate earlier sessions.
- Permission batches enforce actor authority, the target role ceiling, and non-delegable keys. Using a feature still requires its purchased entitlement. Role changes retain compatible overrides and warehouse links. A single override can be reset to role inheritance.
- Warehouse replacement validates all IDs before mutation and completes atomically. Existing inactive warehouse links may be kept or removed, and new warehouse links require active warehouses.
- Company and Platform employee activation and Company employee creation share the purchased-snapshot capacity check with company-first locking. Active employee accounts consume seats. Company Admins and inactive employees do not. Explicit null is unlimited. Unknown capacity prevents growth, while above-limit existing employees stay active.
- Operational routes require company and subscription eligibility. Eligible restricted administrators can still see the permitted profile, notices, status and billing data. Personal profile fields and company contact fields use separate write contracts.

## Academy demonstration and employee request lifecycle

| Layer | Real source |
| --- | --- |
| Company route declarations | [backend/routes/stockmind-company-api.php](../backend/routes/stockmind-company-api.php) |
| Employee controller | [backend/app/Http/Controllers/Api/Company/EmployeeController.php](../backend/app/Http/Controllers/Api/Company/EmployeeController.php), `EmployeeController::store` |
| Employee Form Requests | [CompanyMutation.php](../backend/app/Http/Requests/Company/CompanyMutation.php) for writes and [CompanyQuery.php](../backend/app/Http/Requests/Company/CompanyQuery.php) for reads |
| Employee service | [backend/app/Services/Company/EmployeeService.php](../backend/app/Services/Company/EmployeeService.php), `EmployeeService::create` |
| Shared employee capacity | [backend/app/Services/EmployeeCapacity.php](../backend/app/Services/EmployeeCapacity.php), `EmployeeCapacity::requireSeat` |
| Employee serializer | [backend/app/Http/Resources/Company/EmployeeResource.php](../backend/app/Http/Resources/Company/EmployeeResource.php) |
| Company React API service | [frontend/src/services/company.js](../frontend/src/services/company.js), `employees.create` |
| Axios and browser session | [frontend/src/services/api.js](../frontend/src/services/api.js) |
| Employee creation page | [frontend/src/pages/company/EmployeeForm.jsx](../frontend/src/pages/company/EmployeeForm.jsx) |
| Postman collection | [backend/postman/STOCKMIND_Company.postman_collection.json](../backend/postman/STOCKMIND_Company.postman_collection.json) |

`EmployeeForm` loads roles and plan usage, collects contact and temporary password fields, then calls `employees.create` through `useAction`. The shared Axios client sends a credentialed `POST /api/company/employees` with the XSRF header. Laravel checks session, role, tenant, password status, operational eligibility, and employee management permission. `CompanyMutation` validates the request, and `EmployeeController::store` passes the validated fields to `EmployeeService::create`. `OperationalWrite::run` locks the company and actor and rechecks operational access. `EmployeeCapacity::requireSeat` reads the current purchased snapshot and checks the licensed capacity. Eloquent saves the tenant-owned `User` in MariaDB with a hashed password and the password-change flag. `EmployeeResource` returns HTTP 201 and the approved fields. React clears the password input and navigates to the detail page, which loads the new record from the API. A capacity conflict returns 409, refreshes usage, and leaves the form available for an explicit retry.

## Newly executed Phase 05 verification

| Check | Actual result |
| --- | --- |
| `php artisan route:list --path=api/company -v`, `--path=api/platform -v`, `--path=api/auth -v` and route manifest | Counts above confirmed. The five original auth endpoints were found across web, API and Sanctum routes. All 32 Company client methods and the shared password method matched Laravel HTTP methods and paths. |
| `php artisan test --compact`, SQLite `:memory:` | **67 passed, 857 assertions, 0 failed, 0 skipped**. The connection and empty SQLite backing path were confirmed before execution. |
| `php artisan test --compact`, MariaDB 10.4.32 | **67 passed, 808 assertions, 0 failed, 0 skipped**. The verified test process used loopback port 13321, a disposable schema, and database-backed sessions. |
| Focused real HTTP at `http://localhost:18085` | **11 requests passed.** Guest rejection, cookie and CSRF initialization, tenant sign-in, temporary-password restrictions, successful shared password change, operational access, logout, and subsequent 401. |
| `npm.cmd run lint` | Passed. |
| `npm.cmd run build` | Passed without warnings in the standard production build. |

The first MariaDB test invocation carried the browser preview's origin, while five existing Laravel cases send the conventional localhost:5173 origin. They received 401 or 419 as expected for an unrecognized stateful origin. Re-running with the Laravel test origin passed without application or test source changes.

### Newman retention and test harness correction

The final review found that the legacy Auth Postman template defaulted to the development URL and its full run could create a company without an explicit mutation opt-in. The Auth collection now requires the verified loopback API on port 18081 and local `allow_mutations=true` for writes. The exported template defaults to the isolated URL and mutations disabled. The legacy Newman runner now supports `--auth-only`, with the default Auth-plus-Platform workflow preserved.

Platform and Company API behavior and their collections were unchanged in Phase 05. The full Phase 03 runs remain their evidence. All three collections parsed, all exported account fields stayed blank, and their mutation safeguards were reviewed. Postman Desktop remains an owner walkthrough.

The affected Auth collection was rerun with `node scripts/stockmind-platform-newman.cjs --auth-only` against the verified disposable API at `http://127.0.0.1:18081`. **21 requests and 36 assertions passed, with zero failures, skipped requests, or runtime errors.** Local script checks also confirmed the guard rejects writes for the development URL and for an isolated target without opt-in. Those guard checks made no HTTP requests.

### Retained evidence from previous phases

| Previous evidence | Result |
| --- | --- |
| Phase 03 Company Newman | 168 requests and 295 assertions, zero failures or skipped requests |
| Phase 03 Platform Newman | 65 requests and 141 assertions, zero failures or skipped requests |
| Phase 03 supplemental HTTP | 58 requests, including separate-process stale-session replay, zero failures |
| Phase 03 InnoDB contention | Six Company cases and five Platform cases passed. Capacity, role and permission behavior, and relevant locking code were unchanged, so these specialized tests were not rerun. |
| Phase 04 full browser integration | 17 Chrome checkpoints, live endpoint integration and representative Platform regression, plus Chrome and Edge responsive checks |

## Final browser and accessibility review

**Chrome 158 and Edge 158 each passed all six focused checkpoints** against the isolated Vite preview at `http://localhost:15173` and Laravel at `http://localhost:18085`. Each run reported zero uncaught exceptions and zero application console errors.

| Checkpoint | Chrome and Edge result |
| --- | --- |
| Super Admin | Signed in, loaded and restored the dashboard, navigated to Companies and Users, opened a user detail, rejected a Company direct URL, and signed out. |
| Operational Company Admin | Signed in through the backend eligibility check, opened the dashboard, employee list and detail, and loaded permission and warehouse panels. |
| Company account functions | Loaded subscription usage, unread notifications and profile. A direct Platform URL redirected out of the Platform workspace. |
| Responsive and keyboard | Checked 1440, 1024, 768 and 390 px, English LTR, Arabic RTL and dark mode, page width, named mobile navigation, Escape dismissal and visible focus restoration. |
| Restricted Company Admin | Expired subscription explained on account status. Billing remained available and an operational direct URL redirected to status. |
| Employee requiring a password change | Forced change screen appeared, direct Company management navigation stayed unavailable, and the employee could view the permitted account status and sign out. The new HTTP smoke separately completed the shared password change. |

Reviewed explicit contact labels, icon-button names, heading hierarchy, status text, inner table scrolling, and a tabular equivalent to the employee chart. The dark-mode token samples measured **18.00:1** for heading on background, **12.02:1** for body text on surface, and **9.90:1** for link text on surface in both browsers. These are representative checks. Firefox, Safari, extensive assistive-technology interaction and full WCAG conformance remain unverified.

The initial concurrent browser run lost its connection across an environment pause. The successful rerun used a fresh isolated API listener and ran the two browsers sequentially. This was a test environment recovery and required no application code change.

## Bounded performance review

A local MariaDB fixture company contained three employee accounts. Each warmed service was sampled three times after entering tenant context. Query count and median PHP wall time exclude HTTP transport, HTTP middleware, browser rendering, and production load.

| Service sample | Queries | Median |
| --- | ---: | ---: |
| Dashboard aggregates | 10 | 7.08 ms |
| Employee list | 8 | 5.07 ms |
| Permission registry | 3 | 2.64 ms |
| Employee permissions | 12 | 8.06 ms |
| Warehouse options | 10 | 6.21 ms |
| Subscription list | 8 | 10.10 ms |
| Payment list | 7 | 7.22 ms |
| Notification list | 2 | 1.84 ms |

Dashboard counts use tenant-scoped aggregates and limit recent notifications to five. The employee, warehouse option, subscription, payment, and notification lists use bounded pagination. Permission details eager-load assigning users. The query review found repeated actor and subscription checks and a separate override read for effective permissions. It found no reproducible per-row notification or billing query fan-out in these reviewed paths. Warehouse assignment replacement batches its database work. The navbar refreshes unread counts after mutations and loads its preview when opened. The frontend continues to lazy-load the Company workspace and chart code.

| Production bundle | Raw | gzip |
| --- | ---: | ---: |
| Initial JavaScript | 433.97 kB | 135.22 kB |
| Company workspace | 26.50 kB | 7.21 kB |
| Company dashboard | 4.06 kB | 1.59 kB |
| Shared chart chunk | 419.76 kB | 119.06 kB |
| CSS | 28.84 kB | 7.44 kB |

## Startup and Postman demonstration

Use the [README startup instructions](../README.md#getting-started) and keep both application hosts consistent. The default Vite origin is `http://localhost:5173` and the default API URL is `http://localhost:8000`. Set the Laravel stateful domain to `localhost:5173` and the configured CORS frontend origin to `http://localhost:5173`. A Company Admin needs an eligible account, an active company, and a qualifying subscription for operational pages.

For the academy walkthrough, use the [isolated fixture setup](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment) and [Company Postman Desktop guide](company-admin-postman-guide.md). Import the repository collection and blank environment template, select the verified isolated API, use the cookie jar, initialize CSRF, and enable local mutations only for that instance. Demonstrate account status, employee creation, employee details, capacity, and logout. Full Postman mutations belong on disposable fixtures.

## Git checkpoint recommendation

Branch `main` and the local `origin/main` tracking reference still point to `678807df0a1b94863e3fd4cb0b8ef44f97debd2d`. The intended checkpoint includes the Company API, shared Auth and Platform capacity integration, Company React workspace, accompanying Laravel tests and isolated test runners, Postman collections and blank templates, and reviewed milestone documentation. Review the tracked edits and untracked feature files together when preparing the owner-approved commit.

The reviewed candidate contains 111 paths, including 36 tracked edits and 75 new milestone files. `git diff --check` passed and the staged set was empty. The scoped secret scan found no matches to selected high-confidence secret formats or active local secret values in the candidate files. The three Postman environment templates have blank credential fields. Git ignore rules cover active environments, logs, dependency directories, local SQLite files, and build output.

Exclude the pre-existing untracked `docs/milestone-01-study-guide.md` unless its owner explicitly includes it. Keep active environments, credentials, private Postman exports, browser profiles, temporary databases, logs, dependencies, and build artifacts out of staging. The proposed commit message is `feat: complete STOCKMIND company admin workspace`.

## Environment safety and completion

Phase 05 passed. The test tooling and documentation changes are ready for owner review. Application code, migrations, dependency definitions, the development database, and Git history were preserved. No production deployment, Stripe calls, or development account changes were part of verification.

The three Phase 05 disposable schemas were checked empty of their fixtures, the private credential file was removed, and the owned HTTP, browser-debugging, and MariaDB listeners stopped. Stopped database and browser artifacts and the isolated preview output remain under the current user's temporary folder outside the repository. Prior phases' temporary artifacts and unrelated development processes were left in place. Nothing was staged, committed, or pushed.

## Next milestone handoff

Milestone 03 can build Warehouse & Catalog Management on the existing Company workspace, tenant authorization, and schema. Its proposed scope is warehouses, floors, shelves, warehouse access, categories, auto parts, suppliers, supplier-part relationships, and purchased warehouse and part limits. Obtain owner direction before starting. This milestone verification does not establish production readiness.
