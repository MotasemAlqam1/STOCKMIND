# STOCKMIND Company Admin frontend

The Company workspace runs in the existing React application. It uses the Navy sidebar, blue actions, theme tokens, shared forms and dialogs, and the existing Axios/Sanctum session flow. The Platform workspace keeps its navigation and API contracts. Both use the shared shell and notification inbox. See the [Company API contracts](company-admin-api.md) for request fields and server behavior.

## Startup

Use the normal reviewed backend configuration and start Laravel with `php artisan serve --host=localhost --port=8000`. From `frontend`, set the existing `VITE_API_URL` to `http://localhost:8000` and run `npm.cmd run dev -- --host localhost --port 5173 --strictPort`. Use the same host spelling for the frontend and API, and configure the frontend origin in Laravel's Sanctum and CORS settings. Existing tenant sessions require a fresh login after the backend session protection rollout.

Use a verified disposable database for scripted workflows or demonstrations that create accounts or change data. The [Phase 03 isolation procedure](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment) explains database preflight. To use different ports for an isolated run, set `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS` for the actual frontend origin and set `VITE_API_URL` before starting or building the SPA.

## Routes and access

| Route | Component and access |
| --- | --- |
| `/login` | Existing shared sign-in and CSRF initialization |
| `/platform/*` | Existing Super Admin routes and role guard |
| `/account-status` | Shared account status page. Company Admin sees live operation and subscription status and account links. Employee sees their account status and supported actions. |
| `/change-password` | Shared tenant password screen for eligible employees and Company Admins |
| `/company/dashboard` | Lazy Company dashboard, operational |
| `/company/employees` | Employee list, search and server pagination, operational |
| `/company/employees/new` | Creation form and current seat availability, operational |
| `/company/employees/:id` | Employee contact, role, activation/deactivation, reset, permissions and assignments, operational |
| `/company/settings` | Company contact settings, operational |
| `/company/subscription` | Current purchased subscription and plan usage, account |
| `/company/subscriptions` and `/company/subscriptions/:id` | Subscription history and detail, account |
| `/company/payments` and `/company/payments/:id` | Read-only payment history and detail, account |
| `/company/notifications` | Own inbox and read actions, account |
| `/company/profile` | Current-user information, contact form and password link, account |

`AuthProvider` resolves `GET /api/auth/me` and cancels older session reads. A Company Admin gets the separate `GET /api/company/account-status` resource. `SessionDestination` handles login and entry destinations. `CompanyRoute` verifies the tenant role and required password status. `CompanyOperationalRoute` waits for the server's `operations_allowed` before displaying operational pages. The backend remains authoritative. When a Company response reports a lifecycle restriction, the Axios interceptor triggers a fresh status check. Restricted navigation retains billing, notifications, profile, and account status.

The shared change-password screen posts the current password and confirmed replacement to `PATCH /api/auth/password`. It clears inputs after the attempt, refreshes `/api/auth/me` after success, and reevaluates the user's destination. It preserves the rotated server session and CSRF cookie. The Platform password route remains separate.

## Company service and UI coverage

The following paths are relative to `/api/company` unless otherwise stated. All Company services use the shared Axios client with cookies, XSRF, and abort signals for reads.

| API | Client function | Connected UI |
| --- | --- | --- |
| GET `/dashboard` | `dashboard.get` | Metrics, employee distribution, current subscription, usage and recent notifications |
| GET `/employees` | `employees.list` | Search, role/status filters, sort, pages |
| POST `/employees` | `employees.create` | Dedicated creation form |
| GET `/employees/{employee}` | `employees.get` | Employee detail and post-mutation refresh |
| PATCH `/employees/{employee}` | `employees.update` | Name, email, and phone form |
| PATCH `/employees/{employee}/role` | `employees.changeRole` | Confirmed role change |
| PATCH `/employees/{employee}/activate` | `employees.activate` | Confirmed activation |
| PATCH `/employees/{employee}/deactivate` | `employees.deactivate` | Confirmed deactivation |
| PATCH `/employees/{employee}/password` | `employees.resetPassword` | Temporary-password reset dialog |
| GET `/roles` | `roles.list` | List filter, creation and role editing |
| GET `/permissions` | `permissions.list` | Registry, role ceiling and entitlement labels |
| GET `/employees/{employee}/permissions` | `permissions.get` | Current defaults, overrides and effective permissions |
| PUT `/employees/{employee}/permissions` | `permissions.save` | Batch grant and revoke changes |
| DELETE `/employees/{employee}/permissions/{permission}` | `permissions.reset` | Restore role inheritance for one permission |
| GET `/warehouses/options` | `warehouses.options` | Search and page active warehouses |
| GET `/employees/{employee}/warehouses` | `warehouses.get` | Current assignments, including retained inactive links |
| PUT `/employees/{employee}/warehouses` | `warehouses.save` | Replace selection, including empty selection |
| GET `/settings` | `settings.get` | Company contact and read-only currency display |
| PATCH `/settings` | `settings.update` | Contact form |
| GET `/subscription` | `subscriptions.current` | Current purchased subscription or empty state |
| GET `/subscriptions` | `subscriptions.list` | Filtered subscription history |
| GET `/subscriptions/{subscription}` | `subscriptions.get` | Subscription and snapshot detail |
| GET `/plan-usage` | `subscriptions.usage` | Plan usage and employee creation capacity |
| GET `/payments` | `payments.list` | Filtered payment history |
| GET `/payments/{payment}` | `payments.get` | Currency-preserving payment detail |
| GET `/notifications` | `notifications.list` | Inbox and top-bar preview |
| GET `/notifications/unread-count` | `notifications.count` | Unread indicator, refreshed after read operations |
| PATCH `/notifications/{notification}/read` | `notifications.read` | Mark one message read |
| PATCH `/notifications/read-all` | `notifications.readAll` | Confirmed mark-all action |
| GET `/profile` | `profile.get` | Current profile |
| PATCH `/profile` | `profile.update` | Name and phone form |
| GET `/account-status` | `accountStatus.get` | Workspace eligibility, account explanation and refresh |
| PATCH `/api/auth/password` | `changeTenantPassword` in `authService.js` | Shared mandatory and voluntary password flow |

Employee editors refresh from server state. Permission batches change selected grants and revocations, and per-permission Reset restores role inheritance. The UI displays effective RBAC separately from feature availability. The warehouse picker keeps selected IDs across pages and distinguishes retained inactive warehouses. Billing shows finite, full, above-limit, unlimited, and unknown capacity and has no mutation controls. Payments keep original currency and decimal precision.

## Employee creation request lifecycle

1. `src/pages/company/EmployeeForm.jsx` reads the role choices and usage from Laravel. Its submit handler collects name, email, phone, role, temporary password and confirmation, then calls `employees.create(payload)` through `useAction`.
2. `src/services/company.js` sends `POST /api/company/employees` through `src/services/api.js` with Sanctum cookies, XSRF, and JSON. Ownership comes from the session.
3. `backend/routes/stockmind-company-api.php` routes to `EmployeeController::store`. Middleware checks the authenticated account, role, tenant, password requirement, company, subscription, and the employee management permission.
4. `CompanyMutation` validates the JSON shape and fields. `EmployeeController::store` passes validated values to `EmployeeService::create`. `OperationalWrite::run` locks the company and actor and rechecks access. `EmployeeCapacity::requireSeat` reads the purchased snapshot and active employee count. Eloquent saves the `User` with the scoped company, hashed password, and required password-change flag.
5. `EmployeeResource` serializes the employee under `data` with HTTP 201. The form clears password inputs and navigates to the new ID. The detail page loads the returned record through `employees.get`. A capacity conflict leaves the form and safe field values available, refreshes capacity, and requires explicit resubmission.

## Localization, responsive behavior, and errors

`Preferences` applies English LTR or Arabic RTL and light or dark tokens. `locales/company.js` adds Company text and labels for all 31 registered Company permissions. Company charts include a separate accessible data table. Tables scroll inside their region, and the native dialogs provide keyboard dismissal and focus restoration. The compact drawer keeps the same permission-filtered links as desktop.

The shared HTTP path normalizes 401, 403, 404, 409, 419, 422, 429, transport errors and server errors. Form Requests surface safe field errors. A 419 refreshes CSRF, checks the session and leaves retry to the user. Reads may be retried from their error state. Sensitive writes are never automatically replayed.

## Phase 04 verification

**Result: PASS.** ESLint passed and Vite built the production output with no warnings. The initial JavaScript bundle was 433.97 kB (135.22 kB gzip), the lazy Company workspace was 26.50 kB (7.21 kB gzip), the Company dashboard was 4.06 kB (1.59 kB gzip), and the shared lazy chart chunk was 419.76 kB (119.06 kB gzip). CSS was 28.84 kB (7.44 kB gzip). The isolated preview was built with its own API URL and served at `http://localhost:15173` against Laravel at `http://localhost:18085`. The database was a verified disposable MariaDB 10.4.32 process on port 13319 with database-backed sessions.

| Browser check | Actual result |
| --- | --- |
| Chrome 158 Company workflow | 17 grouped checkpoints passed. Company login, dashboard, reload, list filters, creation, detail, update, role, grant/revoke/reset, assignment/removal, capacity, lifecycle, password reset, settings, subscription/usage/history/detail, payments, notifications and profile all ran against Laravel. |
| Chrome 158 routing and errors | Restricted expired account, employee temporary-password routing and completion, unauthorized direct URLs, logout, duplicate email 422, capacity 409, network retry, and CSRF 419. In the CSRF case, a direct read confirmed the profile was unchanged until explicit resubmission. |
| Chrome 158 lifecycle boundary | A second disposable Company Admin's company changed from active to suspended after the browser loaded its operational state. A real API 403 caused a status refresh and account-status navigation. Account billing remained available and logout was followed by HTTP 401. |
| Chrome 158 responsive and keyboard | 1440, 1024, 768 and 390 px, English light and Arabic RTL dark, no page-wide horizontal overflow, mobile drawer Escape and focus restoration. Inspected desktop and mobile screenshots. |
| Edge 158 smoke | Company sign-in, dashboard, all four widths, Arabic RTL dark, mobile drawer and navigation, locally scrolling employee table, creation form, and reset dialog with Escape dismissal. |
| Platform regression in Chrome | Super Admin login and dashboard, Company/User/Subscription/Notification/Profile navigation, user details, Company route denial, and logout. |

The browser scripts reported zero uncaught exceptions and zero application console errors. Early test synchronization failures were corrected by waiting for role options and form fields before interacting. Visual review identified tight spacing in Company card bodies, which was corrected and rechecked in the production preview. No backend integration defect required a PHP change.

Verified that the disposable fixture tables were empty, removed the temporary credential file, and stopped the owned Vite, Laravel, browser-debugging and MariaDB listeners. The stopped test directory contains local verification artifacts outside the repository. The development database, backend source, migrations, dependency files and existing development processes were preserved. Nothing was staged, committed, or pushed.

Firefox, Safari, and a full accessibility audit were outside this browser run. Postman Desktop interaction remains an earlier manual check. Phase 05 final integration and Git checkpoint work were not started.
