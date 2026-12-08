# STOCKMIND Warehouse API

Milestone 03 Phase 02 implements warehouse, floor, and shelf metadata and lifecycle under `/api/company`. The existing database schema, tenant authorization, and Company Administration routes are reused. See the [approved business rules](milestone-03-business-rules.md#deactivation-dependency-matrix) and [full milestone plan](warehouse-catalog-api-plan.md).

## Authentication and authorization

Use the existing stateful Sanctum SPA cookie session. Initialize CSRF on the same first-party origin, keep the cookie jar, and send `X-XSRF-TOKEN` on mutations. Include `Accept: application/json`. Send `Content-Type: application/json` when sending a body.

The [operations route file](../backend/routes/stockmind-operations-api.php) is registered after the existing Company routes. The operational group uses `auth:sanctum`, `user.active`, the four tenant roles, `tenant.session`, `tenant`, `password.changed`, `company.active`, `subscription.active`, and the effective permission from the matrix. Binding runs after tenant and permission checks. Bound hierarchy routes then use `warehouse.access:metadata`. The existing active-only `warehouse.access` mode remains the default on its other callers.

| Group | Roles and warehouse scope |
| --- | --- |
| Readers | Company Admin can see its own warehouses, floors, and shelves in both states. Warehouse Manager, Warehouse Employee, and Purchasing Officer can read assigned active warehouses. A manager with effective manage permission may see inactive children within an assigned active warehouse. Other employee readers see active children under active ancestors. |
| Admin | Company Admin only. Root creation and activation/deactivation use this group, including recovery of an inactive warehouse. |
| Maintainers | Company Admin and Warehouse Manager with effective manage permission. Manager authority is scoped to assigned active warehouses. Company Admin can edit or deactivate existing children below inactive ancestors for recovery. Child creation and activation require active ancestors. |

The registry computes effective permissions from persisted roles, valid grants, and revocations. Super Admin is excluded. Ownership comes from the persisted user's tenant context. Implicit binding filters each resource by tenant, and metadata access explicitly checks warehouse → floor → shelf. A mismatched, missing, or foreign-tenant ID has the same safe 404. An otherwise valid same-tenant resource outside an employee's assigned active warehouse scope results in 403. Scope is applied before pagination. Existing Company Admin-only account and billing routes remain separate.

## Endpoints

**Q** is `CompanyQuery`. **M** is `WarehouseCatalogMutation` extending `StrictJsonRequest`. **Q empty** forbids a query or body. **M empty** accepts no body or `{}` without query parameters. All controller and resource classes are under the existing Company namespaces. The three services are under `App\Services\Company\Operations`.

| Method and full URI | Controller | Service or lookup | Permission | Group | Input | Success resource |
| --- | --- | --- | --- | --- | --- | --- |
| GET `/api/company/warehouses` | `WarehouseController@index` | `WarehouseService::paginate` | `company.warehouses.view` | Readers | Q list | 200 page `WarehouseResource` |
| POST `/api/company/warehouses` | `WarehouseController@store` | `WarehouseService::create` | `company.warehouses.manage` | Admin | M warehouse | 201 item `WarehouseResource` |
| GET `/api/company/warehouses/{warehouse}` | `WarehouseController@show` | Scoped route binding | `company.warehouses.view` | Readers | Q empty | 200 item `WarehouseResource` |
| PATCH `/api/company/warehouses/{warehouse}` | `WarehouseController@update` | `WarehouseService::update` | `company.warehouses.manage` | Maintainers | M warehouse | 200 item `WarehouseResource` |
| PATCH `/api/company/warehouses/{warehouse}/activate` | `WarehouseController@activate` | `WarehouseService::setActive(true)` | `company.warehouses.manage` | Admin | M empty | 200 item `WarehouseResource` |
| PATCH `/api/company/warehouses/{warehouse}/deactivate` | `WarehouseController@deactivate` | `WarehouseService::setActive(false)` | `company.warehouses.manage` | Admin | M empty | 200 item `WarehouseResource` |
| GET `/api/company/warehouses/{warehouse}/floors` | `WarehouseFloorController@index` | `WarehouseFloorService::paginate` | `company.warehouses.view` | Readers | Q list | 200 page `WarehouseFloorResource` |
| POST `/api/company/warehouses/{warehouse}/floors` | `WarehouseFloorController@store` | `WarehouseFloorService::create` | `company.warehouses.manage` | Maintainers | M floor | 201 item `WarehouseFloorResource` |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}` | `WarehouseFloorController@show` | Scoped route binding | `company.warehouses.view` | Readers | Q empty | 200 item `WarehouseFloorResource` |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}` | `WarehouseFloorController@update` | `WarehouseFloorService::update` | `company.warehouses.manage` | Maintainers | M floor | 200 item `WarehouseFloorResource` |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/activate` | `WarehouseFloorController@activate` | `WarehouseFloorService::setActive(true)` | `company.warehouses.manage` | Maintainers | M empty | 200 item `WarehouseFloorResource` |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/deactivate` | `WarehouseFloorController@deactivate` | `WarehouseFloorService::setActive(false)` | `company.warehouses.manage` | Maintainers | M empty | 200 item `WarehouseFloorResource` |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | `ShelfController@index` | `ShelfService::paginate` | `company.warehouses.view` | Readers | Q list | 200 page `ShelfResource` |
| POST `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | `ShelfController@store` | `ShelfService::create` | `company.warehouses.manage` | Maintainers | M shelf | 201 item `ShelfResource` |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | `ShelfController@show` | Scoped route binding | `company.warehouses.view` | Readers | Q empty | 200 item `ShelfResource` |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | `ShelfController@update` | `ShelfService::update` | `company.warehouses.manage` | Maintainers | M shelf | 200 item `ShelfResource` |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/activate` | `ShelfController@activate` | `ShelfService::setActive(true)` | `company.warehouses.manage` | Maintainers | M empty | 200 item `ShelfResource` |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/deactivate` | `ShelfController@deactivate` | `ShelfService::setActive(false)` | `company.warehouses.manage` | Maintainers | M empty | 200 item `ShelfResource` |

The existing `GET /api/company/warehouses/options` remains a Company Admin assignment picker with its original permission and active-only scope. The new warehouse identifiers are numeric, and the static route is registered first. There are no delete routes. Resource and pagination envelopes follow existing Laravel conventions.

## Inputs and responses

Lists accept `page` 1–1000000, `per_page` 1–100, `direction` of `asc` or `desc`, and `is_active=0|1`. The default page is 1 with 15 records. The default direction is ascending and ties use ID. Search is optional, trimmed by Laravel, and requires 2–100 characters if supplied. Bound literal search escapes wildcard characters. Employee scope also applies to filtered results, so an inactive-only filter yields no rows where employee policy permits active rows only.

| List | Filters and search | Sort keys and default |
| --- | --- | --- |
| Warehouses | Search name, code, and address | `id,name,code,created_at,is_active` (default `name`) |
| Floors | Search name. Exact signed `floor_number` filter | `id,floor_number,name,created_at,is_active` (default `floor_number`) |
| Shelves | Search code | `id,code,created_at,is_active` (default `code`) |

Mutation bodies accept only these fields. Create requires the listed required fields. Update accepts at least one field, retains omitted values, and accepts explicit null only for description.

| Input | Allowed fields |
| --- | --- |
| Warehouse | Required `name` and `address` up to 255 characters and `code` up to 64. Nullable `description` up to 5000. Code unique within the company across states. |
| Floor | Required `name` up to 255 characters and JSON integer `floor_number` from −32768 to 32767. Includes ground floor `0` and basements. Unique within the warehouse and company across states. |
| Shelf | Required `code` up to 64 characters, nullable `description` up to 5000. Code unique within the floor and company across states. |

Reject unknown fields, unsupported query parameters, JSON arrays as mutation bodies, and JSON strings for floor numbers. IDs and active flags are server-controlled. Floor and shelf parents are immutable. Existing MariaDB collation controls code uniqueness. A repeated state action returns the persisted representation in a valid context. Activation still requires active ancestors.

The single-record response is `{"data":{...}}`. All resources expose `id`, `is_active`, `created_at`, `updated_at`, and their metadata fields. Dates are UTC ISO 8601. Floors also return `warehouse_id`. Shelves return `warehouse_floor_id`. Paginated lists return `data`, `links`, and `meta` with `current_page,last_page,per_page,total`. Resources omit internal and tenant owner fields.

### Sample mutations

`POST /api/company/warehouses` with

~~~json
{"name":"Central warehouse","code":"CENTRAL","address":"Amman","description":null}
~~~

The response is 201 with

~~~json
{"data":{"id":9,"name":"Central warehouse","code":"CENTRAL","address":"Amman","description":null,"is_active":true,"created_at":"2026-12-08T09:30:00Z","updated_at":"2026-12-08T09:30:00Z"}}
~~~

`POST /api/company/warehouses/9/floors` with

~~~json
{"name":"Ground floor","floor_number":0}
~~~

This returns 201 with a Floor resource. `POST /api/company/warehouses/9/floors/4/shelves` with

~~~json
{"code":"A-01","description":"Left aisle"}
~~~

This returns 201 with a Shelf resource. `PATCH /api/company/warehouses/9/floors/4/shelves/21/deactivate` accepts `{}` and returns the updated Shelf resource with `is_active: false` on success.

## Lifecycle, capacity, and conflict responses

New locations are active. Floor creation and activation require an active warehouse. Shelf creation and activation require both ancestors to be active. Deactivate children explicitly before the parent. State changes preserve assignments, record IDs, and all historical references. Shelf and floor creation do not write inventory.

Capacity uses the authorized subscription's purchased `plan_snapshot`. Create and inactive → active each require an active warehouse seat. An already-active repeat consumes no seat. Explicit null is unlimited. Missing keys, wrong types, zero, or invalid integers return `warehouse_limit_unavailable` on an increase. Finite exhaustion returns `warehouse_limit_reached`. Existing above-limit records stay active until the tenant performs a permissible transition. A successful warehouse deactivation releases a seat. Floors and shelves have no effect on warehouse capacity.

`GET /api/company/dashboard` and `GET /api/company/plan-usage` preserve their JSON keys and now use active warehouse and active part counts. Displayed employee usage and employee enforcement keep their existing rules. Platform company detail keeps its administrative all-record totals. Part mutation capacity remains Phase 03 work.

| Deactivation target | Conflict checks in order |
| --- | --- |
| Warehouse | Active floor or descendant shelf, including a legacy active shelf under an inactive floor → positive inventory under a descendant shelf → open or legacy unknown PO targeting the warehouse → draft or unknown shipment through that PO even without allocation, or matching draft allocation to any descendant shelf. |
| Floor | Active shelf → positive stock on a descendant shelf → draft or unknown shipment allocation to a descendant shelf. The warehouse's unallocated receiving work does not pin a particular floor. |
| Shelf | Positive stock on the shelf → draft or unknown shipment allocation to the shelf. |

Open purchase orders are `draft`, `pending_approval`, `approved`, `ordered`, and `partially_received`. Terminal PO statuses `received`, `rejected`, and `cancelled` allow deactivation once other blockers are absent. Shipment `draft` blocks when relevant. Confirmed and cancelled shipments, zero inventory balances, completed movements, settings, and assignments remain attached without blocking by themselves. Unrecognized statuses are treated as unfinished. Stock, allocations, and order rows are read only.

| Status | Contract |
| --- | --- |
| 401 | Missing or stale persisted session. |
| 403 | Existing role/permission and lifecycle gates, including `role_denied`, `permission_denied`, `password_change_required`, `company_inactive`, and `subscription_inactive`. Assignment denial uses the existing warehouse access message. |
| 404 | `resource_not_found` for missing, foreign, or mismatched resource IDs. |
| 409 | `warehouse_limit_reached`, `warehouse_limit_unavailable`, `warehouse_code_taken`, `floor_number_taken`, `shelf_code_taken`, `warehouse_inactive`, `floor_inactive`, `location_has_active_children`, `location_has_stock`, `location_has_open_purchase_orders`, `location_has_draft_shipments`. |
| 419 | Invalid or missing stateful CSRF token. Refresh the session/CSRF and let the user resubmit. |
| 422 | Laravel validation `message` and field `errors`. |
| 429 | Existing authentication throttling may return this status. Honor `Retry-After`. |

~~~json
{"message":"This location contains stock. Resolve the stock before deactivating it.","code":"location_has_stock"}
~~~

Business conflicts reveal no related record identities, quantities, or SQL details.

## Transaction flow

`OperationalWrite::runForOperations` starts the route's transaction, locks the company, locks actor rows in ID order, and reads the qualifying subscription with a lock. It rechecks role, session credentials, temporary password state, company, subscription, and effective permission. The applicable service re-reads and locks warehouse → floor → shelf and rechecks assignment and parent links. The first consistent read happens after the company lock on the normal HTTP path. Capacity checks use a current locking read of the row at the finite seat threshold. Conflict exceptions roll back the transaction. Scope identity conflicts only to the expected tenant unique index, and let the existing handler cover unrelated database errors.

Platform subscription changes and Company employee and assignment writes already use company-first locking. Future inventory, purchasing and receiving writers must acquire that same company lock before touching related rows. Keep parent locks in the same order and open the transaction before a caller establishes a competing snapshot. This lets dependency checks serialize with future writes that can add stock, orders, or allocations. Detected deadlocks may retry the full operation up to three times.

### POST create warehouse

`stockmind-operations-api.php` selects `WarehouseController@store`. The operational and Company Admin middleware authorize the action. `WarehouseCatalogMutation` allows only warehouse fields. `WarehouseService::create` uses the locked writer and `WarehousePolicy::create`, then `SubscriptionCapacity::requireWarehouseSeat` checks the purchased snapshot. Eloquent inserts a `Warehouse` with a server-derived company ID and initialized active state. MariaDB's company/code unique index protects identity. `WarehouseResource` returns JSON with HTTP 201.

### POST create floor

The nested route binds `Warehouse` in tenant context and applies metadata assignment authorization. `WarehouseCatalogMutation` validates name and signed integer. `WarehouseFloorController@store` calls `WarehouseFloorService::create`. After the company/actor/subscription locks, the service re-locks the warehouse and checks its activity. Eloquent inserts a `WarehouseFloor` with the trusted warehouse ID and company ID. The composite foreign key and per-warehouse number index protect the relationship. `WarehouseFloorResource` returns JSON with HTTP 201.

### PATCH deactivate shelf

The route binds all three models and checks nesting and access. `WarehouseCatalogMutation` enforces an empty payload. `ShelfController@deactivate` calls `ShelfService::setActive` with false. The service re-locks warehouse, floor, and shelf under the tenant write transaction. `LocationDependencies` tests positive inventory and draft allocation relationships. An eligible transition updates only the Shelf state and timestamp. `ShelfResource` returns JSON with HTTP 200. A rejected transition rolls back and returns the matching 409 code.

## Manual demonstration and repeatable checks

Use the [verified disposable MariaDB procedure](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment). Load synthetic eligible Company Admin data, an active subscription with a free seat, a database-backed session, and the matching first-party origin. Keep the default workspace development database out of all demonstrations. Import or prepare local requests using the contracts above and a private cookie jar.

1. Call `GET /sanctum/csrf-cookie`, then **POST /login** with the disposable account.
2. Call `GET /api/auth/me` and `GET /api/company/plan-usage`. Record active warehouse used/available and list warehouses.
3. **POST /api/company/warehouses**, then GET its detail.
4. **POST /api/company/warehouses/{warehouse}/floors** and **POST /api/company/warehouses/{warehouse}/floors/{floor}/shelves** with the created IDs.
5. GET the warehouse, floor list, shelf list, and individual shelf. Submit an invalid **POST** or **PATCH** using `is_active` to demonstrate 422. Attempt warehouse **PATCH deactivate** with an active child to demonstrate 409.
6. **PATCH deactivate** on shelf, floor, then warehouse. GET plan usage and verify that the warehouse seat was released. **POST /logout** ends the session.

Bold methods are write attempts or session mutations. Postman Desktop and Newman execution are Phase 04 work.

From `backend`, use `php artisan route:list --path=api/company -v`, `php artisan route:list --path=api/platform -v`, and `php artisan test --compact` after verifying the isolated connection. To focus on this work, use `php artisan test --compact --filter="WarehouseApiTest|SubscriptionCapacityTest"`. Keep `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, and `DB_URL=null` for the consolidated SQLite run. MariaDB requires verified disposable connection values, the existing migrations in its empty schema, and matching `SANCTUM_STATEFUL_DOMAINS`. Use only synthetic fixtures.

The [contention worker adapter](../backend/scripts/stockmind-warehouse-contention-worker.php) accepts `verify` for read-only disposable preflight, or `--worker` with `[operation, actorId, input]` from an isolated coordinator. Reuse the existing `race()` from [the contention harness](../backend/scripts/stockmind-concurrency-check.php). For two creates, supply two `warehouse.create` commands with unique `code` fields and one remaining seat. For reactivation, use distinct `warehouse.activate` commands with `warehouse_id`. For hierarchy races use `warehouse.deactivate` vs `floor.create`, or `floor.deactivate` vs `shelf.create` or `shelf.activate`, with the appropriate `warehouse_id`, `floor_id`, `shelf_id`, `floor_number`, and `code`. For subscription eligibility use `subscription.cancel` with `subscription_id` and a Platform actor versus a warehouse create. The coordinator holds the company row, observes two independent InnoDB waiters, releases it, and asserts both reported outcomes and persistent state. Use fresh fixtures and a separate verified schema. The adapter is service-level support. It does not stand in for HTTP tests or completed concurrency evidence.

## Phase 02 verification

The Phase 02 route manifest contains 32 Platform, 32 Company Administration, 18 warehouse hierarchy, and six authentication routes. All 18 implemented action/permission pairs were checked against this documentation. The 46-permission registry and warehouse options route were preserved. `php artisan route:list --path=api/company -v` returned 50 routes, and `php artisan route:list --path=api/platform -v` returned 32. `php -l` passed on all 25 new or modified PHP files. `git diff --check` passed.

The focused filter is `WarehouseApiTest|SubscriptionCapacityTest`. The larger regression filter is `WarehouseApiTest|SubscriptionCapacityTest|EmployeeCapacityTest|CompanyApiTest|AuthorizationTest|AuthenticationRegressionTest|PlatformApiTest`. Apply either filter using `php artisan test --compact --filter="<filter>"`. The consolidated SQLite command is `php artisan test --compact`.

| Environment | Selection | Passed | Assertions | Failed | Skipped |
| --- | --- | --- | --- | --- | --- |
| Verified SQLite `:memory:` | Focused | 14 | 299 | 0 | 0 |
| Verified SQLite `:memory:` | Selected regression | 68 | 1054 | 0 | 0 |
| Verified SQLite `:memory:` | Consolidated | 81 | 1156 | 0 | 0 |
| Verified disposable MariaDB 10.4.32 | Focused | 14 | 292 | 0 | 0 |
| Verified disposable MariaDB 10.4.32 | Selected regression | 68 | 1003 | 0 | 0 |

The tests cover all 18 endpoint actions, the unchanged options route, session and CSRF gates, authority and ownership, capacity states, rollback, and historical references. The first focused run exposed an optional search validator that incorrectly required a search query. It was fixed and the succeeding runs cover lists with and without search. The pre-existing Company Dashboard test used a single inactive warehouse and expected a count of one. The assertion now expects zero after the documented active-count change. No unrelated expectations changed.

The existing migrations were applied only to the verified empty disposable schema. The contention worker passed its read-only isolation preflight. The disposable schema was dropped and its dedicated server stopped. The local Windows command policy blocked removal of the temporary server directory, so the stopped server files remain outside the repository. The development database and XAMPP service were preserved. Full MariaDB regression, genuine multi-worker contention, Postman Desktop, and Newman were outside the executed Phase 02 verification. The Milestone 02 results remain historical evidence.

## Implementation files

| Area | New files | Existing files updated |
| --- | --- | --- |
| Routes | `routes/stockmind-operations-api.php` | `routes/api.php` registers the separate group. |
| HTTP | `WarehouseController.php`, `WarehouseFloorController.php`, `ShelfController.php`, `WarehouseResource.php`, `WarehouseFloorResource.php`, `ShelfResource.php`, `WarehouseCatalogMutation.php` | `CompanyQuery.php` adds list inputs. `EnsureWarehouseAccess.php` adds explicit metadata middleware. |
| Services | `WarehouseService.php`, `WarehouseFloorService.php`, `ShelfService.php`, `LocationMetadata.php`, `LocationDependencies.php`, `SubscriptionCapacity.php` | `WarehouseAccessService.php` scopes metadata. `OperationalWrite.php` reuses the company-first transaction for newly permitted actors. `EmployeeCapacity.php` shares seat validation. `PlanUsageService.php` uses active counts. |
| Tests and tooling | `WarehouseApiTest.php`, `SubscriptionCapacityTest.php`, `scripts/stockmind-warehouse-contention-worker.php` | `CompanyApiTest.php` now expects zero for a fixture with one inactive warehouse. |
| Documentation | `docs/warehouse-api.md` | `docs/authorization.md` records the new metadata middleware mode. `docs/company-admin-api.md` documents active count semantics. |

PHP paths are under `backend`. The frontend, owner study guide, migrations, dependency manifests, and previous planning documents were preserved.
