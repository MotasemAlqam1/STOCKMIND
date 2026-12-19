# STOCKMIND Super Admin API

Phase 06 exposes 32 endpoints under `/api/platform`. Platform controllers use Form Requests for validation and API Resources for explicit serialization. Mutation services own company transitions, account availability, subscription and payment rules, notification delivery, and password changes. The schema and database-backed Sanctum session flow are shared with the existing application.

## Authentication

Send `Accept: application/json`. A React client first requests `GET /sanctum/csrf-cookie`, then sends `POST /login` with the account credentials and uses the existing `GET /api/auth/me` and `POST /logout` endpoints. Enable Axios credentials and XSRF support, or forward the URL-decoded `XSRF-TOKEN` cookie in the `X-XSRF-TOKEN` header for writes. Supply a configured SPA `Origin` or `Referer` and keep the session cookie jar enabled.

For local browser requests, use `http://localhost:5173` for Vite and `http://localhost:8000` for Laravel. Keep the host spelling consistent. Login sends `{email,password}`. The login and current-user responses include `data.role`. The SPA must require `super_admin` before opening the platform area and call the current-user endpoint again on reload. Invalid credentials return `422` with an `email` error. Logout returns `200` and ends the session.

Every platform route runs `auth:sanctum`, `user.active`, `role:super_admin`, and a named platform permission. Platform IDs are scalar inputs resolved after authorization through platform queries. Tenant binding and subscription middleware remain on tenant routes. Company transitions and account availability also use resource authorization. The new `platform.profile.manage` permission authorizes only the current platform user's profile.

## Endpoints

Paths below are relative to `/api/platform`.

| Method | Path | Controller | Permission |
| --- | --- | --- | --- |
| GET | `/dashboard` | `DashboardController@index` | `platform.dashboard.view` |
| GET | `/companies` | `CompanyController@index` | `platform.companies.view` |
| GET | `/companies/{company}` | `CompanyController@show` | `platform.companies.view` |
| PATCH | `/companies/{company}/approve` | `CompanyController@approve` | `platform.companies.approve` |
| PATCH | `/companies/{company}/reject` | `CompanyController@reject` | `platform.companies.reject` |
| PATCH | `/companies/{company}/suspend` | `CompanyController@suspend` | `platform.companies.suspend` |
| PATCH | `/companies/{company}/reactivate` | `CompanyController@reactivate` | `platform.companies.reactivate` |
| GET | `/users` | `UserController@index` | `platform.users.view` |
| GET | `/users/{user}` | `UserController@show` | `platform.users.view` |
| PATCH | `/users/{user}/activate` | `UserController@activate` | `platform.users.manage` |
| PATCH | `/users/{user}/deactivate` | `UserController@deactivate` | `platform.users.manage` |
| GET | `/plans` | `PlanController@index` | `platform.plans.view` |
| POST | `/plans` | `PlanController@store` | `platform.plans.manage` |
| GET | `/plans/{plan}` | `PlanController@show` | `platform.plans.view` |
| PUT | `/plans/{plan}` | `PlanController@update` | `platform.plans.manage` |
| PATCH | `/plans/{plan}/activate` | `PlanController@activate` | `platform.plans.manage` |
| PATCH | `/plans/{plan}/deactivate` | `PlanController@deactivate` | `platform.plans.manage` |
| GET | `/subscriptions` | `SubscriptionController@index` | `platform.subscriptions.view` |
| POST | `/subscriptions` | `SubscriptionController@store` | `platform.subscriptions.manage` |
| GET | `/subscriptions/{subscription}` | `SubscriptionController@show` | `platform.subscriptions.view` |
| POST | `/subscriptions/{subscription}/activate` | `SubscriptionController@activate` | `platform.subscriptions.manage` |
| POST | `/subscriptions/{subscription}/cancel` | `SubscriptionController@cancel` | `platform.subscriptions.manage` |
| POST | `/subscriptions/{subscription}/renew` | `SubscriptionController@renew` | `platform.subscriptions.manage` |
| GET | `/payments` | `PaymentController@index` | `platform.payments.view` |
| GET | `/payments/{payment}` | `PaymentController@show` | `platform.payments.view` |
| GET | `/notifications` | `NotificationController@index` | `platform.notifications.view` |
| GET | `/notifications/unread-count` | `NotificationController@unreadCount` | `platform.notifications.view` |
| PATCH | `/notifications/read-all` | `NotificationController@readAll` | `platform.notifications.view` |
| PATCH | `/notifications/{notification}/read` | `NotificationController@read` | `platform.notifications.view` |
| GET | `/profile` | `ProfileController@show` | `platform.profile.manage` |
| PATCH | `/profile` | `ProfileController@update` | `platform.profile.manage` |
| PATCH | `/profile/password` | `ProfileController@password` | `platform.profile.manage` |

## Requests, pagination, and errors

Send a JSON object for writes. Actions with no documented fields accept an empty body or `{}`. Unsupported input fields return validation errors. Lists default to `per_page=15`, `page=1`, `sort=created_at`, and `direction=desc`. Supported directions are `asc` and `desc`. Maximum page size is 100. The record ID breaks sort ties. Date filters are inclusive `YYYY-MM-DD` dates interpreted in the application's timezone. Serialized timestamps use UTC ISO 8601. List `links` values are URLs or null, and pagination `meta` includes `current_page`, `last_page`, `per_page`, and `total`.

| List | Filters | Sort fields |
| --- | --- | --- |
| Companies | `search` matches name, email, or phone. `status`, `plan_id`, `subscription_status`, `from`, `to`. Dates filter registration. Plan and subscription status match the same historical or current subscription row. | `id`, `name`, `created_at`, `status` |
| Users | `search` matches name, email, or phone. `company_id`, `role`, `is_active=0\|1`. | `id`, `name`, `email`, `created_at`, `is_active` |
| Plans | `search` matches name. `currency`, `is_active=0\|1`. | `id`, `name`, `monthly_price`, `created_at`, `is_active` |
| Subscriptions | `search` matches company name or email. `company_id`, `plan_id`, stored `status`, `billing_cycle`, `activation_method`, `from`, `to`. Dates filter expiration. | `id`, `created_at`, `expires_at`, `status`, `price` |
| Payments | `company_id`, `subscription_id`, `provider`, `status`, `currency`, `from`, `to`. Dates filter record creation. | `id`, `created_at`, `paid_at`, `amount`, `status` |
| Notifications | `read=0\|1`, `type`. | `id`, `created_at` |

### Example paginated response

```json
{
  "data": [],
  "links": {"first": "/api/platform/plans?page=1", "prev": null, "next": null, "last": "/api/platform/plans?page=1"},
  "meta": {"current_page": 1, "last_page": 1, "per_page": 15, "total": 0}
}
```

Single reads and updates return `{"data": {...}}`. Creations return `201`. Notification read actions and password changes return an empty `204`. Validation returns Laravel's `{"message":"...","errors":{"field":["..."]}}` shape. Business conflicts return `{"message":"...","code":"..."}`.

| Code | Client behavior |
| --- | --- |
| 401 | Show login, clear authenticated UI state, and reload current user after login. |
| 403 | Disable the forbidden action and show a permission message. Role and permission middleware may return `role_denied` or `permission_denied`. |
| 404 | Show a missing-resource state for `resource_not_found`. Notification ownership is intentionally concealed. |
| 405 | Treat the method as unsupported. Plans and payments have no deletion route. |
| 409 | Show the message and refresh the affected record before allowing a retry. |
| 419 | Request `GET /sanctum/csrf-cookie` and then check `GET /api/auth/me`. Return to login if the session is gone. If the session is valid, refresh the affected resource and let the operator explicitly retry sensitive writes. |
| 422 | Render `errors` beside fields and preserve non-sensitive input. |
| 429 | Observe `Retry-After` before allowing another attempt. CORS exposes this header to the configured SPA origin. |

## Dashboard

`GET /dashboard?from=2026-07-01&to=2026-12-31` overrides the chart period. The default covers the current calendar month through today and five prior months. Either end can be supplied using the default rule for the other end. A range may span at most 24 calendar months. Missing calendar buckets are returned as zeros. The chart range affects time series, while the headline counts and recent lists use current or all-time data.

| Data key | Contents |
| --- | --- |
| `range` | Inclusive `from`, `to`, and `timezone` |
| `companies` | `total`, `pending`, `active`, `rejected`, `suspended` |
| `users` | Company `total`, `active`, `inactive`, `administrators`, `employees`, and separate `platform_administrators` |
| `plans` | `total`, `active`, `inactive` |
| `subscriptions` | `total`, valid `active`, `pending`, `expired`, `cancelled`, and `expiring_within_30_days` |
| `payments` | `total`, `successful`, `pending`, `failed`, `refunded`, and `by_currency` |
| `charts` | `company_registrations` contains monthly counts. `company_status` and `subscription_status` are stored status counts. `subscriptions_by_plan` contains plan IDs, names, and counts. `monthly_collections` contains month, currency, gross, refunded, and net. |
| `recent` | Up to five each in `companies`, `pending_companies`, `payments`, and `upcoming_expirations` |

A valid active subscription has a usable snapshot, no cancellation, and `starts_at <= now < expires_at`. Companies with overlapping active windows contribute zero healthy subscriptions to the active and upcoming counts. Company operational eligibility also requires active company status. The expired headline includes stored expired records and elapsed uncancelled active records. The subscription status chart groups stored statuses as written.

Collected totals include paid, partially refunded, and refunded records with `paid_at`. Gross is the original collected amount, refunded is the recorded refund amount, and net is gross minus refunded. Pending, failed, and cancelled rows contribute zero. Grouping uses the payment currency and original paid month, since the schema lacks a separate refund date. Currency rows use decimal strings, for example `{"currency":"USD","gross":"39.15","refunded":"0.00","net":"39.15"}`. The monthly chart pads USD, JOD, and currencies seen in the range. Collected payment totals represent cash recorded through this system.

## Companies and users

Company detail adds `details` beside `data` with the administrators, their pagination metadata, employee/warehouse/part counts, the current qualifying subscription, counts of all subscriptions by stored status, and payment totals by currency. Use `administrators_page` for subsequent 15-record administrator pages.

- Approve moves `pending → active`. The actor and approval timestamp are server-controlled. The operation leaves subscription history intact.
- Reject moves `pending → rejected` and requires `{"reason":"Registration documents were incomplete."}`.
- Suspend moves `active → suspended`. An optional `reason` is delivered to company administrators in their notification. The schema has no dedicated suspension reason column. Reactivate moves `suspended → active`. Operational access still requires a qualifying subscription.
- All other transitions, including repeated approval, return `company_transition_invalid`.
- User activation and deactivation use an empty body and act only on company accounts. An actual availability change revokes the user's database sessions and rotates the tenant remember token. Both actions preserve ownership and role. Activating an inactive employee uses the same locked, purchased-snapshot capacity check as the Company API. That transition requires an active company and a valid current subscription. It returns 409 with `company_inactive`, `subscription_inactive`, `employee_limit_unavailable`, or `employee_limit_reached` when the corresponding condition fails. Repeated activation of an active employee remains idempotent, and Company Admin account activation retains the existing policy. See the [Company Admin API](company-admin-api.md#database-interactions-and-authorization-order).

## Plans, subscriptions, and payments

### Example plan create or update request

```json
{
  "name": "Warehouse Standard",
  "description": "A standard warehouse plan",
  "monthly_price": "39.15",
  "annual_price": "391.50",
  "currency": "USD",
  "warehouse_limit": 5,
  "employee_limit": 20,
  "part_limit": null,
  "has_forecasting": true,
  "has_ai_chatbot": false
}
```

Name, monthly price, and currency are required. Currency is USD or JOD. Send monetary values as strings with up to ten whole digits and two fractional digits. Limits accept positive integers up to 4,294,967,295 or `null` for unlimited. Annual price may be null. Availability changes via the activate/deactivate endpoints. Catalog edits and deactivation preserve existing purchased snapshots and payment amounts.

State values for filters and badges come from the API. Company status is `pending`, `active`, `rejected`, or `suspended`. Subscription stored status is `pending`, `active`, `expired`, or `cancelled`, and activation method is `manual`, `stripe`, or null for legacy records. Payment status is `pending`, `paid`, `failed`, `cancelled`, `partially_refunded`, or `refunded`. Payment provider is `manual` or `stripe`.

Create a pending manual subscription with `{"company_id":123,"plan_id":10,"billing_cycle":"monthly"}`. The company must be active, the plan must be available, and annual billing requires an annual price. Price, currency, and snapshot are copied from the plan by the server. Each company can have only one pending subscription through this workflow. Stored and effective status are both returned. Effective values can include `scheduled`, `expired`, or `invalid` for a stored active row. An active entitlement still depends on company status.

Activate with `{"payment_confirmed":true}` only after confirming the manual collection. Paid plans create a manual paid record at the trusted snapshot price. A single, matching unpaid manual record may be completed in place. Zero-price plans create no paid record. Only explicitly manual records can use this path. A missing activation method returns `subscription_activation_invalid`, and any linked payment event or conflicting Stripe/payment history returns `subscription_payment_conflict`. The service locks the company and relevant records, checks current or scheduled overlap, validates the stored pricing snapshot, and writes the payment and notifications in the same transaction. Monthly and annual expiration dates clamp to the last valid day of the target month or year.

Phase 07 identified one local legacy demo record, Orbit subscription ID `4` for company ID `7`, linked to unpaid manual payment ID `4`. The approved correction set only `activation_method` from null to `manual` after checking the pending state, matching snapshot and payment, and absence of gateway evidence. Company approval and manual payment confirmation are still required. The demo seeder sets the method when creating new fixtures and preserves existing rows.

Cancellation accepts eligible pending or active subscriptions, records `cancelled_at`, and preserves payment history. The renewal request is `{"plan_id":10,"billing_cycle":"annual"}`. It requires an expired source and creates a new pending subscription at current plan pricing. The original snapshot stays intact. A separate activation with manual confirmation is required.

Subscription conflict codes are `company_inactive`, `subscription_pending_exists`, `subscription_activation_invalid`, `subscription_overlap`, `subscription_snapshot_invalid`, `subscription_payment_conflict`, `subscription_cancellation_invalid`, and `subscription_renewal_invalid`. Payments expose amount, provider, status, refund amount, timestamps, and safe related summaries. The Phase 06 API provides payment reads and the confirmed manual subscription workflow.

## Notifications and profile

Notifications are scoped to the current platform user and a null company owner. Company registration notifies active Super Admins. Company and subscription events notify company administrators. Account availability events address the affected user. The list returns `read` and `read_at`, and the unread-count endpoint returns `{"data":{"count":0}}` when empty. Read operations are idempotent and return `204` with no body. Replace the unread count from the server after marking a notification or marking all as read.

Profile updates accept `name` and `phone` only. The password endpoint accepts `current_password`, `password`, and `password_confirmation`. The new password requires at least 12 characters, at most 72 bytes, and no null bytes. Whitespace and special characters are preserved. A maximum of five attempts per minute applies. On success other database sessions are removed, the current session ID and CSRF token rotate, and the user stays signed in. Refresh `/sanctum/csrf-cookie` if the SPA needs a fresh CSRF cookie before a subsequent write. Avatar upload, email changes, and password reset are deferred.

Deploy with `SESSION_DRIVER=database` and a shared, migrated session table accessible to each application instance. Super Admin password changes revoke prior sessions by deleting that account's rows from the configured session connection and table. File, cookie, Redis, and other session drivers lack this database revocation behavior. The [isolated HTTP session check](../backend/scripts/stockmind-company-session-check.cjs) signs in twice as the same Super Admin and verifies that the initiating session can still open the Platform profile while the second session receives `401`.

## Postman and Newman

### Postman Desktop

1. Use **Import** to load `backend/postman/STOCKMIND_Auth.postman_collection.json`, `STOCKMIND_Local.postman_environment.json`, `STOCKMIND_Platform.postman_collection.json`, and `STOCKMIND_Platform_Local.postman_environment.json`.
2. For a full run, start Laravel on `127.0.0.1:18081` with `APP_ENV=local`, `APP_URL=http://127.0.0.1:18081`, database sessions, and verified test-only `DB_*` settings. Confirm the actual database before sending writes. Use a migrated, isolated schema with the disposable seed data. Prepare two disposable Super Admin accounts and the Orbit demo account. For read-only exploration, initialize CSRF, sign in, and send individual GET requests.
3. In **Environments**, select **STOCKMIND Local Auth** for the auth collection. Set `base_url` to `http://127.0.0.1:18081` and `frontend_url` to `http://localhost:5173`. Enter disposable `admin_email`, `admin_password`, and Orbit `demo_password` as local values. Set `allow_mutations=true` only after verifying the isolated database. The collection gates its writes on both the loopback URL and that opt-in.
4. Clear the cookies for the isolated server, leave the cookie jar enabled, and select **Run collection** → **Run manually** with one iteration and no data file. Run all Auth requests in order. Inspect the first failed request before continuing if setup stops.
5. Select **STOCKMIND Platform Isolated Local** for the platform collection. Use the same URLs and set local values for `admin_email`, `admin_password`, `secondary_admin_email`, `secondary_admin_password`, `tenant_password`, and a distinct `new_admin_password`. Enable `allow_mutations=true` only for this isolated environment.
6. Clear the isolated cookies again and run all platform folders in order. The run changes the primary disposable password. Before a repeat run, prepare fresh disposable accounts or update the local credentials to match the current test accounts. Leave all exported credential values empty.

[The Newman runner](../backend/scripts/stockmind-platform-newman.cjs) automates both collections. Point the Laravel `DB_*` settings at an empty, migrated loopback MariaDB schema named `stockmind_phase06_test_<12 hex digits>` or an existing Phase 05 test schema on a dedicated port above 3306. Set `NEWMAN_MODULE` if Newman is installed outside the project. From `backend`, run `node scripts/stockmind-platform-newman.cjs`, or append `--auth-only` to run just the Auth collection. The runner verifies the resolved database and empty fixture tables, seeds disposable accounts, starts a temporary Laravel server, supplies credentials in memory, and removes its fixture rows after stopping the server. Laravel tests use `php artisan test` with SQLite memory by default and also accept an isolated MariaDB test schema from the Phase 05 harness.

In React, render loading and empty states separately, render the server's field errors, keep pagination/filter state in the URL, and reset to page one when filters change. Confirm company transitions, user availability changes, plan deactivation, subscription cancellation, and manual payment collection before sending them. Display each currency independently and format the decimal strings for presentation. Concurrent request contention has not been load-tested. Future writers must follow the same company-first subscription lock order, and database session deletion assumes the configured session connection is available.
