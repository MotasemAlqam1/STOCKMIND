# STOCKMIND Milestone 02 — Business rules

The owner approved the Phase 01 business rules and planning defaults on December 7, 2026. The [API contract](company-admin-api-plan.md) defines the routes and payloads. The [implementation plan](milestone-02-implementation-plan.md) records the repository baseline and implementation order.

## Owner-approved scope

| Decision | Milestone 02 rule |
| --- | --- |
| Database and authentication | Reuse the existing schema, Sanctum stateful cookies, database sessions, CSRF protection, and fixed-role hybrid RBAC. |
| Company API | Use `/api/company` separately from `/api/platform`. Derive tenant ownership from the persisted authenticated user. |
| Employees | Company Admin manages the three employee roles in its own company. Deactivate accounts and retain their identity and historical references. |
| Warehouses | An employee may have multiple assignments to existing warehouses. Warehouse, floor, shelf, and inventory workflows remain deferred. |
| Subscription | Enforce purchased employee capacity across the Company and Platform APIs through one shared rule. Company billing is read-only. |
| React | Reuse the platform visual system with a company sidebar. Support English LTR, Arabic RTL, both themes, and responsive layouts. |
| Verification | Verify real cookie sessions and CSRF in Postman Desktop and Newman, real API integration in the browser, and contention in isolated MariaDB. |

## Account and company lifecycle

`AccountAccess` requires a persisted active account, a recognized role, and the correct company association. A Super Admin has no company. Other roles need an existing company. Account eligibility is independent of company approval and subscription. Registration creates a pending company and an active Company Admin account. The platform approves or rejects pending companies, suspends active companies, and reactivates suspended companies. Approval alone does not create an active subscription.

| Situation | Eligible Company Admin access | Company operations |
| --- | --- | --- |
| Pending, rejected, or suspended company | Own status, profile, password, notifications, and billing reads, subject to the temporary-password gate | Denied with `403 company_inactive` |
| Active company with a healthy current subscription | Account functions and operational dashboard | Allowed subject to role, permission, and resource checks |
| Active company with no qualifying current subscription | Same account functions, with the status page explaining the subscription state | Denied with `403 subscription_inactive` |
| User disabled, unrecognized role, or missing required company | Existing login and active-account checks deny or end the session | Denied |
| Eligible tenant user with `must_change_password` | Login, `/api/auth/me`, shared password change, logout, and the Company Admin's narrow status endpoint | Denied with `403 password_change_required` |
| Employee who has completed the password change | Existing current-user data, shared password change, logout, and the React account-status screen | Company Admin routes denied by role, employee operational screens deferred |

A current subscription is the sole stored `active` row covering `starts_at <= now < expires_at`, with no cancellation, a non-zero start date, and a usable object-shaped snapshot. Overlapping current windows, missing or invalid dates or snapshot, pending activation, future schedules, expiration, and cancellation do not qualify. Company `rejected` and `suspended` are company states, while the stored subscription enum is `pending`, `active`, `expired`, or `cancelled`. The platform subscription writer also rejects activation when a current or scheduled active subscription would conflict. Account status exposes an explicit operational boolean and reason, using fresh server data. Billing can still show a valid current subscription window when the company itself is suspended.

## Fixed roles and permission matrix

| Role | Responsibility | Company Admin API |
| --- | --- | --- |
| `super_admin` | Platform governance, company status, subscription lifecycle, and platform user management | Tenant routes denied. Continues to use platform routes and platform profile password flow. |
| `company_admin` | Administer the company's employees, settings, assignments, and own account. Read company billing. | All allowed Company Admin endpoints under their documented conditions. |
| `warehouse_manager` | Future warehouse supervision and inventory operations | Shared tenant password change and current user only. |
| `warehouse_employee` | Future warehouse inventory operations | Shared tenant password change and current user only. |
| `purchasing_officer` | Future supplier and purchasing operations | Shared tenant password change and current user only. |

The [registry](../backend/config/permissions.php) defines 46 permissions, with 15 platform and 31 company keys. All five roles are fixed. Company Admin and Super Admin use role defaults without custom overrides. The six common employee defaults are `company.dashboard.view`, `company.warehouses.view`, `company.categories.view`, `company.parts.view`, `company.inventory.view`, and `company.notifications.view`.

| Employee role | Additional defaults under `company.` | Ceiling additions beyond defaults |
| --- | --- | --- |
| Warehouse manager | `warehouses.manage`, `inventory.receive`, `inventory.issue`, `inventory.transfer`, `inventory.adjust`, `purchase_orders.view`, `shipments.view`, `shipments.receive`, `shipments.confirm`, `reports.view` | `forecasting.view`, `ai.use` |
| Warehouse employee | `inventory.receive`, `inventory.issue`, `shipments.view`, `shipments.receive` | `reports.view` |
| Purchasing officer | `suppliers.view`, `suppliers.manage`, `purchase_orders.view`, `purchase_orders.create`, `shipments.view`, `forecasting.view` | `purchase_orders.manage`, `reports.view` |

| Module | Existing permission |
| --- | --- |
| Dashboard | `company.dashboard.view` |
| Roles, employee list and detail | `company.employees.view` |
| Employee writes and assignment replacement | `company.employees.manage` |
| Warehouse options and assignment reads | `company.warehouses.view`. Employee assignment reads also require `company.employees.view`. Replacement also requires `company.warehouses.view`. |
| Registry and employee overrides | `company.permissions.manage` |
| Settings | `company.settings.manage` |
| Subscription, plan usage, and payments | `company.subscription.view` |
| Own notifications | `company.notifications.view` |
| Own status, personal profile, and shared password | Account eligibility, route role, and self-ownership. No new permission keys. |

All platform keys and `company.employees.view`, `company.employees.manage`, `company.permissions.manage`, `company.categories.manage`, `company.parts.manage`, `company.purchase_orders.approve`, `company.subscription.view`, `company.subscription.manage`, and `company.settings.manage` are non-delegable. `company.warehouses.manage` already belongs to the Warehouse Manager ceiling. Employee assignment replacement therefore uses the non-delegable employee management capability and warehouse visibility, with an explicit Company Admin role check. There are no dedicated billing-payment, role-catalog, status, personal-profile, password, or assignment keys. Existing permissions and self-service checks cover the planned actions.

`PermissionService` evaluates defaults plus valid grants minus revocations. Both effects must be inside the current target ceiling, registered and delegable. A grant also needs a currently eligible same-company Company Admin issuer with the underlying authority. A valid revocation continues to suppress the permission if the original issuer becomes ineligible. `company.forecasting.view` and `company.ai.use` require strict snapshot flags `has_forecasting` and `has_ai_chatbot` for operational use. Display RBAC and entitlement separately. Preserve the existing write rule that the actor must hold the RBAC permission. An override never bypasses the purchased feature, company/subscription access, or warehouse assignment.

## Employee management and capacity

- List, search, view, and change only users in the tenant with one of the three employee roles. Scope lookup by tenant and employee roles before policy checks. Privileged, missing, and foreign employees return the same safe `404`. Explicitly validate create and role-change input against the three permitted roles.
- Create an active employee with a temporary password and a normalized, globally unique email. Allow editing name, email, and nullable phone. When email changes, clear any previous email verification timestamp. Source privileges and ownership from trusted data. Keep status, role changes, and passwords on dedicated actions.
- Deactivate without deleting the account, override records, or assignments. Revoke database sessions and invalidate the prior remember token. Repeated activate/deactivate requests return the current employee without repeating side effects. Repeating activation for an already active employee does not consume a seat.
- Reactivation requires an eligible acting admin, an in-scope employee, operational company eligibility, and available capacity. Preserve any pending password-change requirement and require a fresh login. Additional inactive employees remain visible while the company can operate.
- A role change atomically removes overrides incompatible with either the old or the destination role's delegable ceiling. Keep compatible effects and issuers. This prevents dormant, formerly out-of-ceiling records from gaining effect through promotion. Existing warehouse assignments apply to all three employee roles, so retain them. The role change confirmation shows that the destination role changes role defaults and may discard incompatible overrides.
- Override reads support inactive employee inspection. Show stored effects and role defaults, with current effective permissions empty while inactive. The existing write service requires an active target. Override upsert and reset return `409 employee_inactive` for an inactive in-scope target, after validating actor access.
- Count active users in those three roles, across the company. Company Admin and inactive employees do not consume capacity. Use the qualifying purchased snapshot's `employee_limit`. Explicit JSON null means unlimited. A missing or malformed limit is unknown and blocks capacity-increasing writes with `409 employee_limit_unavailable`. A finite limit uses the same positive unsigned range as platform plan validation. At or over that limit, create and inactive-to-active transitions return `409 employee_limit_reached`. Keep existing accounts active when a subscription with a lower allowance takes effect. Allow seat-neutral actions and deactivation.
- Lock the company row first, just as platform company and subscription writers do. Re-read eligibility, current subscription, and usage in the active transaction using current reads. Serialize every writer that can increase usage. Preserve global email uniqueness at the database, including across different company locks. A duplicate email returns a generic `422` field error.
- For dashboard and usage, count all stored tenant warehouse rows and all stored tenant part rows, including inactive rows, as planning indicators for warehouse and part capacity. This measures configured records. Future creation milestones own enforcement. Counts are zero when there are no records. For finite limits, available capacity is `max(0, limit - used)` and an `over_limit` flag is true strictly above the limit. Unlimited and unknown capacities use a null availability with distinct states.

The owner approved shared enforcement for employee creation and reactivation by either Company Admin or Super Admin. Phase 02 will integrate the [platform user service](../backend/app/Services/Platform/PlatformUserService.php) with the same capacity check and company-first transaction locking used by the Company API. A seat-increasing write requires an active company, a qualifying subscription, and available capacity. Recheck these conditions under the company lock to coordinate with subscription and employee state changes. A repeated activation of an already-active employee leaves usage unchanged and skips the capacity check. The platform retains its existing URLs, policies, Company Admin account activation, and employee deactivation. On platform employee reactivation, company or subscription ineligibility returns `409 company_inactive` or `409 subscription_inactive`. Regression coverage will exercise employee activation through both APIs, including contention for the last seat.

## Temporary passwords and sessions

1. The acting Company Admin submits a temporary password and confirmation on employee creation or reset. Use `password` and `password_confirmation` with existing trimming exceptions and validation. Require at least 12 characters, at most 72 bytes, and no NUL. Use the User model's hashed cast. Handle temporary password delivery privately outside the application. The application never returns the submitted secret.
2. With the temporary password, an eligible employee can establish a Sanctum session through existing login independently of company status. The existing `UserResource` signals `must_change_password`. A shared server-side gate reloads the persisted account before allowing any operational tenant path. Company Admin account routes also require change first, with narrow account status as the only status exception.
3. The same tenant self-service endpoint serves a logged-in Company Admin's normal password change and an employee's first or later changes. Validate current password and confirmed, different new password, require the actual web session and CSRF, throttle per account, lock the persisted user, and recheck eligibility and current password. Clear `must_change_password`, invalidate old remember credentials and database sessions, regenerate the current session ID and CSRF token, and return `204`. The platform password endpoint keeps its Super Admin restriction and shares the password-change implementation.
4. Admin reset sets the flag, replaces the password and invalidates employee sessions and remember credentials atomically. Require an active target for reset, with `409 employee_inactive` otherwise. Reactivate an inactive employee first if a reset is needed. Never put password material in logs, audit context, notifications, or Postman exports.
5. Reuse `SessionRevocation`, and protect tenant session validity against a request that began before revocation and writes its old session back afterwards. Pin a server-only credential fingerprint at successful tenant login, derived with a keyed hash of the account ID, persisted password hash, and remember token. Seed it from the identity whose credentials were verified. Validate against the persisted user on protected tenant/session paths such as `/api/auth/me`. Refresh it only at login or successful self-change. Rotate the existing remember token to a fresh invalidating value on actual tenant user deactivation and reactivation, and on admin employee reset. This requires no new column. Tenant sessions without the fingerprint sign in again after rollout. Regression-test that a stale in-flight session cannot become valid after a reset or deactivate/reactivate cycle.

## Warehouse assignments

- All employee roles support zero, one, or several existing assignments. Company Admin can access its own active warehouses without an assignment. `WarehouseAccessService` currently checks the active company and subscription, warehouse availability, and the employee's assignment. Operational permission checks remain separate.
- Options return only active tenant warehouses. Assignment reads include retained inactive warehouse rows with their active flag. Existing inactive warehouse assignments can be retained or removed. New links may only use active warehouses. A deactivated employee may have future assignments staged, but access still requires an eligible active account.
- Full replacement uses `warehouse_ids`. An empty array removes every link. Reject duplicates after ID normalization. Report missing or foreign warehouse IDs as the same `404` and newly requested inactive warehouses as `409 warehouse_inactive`. Check all input and authorize the whole change before writing. Preserve unchanged links and their assignment actor. New links record the current actor from persisted auth.
- Serialize replacements on the employee row under the company lock, then lock sorted candidate warehouse rows and check activity. Concurrent replacements apply in commit order. The final set equals one complete submitted set. Inactive warehouses never grant effective access, even when retained. No floor, shelf, warehouse CRUD, or inventory routes are part of this workflow.

## Settings, billing, notifications, and dashboard

| Module | Planned rules |
| --- | --- |
| Company settings | Name, email, and phone are required when submitted and stored as strings. Address may be null. The company email is contact data and has no uniqueness constraint. Currency is read-only. Logo, identity, approval, status, and subscription fields are excluded from the write contract. |
| Personal profile | The current Company Admin can update name and nullable phone. Follow the current platform self-profile contract for read-only email and avatar. Password changes use the shared auth endpoint. |
| Billing | Read current and past subscriptions, purchased terms and effective dates, usage, and payment history for the current tenant. Show decimal strings with their own currencies. Use safe payable details and omit internal platform actor, gateway ID, raw failure, and event data. |
| Notifications | Account-level access for the eligible Company Admin's own rows, filtered by both company and recipient. Include existing company lifecycle and subscription notifications. Make read and read-all idempotent. No notification send API or cross-recipient inbox. |
| Dashboard | Report active/inactive employees, distribution by role, warehouse and part counts, current subscription, plan capacity, and up to five recent own notifications in a consistent API envelope. Empty employee roles still appear with zero counts. Return an empty notification list when appropriate. Use real aggregates and tenant filters. |

## Security and conflict boundaries

- `TenantContext` gets the company ID from the persisted authenticated account. Ignore tenant selector headers and reject unsupported company or privilege parameters. `forTenant()` is a local scope and must be used explicitly for service queries. Tenant-aware implicit binding already exists. Add the narrower employee-role and notification-recipient predicates to lookups before resource policy checks. Match absent and foreign resources with `404 resource_not_found`.
- Route RBAC, model policy or explicit ownership check, and tenant-scoped persistence each enforce their own boundary. React guards only control navigation. Existing composite foreign keys preserve same-tenant references and do not substitute for authorization.
- Recheck actor and target under locks for changes. Keep writes and associated revocation in the transaction when the session table uses the same DB connection. Verify the database session connection during integration. A permission- or role-change response is derived from committed records. Map stale eligibility, validation, and capacity to the documented API errors.
- General runtime snapshot shape remains compatible with [CompanyAccess](../backend/app/Services/CompanyAccess.php). Legacy snapshots may lack capacity keys because the baseline only checks object shape. Use unknown usage capacity and fail closed on corresponding growth. Any historical purchase-data repair requires separate owner authorization and verified purchase terms.
