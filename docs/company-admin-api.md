# STOCKMIND Company Admin API

Phase 02 registers **32 Company routes and one shared tenant password endpoint**. The authorization registry contains 46 permissions and the implementation uses the existing schema. Company routes are explicit in [stockmind-company-api.php](../backend/routes/stockmind-company-api.php). The shared password action is declared in [stockmind-auth-api.php](../backend/routes/stockmind-auth-api.php).

In the v1.3.0 candidate, the four company roles also have a shared `GET /api/company/workspace-access` endpoint. The notifications routes listed below also apply to operational employees with effective `company.notifications.view` and a current active company and subscription. They return only permitted notifications for the tenant recipient. The table describes the Company Admin behavior. [Workspace access contract](employee-workspaces-phase-02-contract.md#workspace-access-api)

## Authentication and access groups

Send `Accept: application/json` and use a cookie jar. For writes, send the decoded `XSRF-TOKEN` cookie as the `X-XSRF-TOKEN` header and use `Content-Type: application/json` for JSON bodies. Include an `Origin` or `Referer` recognized by Sanctum. The local React origin is `http://localhost:5173`. Read the current XSRF cookie after login or password rotation.

| Group | Middleware and authorization |
| --- | --- |
| **O** Operational | `auth:sanctum`, `user.active`, `role:company_admin`, `tenant.session`, `tenant`, `password.changed`, `company.active`, `subscription.active`, and the listed permission. Resource authorization follows binding or a scoped service lookup. |
| **A** Account | The same stack through `password.changed`, then the listed permission and ownership checks. Available during company or subscription restrictions. |
| **S** Account status | The same stack through `tenant` and the own-company policy. Available during a forced password change. |
| **T** Shared tenant password | `auth:sanctum`, `user.active`, the four tenant roles, `tenant.session`, and `throttle:tenant-password`. The action requires the current web session and CSRF. |

[Bootstrap middleware configuration](../backend/bootstrap/app.php) places account, role, session, tenant, password, company, subscription, and permission checks ahead of implicit binding. Laravel applies first-party session and CSRF middleware to stateful requests. The password throttles run after authentication. Account billing and notifications use RBAC checks independently of the operational Gate. Billing applies the own-company policy. Notifications require both tenant and recipient. Profile resources use the persisted actor.

## Password and session lifecycle

Creation and administrative reset set `must_change_password`. Login, current-user lookup, shared password change, logout, and the Company Admin status endpoint support that state. Other Company operations return `403 password_change_required`. Employee reset and shared password writes each have a five-per-minute limit per acting account.

`PasswordChangeService::change` verifies the current password from the locked actor, updates via the existing hashed cast, clears the flag, revokes database sessions, and rotates the current session ID and CSRF token. It preserves the current authenticated session. The existing Platform password endpoint retains its URL, policy and throttle and delegates to the shared service.

`TenantSessionCredentials` pins a server-side HMAC of the account ID and credential state verified at login. The login row lock also serializes Laravel's optional rehash with an administrative reset. Employee reset and tenant availability changes rotate the remember token and revoke sessions. The persisted fingerprint comparison denies a stale session even if an in-flight request restores its database row. Pre-rollout tenant sessions sign in again. Database sessions should use the application's database connection so revocation participates in the transaction.

## Endpoint and permission matrix

Controller classes are under `App\Http\Controllers\Api\Company` except shared `Api\AuthController`. Service classes are in `App\Services\Company` except `App\Services\AuthService` and shared password/RBAC helpers. Request class shorthand and payload/response codes are defined immediately below. `R` means the normal group errors listed under [Errors](#errors), and a row's extra statuses apply to its input or resource. Every GET has no request body. “Empty” means the query and body are empty unless the row lists URL parameters.

| # | Method and full URI | Controller method | Service method | Form Request and input | Permission | Group | Success | Ownership and extra errors |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | GET `/api/company/dashboard` | `DashboardController@index` | `DashboardService::data` | Q empty | `company.dashboard.view` | O | 200 Dashboard | Tenant aggregates and own notifications. R. |
| 2 | GET `/api/company/employees` | `EmployeeController@index` | `EmployeeService::paginate` | Q Employees query | `company.employees.view` | O | 200 paginated Employee | Tenant employee roles only, `UserPolicy::viewAny`. R. |
| 3 | POST `/api/company/employees` | `EmployeeController@store` | `EmployeeService::create` | M Create employee | `company.employees.manage` | O | 201 Employee | Tenant derived, `UserPolicy::createEmployee`. R, 409 capacity, 422 duplicate/invalid. |
| 4 | GET `/api/company/employees/{employee}` | `EmployeeController@show` | `EmployeeService::find` | Q id | `company.employees.view` | O | 200 Employee | Tenant employee and `UserPolicy::view`. R, 404. |
| 5 | PATCH `/api/company/employees/{employee}` | `EmployeeController@update` | `EmployeeService::update` | M id and Edit employee | `company.employees.manage` | O | 200 Employee | Tenant employee and `UserPolicy::update`. R, 404, 422 duplicate/invalid. |
| 6 | PATCH `/api/company/employees/{employee}/role` | `EmployeeController@updateRole` | `EmployeeService::changeRole` | M id and Role | `company.employees.manage` | O | 200 Employee | Tenant employee and `UserPolicy::changeRole`. R, 404, 422. |
| 7 | PATCH `/api/company/employees/{employee}/activate` | `EmployeeController@activate` | `EmployeeService::setActive(true)` | M id, empty body | `company.employees.manage` | O | 200 Employee | Tenant employee and `UserPolicy::update`. R, 404, 409 capacity. |
| 8 | PATCH `/api/company/employees/{employee}/deactivate` | `EmployeeController@deactivate` | `EmployeeService::setActive(false)` | M id, empty body | `company.employees.manage` | O | 200 Employee | Tenant employee and `UserPolicy::update`. R, 404. |
| 9 | PATCH `/api/company/employees/{employee}/password` | `EmployeeController@resetPassword` | `EmployeeService::resetPassword` | M id and Temporary password | `company.employees.manage` | O + `throttle:tenant-employee-password` | 204 | Tenant employee and `UserPolicy::update`. R, 404, 409 inactive, 429. |
| 10 | GET `/api/company/roles` | `RoleController@index` | Controller reads enum and registry | Q empty | `company.employees.view` | O | 200 Roles | Three fixed tenant employee roles. R. |
| 11 | GET `/api/company/permissions` | `PermissionController@index` | `EmployeePermissionService::catalog` | Q empty | `company.permissions.manage` | O | 200 Registry | Registry company keys only, with actor authority and tenant entitlement metadata. R. |
| 12 | GET `/api/company/employees/{employee}/permissions` | `PermissionController@show` | `EmployeePermissionService::show` | Q id | `company.permissions.manage` | O | 200 Permissions | Tenant employee; inspect with `UserPolicy::viewEmployeePermissions` which supports inactive targets. R, 404. |
| 13 | PUT `/api/company/employees/{employee}/permissions` | `PermissionController@update` | `EmployeePermissionService::upsert` → shared `PermissionService` | M id and Overrides | `company.permissions.manage` | O | 200 Permissions | Tenant employee and `UserPolicy::managePermissions` for active targets, per-key actor checks. R, 404, 403 override authority, 409 inactive. |
| 14 | DELETE `/api/company/employees/{employee}/permissions/{permission}` | `PermissionController@destroy` | `EmployeePermissionService::reset` → shared `PermissionService` | M id and Permission key, empty body | `company.permissions.manage` | O | 204 | Same employee and per-key checks as upsert. Removal is idempotent. R, 404, 403 override authority, 409 inactive, 422 unknown key. |
| 15 | GET `/api/company/warehouses/options` | `WarehouseAssignmentController@options` | `WarehouseAssignmentService::options` | Q Warehouse options query | `company.warehouses.view` | O | 200 paginated Warehouse option | Active tenant warehouses via access service and `WarehousePolicy::viewAny`. R. |
| 16 | GET `/api/company/employees/{employee}/warehouses` | `WarehouseAssignmentController@show` | `WarehouseAssignmentService::show` | Q id | `company.employees.view` and `company.warehouses.view` | O | 200 Assignments | Tenant employee and `UserPolicy::view`, tenant pivots and warehouses. R, 404. |
| 17 | PUT `/api/company/employees/{employee}/warehouses` | `WarehouseAssignmentController@update` | `WarehouseAssignmentService::replace` | M id and Warehouse IDs | `company.employees.manage` and `company.warehouses.view` | O | 200 Assignments | Tenant employee and `UserPolicy::update`. Scoped candidate IDs with access check for additions. R, 404, 409 inactive warehouse, 422 duplicate/invalid. |
| 18 | GET `/api/company/settings` | `SettingsController@show` | `SettingsService::show` | Q empty | `company.settings.manage` | O | 200 Settings | Own company, `CompanyPolicy::view`. R. |
| 19 | PATCH `/api/company/settings` | `SettingsController@update` | `SettingsService::update` | M Edit settings | `company.settings.manage` | O | 200 Settings | Own company, `CompanyPolicy::update`. R. |
| 20 | GET `/api/company/subscription` | `SubscriptionController@current` | `BillingService::currentSubscription` | Q empty | `company.subscription.view` | A | 200 Current subscription | Own company and its current subscription, or null. R. |
| 21 | GET `/api/company/subscriptions` | `SubscriptionController@index` | `BillingService::subscriptions` | Q Subscriptions query | `company.subscription.view` | A | 200 paginated Subscription | Subscriptions under own authorized company. R. |
| 22 | GET `/api/company/subscriptions/{subscription}` | `SubscriptionController@show` | `BillingService::subscription` | Q id | `company.subscription.view` | A | 200 Subscription | Bound tenant row and explicit owner check. R, 404. |
| 23 | GET `/api/company/plan-usage` | `SubscriptionController@usage` | `PlanUsageService::data` | Q empty | `company.subscription.view` | A | 200 Usage | Own company aggregates and purchased limits if available. R. |
| 24 | GET `/api/company/payments` | `PaymentController@index` | `BillingService::payments` | Q Payments query | `company.subscription.view` | A | 200 paginated Payment | Payments under own company. Optional subscription filter resolves within tenant. R, 404 for missing/foreign filter ID. |
| 25 | GET `/api/company/payments/{payment}` | `PaymentController@show` | `BillingService::payment` | Q id | `company.subscription.view` | A | 200 Payment | Bound tenant row and explicit owner check. R, 404. |
| 26 | GET `/api/company/notifications` | `NotificationController@index` | `NotificationInboxService::paginate` | Q Notifications query | `company.notifications.view` | A | 200 paginated Notification | Tenant and authenticated recipient, even within the same company. R. |
| 27 | GET `/api/company/notifications/unread-count` | `NotificationController@unreadCount` | `NotificationInboxService::unreadCount` | Q empty | `company.notifications.view` | A | 200 Count | Tenant and authenticated recipient. R. |
| 28 | PATCH `/api/company/notifications/{notification}/read` | `NotificationController@read` | `NotificationInboxService::markRead` | M id, empty body | `company.notifications.view` | A | 204 | Tenant and authenticated recipient scoped before write. R, 404. |
| 29 | PATCH `/api/company/notifications/read-all` | `NotificationController@readAll` | `NotificationInboxService::markAllRead` | M empty | `company.notifications.view` | A | 204 | Update unread rows belonging to the authenticated recipient in this tenant. R. |
| 30 | GET `/api/company/profile` | `ProfileController@show` | Controller serializes the persisted actor | Q empty | Self | A | 200 Profile | Persisted actor, no target ID. R. |
| 31 | PATCH `/api/company/profile` | `ProfileController@update` | Controller via `AccountWrite::run` | M Edit profile | Self | A | 200 Profile | Persisted actor, no target ID. R. |
| 32 | GET `/api/company/account-status` | `AccountStatusController@show` | `AccountStatusService::data` | Q empty | Self and Company Admin role | S | 200 Status | Actor and own authorized company with narrow summary. R. |
| 33 | PATCH `/api/auth/password` | `AuthController@password` | Shared `PasswordChangeService::change` | P Change password | Self and tenant role | T | 204 | Persisted web-session actor. R, 422 wrong current password or format, 429. |

## Form Requests and inputs

**Q** is `CompanyQuery` and uses only the query string for validation. **M** is `CompanyMutation` with route-specific rules and a strict JSON object for writes. **P** is `Auth\ChangePasswordRequest`, which uses shared password validation conventions. Make query allowlists independent of body allowlists. Reject unsupported keys including nested keys, repeated array forms for scalar fields, and known but disallowed ownership fields with `422`. Parameter-free actions accept a missing body or `{}`. List endpoints reject GET bodies. Use positive numeric route IDs or `404` for a malformed path. For `{permission}` allow dotted registry keys and validate the route value as a registered company permission, up to 100 characters. Don't add that route value to the body allowlist.

| Query contract | Allowlist and rules |
| --- | --- |
| Shared pagination | `page` integer 1–1,000,000, default 1. `per_page` integer 1–100, default 15. `direction` `asc` or `desc`, default `desc`. Sort defaults to `created_at`. Break ties by ID in the same direction. |
| Employees query | `search` string up to 100, literal case handling according to DB collation across name, email, and phone within one grouped predicate. `role` one of the three employee roles. `is_active=0` or `1`. Sort `id`, `name`, `email`, `created_at`, `is_active`. |
| Warehouse options query | `search` string up to 100 across warehouse name and code. Sort `name` or `id`, defaults to name ascending. For selection across pages, load the employee's complete current assignment set separately. |
| Subscriptions query | `status` stored `SubscriptionStatus`; `billing_cycle` monthly/annual; optional `from` and `to` on `expires_at`. Sort `id`, `created_at`, `expires_at`, `status`. |
| Payments query | `subscription_id` positive integer, owned lookup before filtering; `provider` manual/stripe; `status` pending, paid, failed, cancelled, partially_refunded, or refunded; `currency` uppercase three-letter code; optional `from`/`to` on `created_at`. Sort `id`, `created_at`, `paid_at`, `status`. |
| Notifications query | `read=0` or `1` and `type` non-empty string up to 100. Sort `id` or `created_at`. |
| Dates | Inclusive `YYYY-MM-DD` in the Laravel app timezone (UTC in source). `to` must be on or after `from` when both supplied. Serialize timestamps as UTC ISO 8601. |

| Body contract | Fields and validation |
| --- | --- |
| Create employee | Required `name` non-blank string up to 255, `email` valid up to 255, `role` as below, and Temporary password fields. Optional nullable `phone` string up to 255. Normalize email by trimming and lowercasing, unique globally. Set active, tenant, and forced-change flag in the service. |
| Edit employee | At least one of `name` and `email` (same rules, uniqueness ignores only the scoped employee ID), or nullable `phone`. |
| Role | Required `role` in `warehouse_manager`, `warehouse_employee`, `purchasing_officer`. The existing enum includes two privileged roles, so a generic enum rule alone is insufficient. |
| Temporary password | Required `password` and `password_confirmation`, confirmed string, at least 12 characters for password and at most 72 bytes with no NUL for both. Exclude from trim and logging. Reset uses the same fields as create. |
| Overrides | Required `overrides` JSON array of 1–31 entries, each with exactly `permission` (known company key) and `effect` (`grant` or `revoke`). Reject duplicate keys. Upsert every supplied effect atomically; omitted keys stay as recorded. Use DELETE to restore automatic role evaluation. A registered but unauthorized key yields `403`. |
| Warehouse IDs | Present `warehouse_ids` JSON list of positive integer IDs, including `[]`. Normalize before duplicate detection and reject duplicates. Resolve every ID against the current tenant. Use bounded query chunks if needed and maintain sorted lock order. |
| Edit settings | At least one of `name`, `email`, `phone`, `address`. Name and phone are non-blank strings up to 255. Company email is normalized and valid up to 255. Address is nullable string up to 255. |
| Edit profile | At least one of non-blank `name` up to 255 or nullable `phone` string up to 255. |
| Change password | Required `current_password` string with byte/NUL checks, and Temporary password fields. New password must differ from current. Verify current password against the locked persisted credentials. |

## Responses

| Label | Resource or JSON under `data` |
| --- | --- |
| Dashboard | `employees: {active, inactive, by_role}`, with `by_role` keyed by the three role values and counts per status. `warehouse_count`, `part_count`, `current_subscription`, `usage`, and `recent_notifications` (latest five by created time and ID). |
| Employee | `EmployeeResource` with `id, name, email, phone, role, is_active, must_change_password, created_at, updated_at`. |
| Roles | Array of three `{key, default_permissions}` objects. Values come from registry. |
| Registry | Array of `{key, non_delegable, assignable_to_roles, actor_has_permission, feature, feature_available}`. Feature fields are null when not applicable. Keys are raw identifiers for UI localization. |
| Permissions | `EmployeePermissionsResource` with `employee_id, role, is_active, role_defaults, role_ceiling, overrides, effective_permissions`. Each override carries `permission, effect, currently_applies`. Effective RBAC is empty for inactive users, and mapped feature availability remains in Registry. Unknown stored keys are excluded. |
| Warehouse option | `WarehouseOptionResource` with `id, name, code, is_active`. |
| Assignments | `{employee_id, warehouses: [WarehouseOption, …]}` where the array includes retained inactive assignments and is ordered by ID. |
| Settings | `CompanySettingsResource` with `id, name, email, phone, address, currency`. Currency is read-only. |
| Current subscription | `CompanySubscriptionResource` or `null`. Select only the qualifying current subscription irrespective of company suspension. |
| Subscription | `CompanySubscriptionResource` with `id, plan_id, price, currency, billing_cycle, status, effective_status, activation_method, starts_at, expires_at, cancelled_at, created_at, plan_snapshot`. Allowlist snapshot `name, monthly_price, annual_price, currency, warehouse_limit, employee_limit, part_limit, has_forecasting, has_ai_chatbot`. Preserve decimal strings and correctly typed flags and limits. Unknown malformed values are omitted, never converted to unlimited. Serialize unknown stored status, zero date, or malformed legacy date safely using `invalid` or null. |
| Usage | `{subscription_id, employees, warehouses, parts}`. Each category has `{used, limit_state, limit, available, over_limit}`. `limit_state` is `finite`, `unlimited`, or `unknown`. `over_limit` is null when unknown and false when unlimited. Without a current subscription, keep factual counts and report unknown limits. |
| Payment | `CompanyPaymentResource` with `id, subscription_id, amount, refunded_amount, currency, provider, status, paid_at, created_at`. Exact decimal strings, with no cross-currency totals. |
| Notification | Reuse `NotificationResource` with `id, type, title, message, read, read_at, created_at` and scalar allowlisted event data. Restrict data to safe event fields derived from existing tenant events. Never expose raw event payload, recipient ID, or deduplication key. |
| Count | `{count: integer}`. |
| Profile | Existing `UserResource` for the current actor. Only name and phone may change. |
| Status | `{company_status, subscription_state, operations_allowed, reason_code, must_change_password, subscription}`. Subscription is null or `{starts_at, expires_at}` for the selected status row. Omit billing, contacts, platform notes, and rejection reason. |

Use the existing `data`, `links`, and `meta` pagination envelope. Keep recent lists bounded. Since Milestone 03 Phase 02, Dashboard `warehouse_count` and `part_count`, embedded `usage`, and `/api/company/plan-usage` all count active tenant warehouses and parts. Inactive records are excluded. The JSON keys and employee count rules are preserved. Warehouse writes use this same active-warehouse definition with the qualifying purchased snapshot. See the [Warehouse API capacity contract](warehouse-api.md#lifecycle-capacity-and-conflict-responses).

Status evaluates with a single clock. A valid current row wins over historical and pending rows. If current selection fails, use overlapping current candidates (`overlapping`) or a malformed current candidate (`invalid`) before looking at other records. If there are no current candidates, prefer the nearest scheduled active row, then the newest uncancelled pending row, then the latest ended or invalid row by created time and ID. A cancelled row or cancellation timestamp gives `cancelled`, an elapsed valid active window or explicit expired status gives `expired`, and an unrecognizable window gives `invalid`. An empty history gives `none`. For platform-compatible per-row `effective_status`, use `pending`, `active`, `expired`, `cancelled`, `scheduled` or `invalid`. Rows in overlapping current windows are `invalid` and the status summary explains the overlap. `reason_code` is null when access is allowed, otherwise `password_change_required`, `company_inactive`, or `subscription_inactive` in that priority order. Status values inform UI only, and every O route enforces the server checks independently.

### Example requests and responses

Employee creation with sample-only credentials.

```http
POST /api/company/employees
Accept: application/json
Content-Type: application/json

{
  "name": "Disposable Employee",
  "email": "employee@example.test",
  "phone": null,
  "role": "warehouse_manager",
  "password": "<temporary-password>",
  "password_confirmation": "<temporary-password>"
}
```

```json
{
  "data": {
    "id": 42,
    "name": "Disposable Employee",
    "email": "employee@example.test",
    "phone": null,
    "role": "warehouse_manager",
    "is_active": true,
    "must_change_password": true,
    "created_at": "2026-12-07T09:00:00.000Z",
    "updated_at": "2026-12-07T09:00:00.000Z"
  }
}
```

The following bodies go to the override, assignment, and shared password endpoints, respectively.

```json
{"overrides":[{"permission":"company.inventory.adjust","effect":"revoke"},{"permission":"company.reports.view","effect":"grant"}]}
```

```json
{"warehouse_ids":[8,12]}
```

```json
{"current_password":"<temporary-password>","password":"<new-password>","password_confirmation":"<new-password>"}
```

Example account status for an eligible admin in a suspended company with current purchased dates.

```json
{
  "data": {
    "company_status": "suspended",
    "subscription_state": "active",
    "operations_allowed": false,
    "reason_code": "company_inactive",
    "must_change_password": false,
    "subscription": {"starts_at":"2026-12-01T10:00:00.000Z","expires_at":"2027-01-01T10:00:00.000Z"}
  }
}
```

Example plan usage and exact currency payment resource.

```json
{
  "data": {
    "subscription_id": 7,
    "employees": {"used":4,"limit_state":"finite","limit":5,"available":1,"over_limit":false},
    "warehouses": {"used":0,"limit_state":"unlimited","limit":null,"available":null,"over_limit":false},
    "parts": {"used":0,"limit_state":"finite","limit":1000,"available":1000,"over_limit":false}
  }
}
```

```json
{
  "data": {
    "id": 14,
    "subscription_id": 7,
    "amount": "29.15",
    "refunded_amount": "0.00",
    "currency": "USD",
    "provider": "manual",
    "status": "paid",
    "paid_at": "2026-12-01T10:00:00.000Z",
    "created_at": "2026-12-01T10:00:00.000Z"
  }
}
```

## Errors

| HTTP | Envelope and expected cases |
| --- | --- |
| 401 | Existing JSON authentication failure. Expired or revoked tenant session, including mismatched credential fingerprint, also returns 401. Middleware that already emits `unauthenticated` retains it. |
| 403 | Existing stable codes `role_denied`, `permission_denied`, `company_inactive`, `subscription_inactive` and, for mapped operations, `feature_unavailable`. Ineligible account and policy rejection keep the framework's safe message. `password_change_required` directs the user to password change. No per-key explanation should identify protected actors or tenants. |
| 404 | Company routes return `{"message":"Resource not found.","code":"resource_not_found"}` uniformly for invalid or absent bound paths, foreign resources, and protected employee IDs or notifications of another recipient. |
| 409 | Use existing `Conflict` JSON `{message,code}`. Both APIs use `employee_limit_reached` at finite capacity and `employee_limit_unavailable` for unverified purchased employee allowance on seat-increasing writes. Company operations also use `employee_inactive` for inactive override/reset targets and `warehouse_inactive` for a newly added inactive warehouse. Lifecycle failures detected during Company operations use the corresponding 403 access code. Platform employee reactivation uses 409 `company_inactive` or `subscription_inactive` when company or subscription eligibility fails. |
| 419 | Existing CSRF failure. Reinitialize CSRF, verify `/api/auth/me`, and submit only on explicit operator retry. |
| 422 | Laravel validation envelope `{message,errors}` with per-field arrays. Covers invalid keys and values, password confirmation/current mismatch, global email collisions, and invalid sort and pagination. Catch only the unique email constraint when converting SQL errors. |
| 429 | Password rate limit response with `Retry-After`. Five per minute per authenticated account for self change, and five per minute per acting admin for employee resets. Use independent rate limit buckets. |

Example conflict.

```json
{"message":"The purchased employee limit has been reached.","code":"employee_limit_reached"}
```

Example empty paginated employee result.

```json
{
  "data": [],
  "links": {
    "first": "/api/company/employees?page=1",
    "last": "/api/company/employees?page=1",
    "prev": null,
    "next": null
  },
  "meta": {"current_page":1,"last_page":1,"per_page":15,"total":0}
}
```

## Database interactions and authorization order

The approved shared capacity service covers Company employee creation and reactivation and the existing `PATCH /api/platform/users/{user}/activate` when the target is an inactive employee. It counts active users in the three employee roles and uses the qualifying purchased snapshot. Explicit null is unlimited. Unknown capacity blocks usage increases. Platform routes and unrelated account transitions retain their existing contracts.

1. For employee resources, use scalar `{employee}` and lookup with `User::query()->forTenant()` plus the fixed employee roles before calling `UserPolicy`. For subscription and payment details, use implicit binding on tenant-aware models and explicitly compare the scoped row to the authorized company. Notifications require both predicates, so use a scalar and explicit recipient-scoped lookup. Use tenant scope before search and group every `OR`. Prefer explicit resource serializers over returning model instances.
2. For company mutations that need to serialize against lifecycle changes, first lock the tenant company and then relevant actor/target users in ascending ID order. Recheck actor eligibility, route and resource authority, and operational state under the company lock before side effects. Follow platform lifecycle and subscription locking. Read the current subscription and needed employee rows from current committed state after waiting, using current locking reads when an earlier consistent snapshot may exist under MariaDB repeatable read. Prefer an indexed locking read of matching employee IDs and count those IDs if the limit is finite. Keep the helper responsible for the query and count and use a bounded deadlock retry. Count every active employee role irrespective of assignment, current temporary password, or override state. An idempotent no-op skips capacity evaluation. `PlatformUserService::setActive` takes the company lock before the user lock and rechecks tenant and policy. Its existing activation route calls `EmployeeCapacity::requireSeat` for inactive employee targets. All writes that increase active employee usage must participate.
3. For overrides, keep the current locked actor/target ordering and reuse the per-key checks and effect replacement in `PermissionService`. Add a batch path and reset path that run inside one transaction, take the same locks once, and validate the whole request against persisted actor authority and role ceiling. The override uniqueness key is `(company_id,user_id,permission)`. Role changes use the same account locks before pruning incompatible overrides, so role changes, batch edits, and reset cannot interleave. Reset deletes only the scoped pivot row.
4. For assignment replacement, take the company and employee locks and sorted warehouse locks, then validate tenant/filter rules for the complete set. Keep existing assignments that remain selected, delete scoped removed pivots, and insert scoped additions with the actor ID. Assert the complete replacement within one transaction. Use `WarehouseAccessService` for new active warehouse access checks. Compare authenticated account IDs for self-only operations and guard against cross-tenant writes even if the payload is manipulated.
5. Mark read with a recipient- and company-scoped `whereNull('read_at')` update, preserving the first read timestamp. Fetch and authorize a single notification with both scopes before updating so a foreign or absent ID gives 404. Read-all never touches another inbox. Existing notification delivery stays in the platform/auth workflows.

### GET walkthrough

`GET /api/company/employees/42` enters the API routes file, then the explicit Company employee show route. Sanctum opens the stateful session, and O middleware checks the persisted identity, role, session fingerprint, tenant, password state, company, subscription, and `company.employees.view`. The numeric route constraint and `CompanyQuery` reject invalid path or unsupported input. `EmployeeController::show` asks `EmployeeService::find` to resolve the scalar through `User::forTenant()` and the employee-role restriction. Eloquent issues the ID/tenant/role predicate against `users`. A miss yields the uniform 404. On a hit, `UserPolicy::view` rechecks the actor and resource. `EmployeeResource` serializes the safe employee fields and Laravel returns `200 {"data": ...}`.

### Employee creation POST walkthrough

`POST /api/company/employees` enters the same route file and the O write group, with stateful cookies, CSRF, and `company.employees.manage`. `CompanyMutation` checks the JSON shape, field allowlist, password confirmation, three allowed roles, and email format/uniqueness. `EmployeeController::store` passes validated fields to `EmployeeService::create`. `OperationalWrite::run` locks the tenant company and actor, verifies current credentials and operational eligibility, and locks the qualifying subscription. The service checks `UserPolicy::createEmployee` and calls `EmployeeCapacity::requireSeat` to read the purchased snapshot and count indexed active employee IDs in the transaction. It saves a `User` with explicit tenant/role/status/flag and the model hashes the submitted password. MariaDB enforces the global unique email and company FK. Commit before returning the employee resource as 201. A capacity or validation conflict leaves no new user. A cross-company email creation race still yields one insertion and a safe field error for the loser.

## Manual Postman example

Prepare a migrated, verified disposable database with an active Company Admin and a valid purchased subscription. Use **No Auth**, enable the cookie jar, and use consistent hostnames. Set a configured stateful `Origin`, `Accept: application/json`, and the current decoded XSRF header on writes.

| Step | Request | Check |
| --- | --- | --- |
| 1 | `GET /sanctum/csrf-cookie` | 204 and XSRF cookie |
| 2 | `POST /login` with `{"email":"{{company_admin_email}}","password":"{{company_admin_password}}"}` | 200 and session cookie. Use the updated XSRF cookie. |
| 3 | `GET /api/auth/me` | 200 with the Company Admin role |
| 4 | `GET /api/company/account-status` | 200 with operations allowed |
| 5 | `GET /api/company/dashboard` | 200 with tenant aggregates |
| 6 | `POST /api/company/employees` with the employee creation body above and a unique fixture email | 201 with a new employee ID and the password-change flag |
| 7 | `GET /api/company/employees/{employee}` | 200 with the created employee |
| 8 | `GET /api/company/plan-usage`. If step 6 filled the final seat, retry with a different unique email. | Usage increased once. The extra creation returns `409 employee_limit_reached`. |
| 9 | `POST /logout`, then `GET /api/auth/me` | 200, then 401 |

## Verification and limitations

From `backend`, run `php artisan route:list --path=api/company -v` and `php artisan route:list --path=api/auth -v`. Run `php artisan test --compact` only after confirming the resolved environment is testing and the SQLite database is `:memory:` or the connection targets an authorized disposable database. Company feature tests exercise stateful cookies, database sessions, enforced CSRF, credential rotation, and replay of a restored stale session row. Unit tests cover strict snapshot limit parsing.

Phase 03 verified the Company collection and Auth and Platform regressions with Newman, all six Company contention scenarios on isolated MariaDB, and separate-process session replay. Postman Desktop interaction remains an owner walkthrough. See the [verification evidence](milestone-02-phase-03-verification.md) and [Postman Desktop guide](company-admin-postman-guide.md).

Warehouse CRUD, billing mutations, employee operational screens, and React integration remain outside this phase. An absent or invalid snapshot limit is unknown and prevents seat increases.
