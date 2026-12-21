# STOCKMIND authorization

The v1.3.0 candidate uses fixed roles, 46 explicit permissions and the existing Sanctum SPA session across all five React workspaces. `platform.profile.manage` is part of the existing [Super Admin API](super-admin-api.md). Authorization evaluates the current database account. A platform account must be active and have no company. Each tenant account must be active, have a known tenant role, and belong to an existing company.

## Roles and permission ceilings

[The registry](../backend/config/permissions.php) lists every permission, its role defaults, employee ceilings, and feature mappings. All employee roles share the following default permissions in the `company.` namespace.

- `dashboard.view`, `warehouses.view`, `categories.view`, `parts.view`, `inventory.view`, and `notifications.view`.

All suffixes in the employee rows also use the `company.` namespace.

| Role | Defaults | Ceiling and delegation |
| --- | --- | --- |
| `super_admin` | All 15 `platform.*` permissions | No overrides. Platform company and user administration, plans, subscriptions, payments, notifications, and the current user's profile. |
| `company_admin` | All 31 `company.*` permissions | No overrides for the administrator. May manage the permitted overrides of its own employees. |
| `warehouse_manager` | Shared defaults plus `warehouses.manage`, `inventory.receive`, `inventory.issue`, `inventory.transfer`, `inventory.adjust`, `purchase_orders.view`, `shipments.view`, `shipments.receive`, `shipments.confirm`, and `reports.view` | Defaults plus `forecasting.view` and `ai.use`. |
| `warehouse_employee` | Shared defaults plus `inventory.receive`, `inventory.issue`, `shipments.view`, and `shipments.receive` | Defaults plus `reports.view`. |
| `purchasing_officer` | Shared defaults plus `suppliers.view`, `suppliers.manage`, `purchase_orders.view`, `purchase_orders.create`, `shipments.view`, and `forecasting.view` | Defaults plus `purchase_orders.manage` and `reports.view`. |

An employee override may grant or revoke a permission inside that employee's ceiling. All platform permissions and `company.employees.view`, `company.employees.manage`, `company.permissions.manage`, `company.categories.manage`, `company.parts.manage`, `company.purchase_orders.approve`, `company.subscription.view`, `company.subscription.manage`, and `company.settings.manage` are non-delegable. Purchase-order management and approval are distinct permissions.

`PermissionService` computes role defaults plus valid grants minus revocations. An explicit update replaces the previous effect for the same employee and permission. Grants only count while the recorded issuer remains an active Company Admin of the same company with the requested permission. A valid revocation continues to suppress the default if the issuer later loses eligibility. Unknown and out-of-ceiling records have no effect. Missing or unknown required permissions fail closed. There are no wildcard grants or persistent permission caches.

Use `grant($actor, $employee, $permission)` and `revoke($actor, $employee, $permission)` for writes. The actor must be an eligible Company Admin in the same operational company, have permission-management access, and effectively hold the permission. Both account rows are locked in ascending ID order while the service rechecks authority and writes the unique override. Keep override and future role-management writes in services and use a consistent locking order.

## Tenant isolation and binding

Tenant identity comes from the authenticated account's current database `company_id`. `ResolveTenant` enters an application-scoped `TenantContext` and clears it in a `finally` block. Headers, query strings, and payload company IDs have no role in tenant resolution.

For tenant services, apply the ownership predicate before fetching or updating data.

```php
$warehouse = Warehouse::query()->forTenant()->findOrFail($warehouseId);
```

Group any `orWhere` conditions inside a closure so they remain inside the tenant predicate. The tenant concern applies the same ownership predicate to implicit route models, including scoped child bindings. No-context tenant lookups fail with HTTP 404. Use `TenantContext::runFor($trustedActor, $callback)` for explicit tenant jobs, and run operational policies inside the callback. Create records with an ownership ID from the context or a trusted scoped parent. Assign ownership explicitly and keep `company_id`, roles, status, and approval fields out of request-derived mass assignment. Composite foreign keys also reject inconsistent tenant relationships.

For platform routes, use scalar route IDs and explicit platform queries after the required platform permission passes. For example, a future company-approval handler can load `Company::query()->findOrFail($companyId)` after the route's platform checks, then call `Gate::authorize('approve', $company)`. The future service must validate the transition and protect its write transaction. Ordinary Eloquent queries remain available to authentication, seeders, and platform services.

## Middleware and route groups

| Alias | Middleware | Check |
| --- | --- | --- |
| `user.active` | `EnsureUserIsActive` | Active account with a valid role and company association. |
| `role` | `EnsureUserHasRole` | At least one listed role. |
| `tenant` | `ResolveTenant` | Establishes the tenant for the downstream request. |
| `company.active` | `EnsureCompanyIsActive` | Current company status is `active`. |
| `subscription.active` | `EnsureSubscriptionIsActive` | Exactly one qualifying active subscription for the tenant. |
| `permission` | `EnsureUserHasPermission` | Every listed permission and any mapped plan entitlement. |
| `warehouse.access` | `EnsureWarehouseAccess` | Validates bound warehouse, floor, and shelf resources and their access constraints. |

### Platform pattern for Phase 06

```php
['auth:sanctum', 'user.active', 'role:super_admin', 'permission:platform.companies.approve']
```

### Operational tenant pattern

```php
[
    'auth:sanctum', 'user.active', 'tenant.session', 'tenant', 'password.changed', 'company.active',
    'subscription.active', 'permission:company.warehouses.view', 'warehouse.access',
]
```

Sanctum session middleware and authentication run first. Active-account, role, tenant, company, subscription, and permission checks run before implicit binding where present. Warehouse checks run after binding and before Laravel's `can` middleware. Place model-level policies after the lookups and use a separate operation-specific permission for each action.

Current-user lookup uses `auth:sanctum` and `user.active` and checks the credential fingerprint for tenant sessions. The Company account-status route also requires the Company Admin role, a tenant context, and the own-company policy. It serves pending, rejected, suspended, and unsubscribed accounts and remains accessible during a forced password change. Other Company account routes require `password.changed` and the relevant permissions and ownership checks. Company Admin billing uses account-level RBAC. Notifications are tenant- and recipient-scoped and require `company.notifications.view`. Company Admin retains ordinary account-level notifications. Employees also need an active company and subscription and receive the employee-safe notification projection. Inventory intelligence notifications remain Company Admin-only with current forecasting access. See the [Company Admin API](company-admin-api.md#authentication-and-access-groups).

The workspace snapshot at `GET /api/company/workspace-access` is a private, non-cacheable read for the current tenant actor. It reports operations eligibility, effective permissions, plan entitlements and readable warehouse scope. It remains available during a required password change and reports the restriction. Employee accounts receive no administrative subscription summary. The restricted draft worksheet at `GET /api/company/shipments/{shipment}/worksheet` applies tenant, subscription, effective shipment view and receive permissions, and warehouse scope. [Workspace snapshot contract](employee-workspaces-phase-02-contract.md#workspace-access-api) · [Restricted worksheet](shipments-api.md#restricted-worksheet) · [Five-role acceptance](employee-workspaces-phase-06-acceptance.md)

## Operations, entitlements, and policies

`CompanyAccess` reads the company status from the database. A subscription qualifies when it belongs to that company, has active status, has a usable snapshot, has no cancellation timestamp, and satisfies `starts_at <= now < expires_at`. Missing dates, expired or future windows, and overlapping qualifying active subscriptions deny access. Feature checks use strict Boolean `has_forecasting` and `has_ai_chatbot` values from the subscription's snapshot. Changes to the live plan do not change an existing subscription's entitlements.

`PermissionService::hasPermission` checks RBAC. For operational service authorization, use `allowsOperation` or the corresponding permission-named Gate. Company abilities also check current company status, subscription, and any required feature. Use `CompanyPolicy` for platform status actions, tenant settings, and the narrower renewal ability. Apply an explicit list of safe settings fields after authorizing a settings update. `UserPolicy` limits tenant role and permission management to same-company employees and protects privileged accounts. Changes to employee roles may select only one of the existing employee roles. There is no global Super Admin Gate override.

`WarehouseAccessService` limits eligible Company Admins to their own active warehouses and eligible employees to active assigned warehouses. For warehouse listings, check the relevant view permission and use `accessibleWarehousesQuery`. Use `WarehousePolicy::canOperate` for permission and resource checks together. `authorizeResource` reloads a shelf or floor and its ancestors by trusted tenant-scoped relationships, checks active flags, and can verify an expected warehouse and floor. For warehouse operations in services, use `authorizeOperation` with a server-selected permission and a tenant-scoped resource, including when the resource ID comes from the request body. For transfers, call `authorizeTransfer` with both scoped resources. It checks the transfer ability and both endpoints. Prefer `scopeBindings()` with `{warehouse}/{warehouseFloor}/{shelf}` for nested warehouse routes. The middleware also verifies the conventional parent chain when bindings are unscoped.

The [Warehouse metadata API](warehouse-api.md#authentication-and-authorization) uses the explicit `warehouse.access:metadata` mode on its bound hierarchy routes. It verifies nested parent IDs before checking assignment. Company Admin can recover its inactive locations. Assigned Warehouse Managers with effective manage permission can maintain children in active warehouses. Other permitted employees receive active assigned hierarchy reads. Existing active-only callers of `warehouse.access` retain their original behavior.

The [Catalog and Supplier API](catalog-supplier-api.md#authentication-and-authorization) uses the same tenant operational gates. Category and part reads are company-level. Employee readers receive only active categories and parts whose categories are active. Category and part writes require Company Admin and the existing non-delegable management keys. Supplier routes require Company Admin or Purchasing Officer and the corresponding supplier permission. Supplier-part routes also require `company.parts.view` for reads and writes, and the service checks the exact same-tenant pair. Warehouse-specific routes continue to enforce their separate assignment checks.

## API responses and boundaries

| Status | Behavior |
| --- | --- |
| 401 | Authentication is required. |
| 403 | A role, permission, company status, subscription, feature, or warehouse assignment prevents the action. Relevant middleware includes stable codes such as `role_denied`, `permission_denied`, `company_inactive`, `subscription_inactive`, and `feature_unavailable`. |
| 404 | A tenant model is missing, belongs to another tenant, has a mismatched parent, or lacks required tenant context. |
| 419, 422, 429 | Existing authentication responses for CSRF failure, validation or credential failure, and rate limiting. |

Each tenant write handler must invoke its policy or authorization service, keep lookups tenant-scoped, and recheck invariants inside its mutation transaction where concurrent changes matter. Warehouse access and operation-specific permissions are separate checks. The authorization tests use SQLite memory by default and can run against a verified isolated loopback MariaDB test schema. PHPUnit fixtures roll back, and the Newman collections verify real CSRF, database sessions, and cookies.
