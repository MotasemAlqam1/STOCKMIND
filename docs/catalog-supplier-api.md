# STOCKMIND Catalog and Supplier API

Milestone 03 Phase 03 implements 25 company-level metadata endpoints for categories, parts, suppliers, and supplier-part terms. The existing warehouse API, models, permissions, and schema are reused. The [business rules](milestone-03-business-rules.md) and [API plan](warehouse-catalog-api-plan.md) record the approved lifecycle defaults.

## Authentication and authorization

The [operations route file](../backend/routes/stockmind-operations-api.php) uses `/api/company` and numeric dynamic identifiers. Its common middleware checks stateful Sanctum authentication, eligible active persisted user, a tenant role, `tenant.session`, `tenant`, `password.changed`, `company.active`, and `subscription.active`. The subscription must qualify at the time of the operation, with an unambiguous active window and usable purchased snapshot. The route then checks each named effective permission. Send `Accept: application/json`, maintain the first-party session cookie jar, and use a valid CSRF token on writes. See the [existing session and CSRF contract](company-admin-api.md#authentication-and-access-groups).

| Group | Eligible roles and resource scope |
| --- | --- |
| Readers | Company Admin, Warehouse Manager, Warehouse Employee, and Purchasing Officer. Company Admin sees active and inactive records. Other roles with the required permission see active categories and active parts belonging to active categories. |
| Admin | Company Admin. Category and part metadata and lifecycle writes use their existing non-delegable management keys. |
| Supplier roles | Company Admin and Purchasing Officer with the applicable view or manage permission. Every supplier-part route also requires `company.parts.view`. The supplier and relationship lists can include inactive records for history and recovery. |

The server derives company ownership from the persisted tenant session. Existing binding scopes every route record, including both supplier and part on the nested route. The service then looks up the exact pair by tenant, supplier, and part. A valid supplier and a valid part with no associated row return the same safe 404 as a foreign or nonexistent identifier. Categories supplied in JSON and filters are also looked up in visible tenant scope. Permission revocations and role ceilings still apply, and Super Admin has its existing platform-only access. These catalog routes grant no warehouse access and require no warehouse assignment.

## Endpoints

**Q** is `CompanyQuery`. **Q empty** accepts neither query nor body. **M** is `WarehouseCatalogMutation`, which extends `StrictJsonRequest`. **M empty** accepts no content or `{}` without query parameters. Controllers and resources use the existing Company namespaces. Services are under `App\Services\Company\Operations`. Common 401, 403, and applicable 419 or 429 responses apply to each route. The final column lists additional resource, validation, or business errors.

| Method and full URI | Controller | Service or lookup | Effective permissions | Group | Form Request input | Success | Other errors |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GET `/api/company/categories` | `CategoryController@index` | `CategoryService::paginate` | `company.categories.view` | Readers | Q Category list | 200 `CategoryResource` page | 422 |
| POST `/api/company/categories` | `CategoryController@store` | `CategoryService::create` | `company.categories.manage` | Admin | M Category create | 201 `CategoryResource` | 409, 422 |
| GET `/api/company/categories/{category}` | `CategoryController@show` | `CategoryService::get` | `company.categories.view` | Readers | Q empty | 200 `CategoryResource` | 404, 422 |
| PATCH `/api/company/categories/{category}` | `CategoryController@update` | `CategoryService::update` | `company.categories.manage` | Admin | M Category patch | 200 `CategoryResource` | 404, 409, 422 |
| PATCH `/api/company/categories/{category}/activate` | `CategoryController@activate` | `CategoryService::setActive(true)` | `company.categories.manage` | Admin | M empty | 200 `CategoryResource` | 404, 422 |
| PATCH `/api/company/categories/{category}/deactivate` | `CategoryController@deactivate` | `CategoryService::setActive(false)` | `company.categories.manage` | Admin | M empty | 200 `CategoryResource` | 404, 409, 422 |
| GET `/api/company/parts` | `PartController@index` | `PartService::paginate` | `company.parts.view` | Readers | Q Part list | 200 `PartResource` page | 404, 422 |
| POST `/api/company/parts` | `PartController@store` | `PartService::create` | `company.parts.manage` | Admin | M Part create | 201 `PartResource` | 404, 409, 422 |
| GET `/api/company/parts/{part}` | `PartController@show` | `PartService::get` | `company.parts.view` | Readers | Q empty | 200 `PartResource` | 404, 422 |
| PATCH `/api/company/parts/{part}` | `PartController@update` | `PartService::update` | `company.parts.manage` | Admin | M Part patch | 200 `PartResource` | 404, 409, 422 |
| PATCH `/api/company/parts/{part}/activate` | `PartController@activate` | `PartService::setActive(true)` | `company.parts.manage` | Admin | M empty | 200 `PartResource` | 404, 409, 422 |
| PATCH `/api/company/parts/{part}/deactivate` | `PartController@deactivate` | `PartService::setActive(false)` | `company.parts.manage` | Admin | M empty | 200 `PartResource` | 404, 409, 422 |
| GET `/api/company/suppliers` | `SupplierController@index` | `SupplierService::paginate` | `company.suppliers.view` | Supplier roles | Q Supplier list | 200 `SupplierResource` page | 422 |
| POST `/api/company/suppliers` | `SupplierController@store` | `SupplierService::create` | `company.suppliers.manage` | Supplier roles | M Supplier create | 201 `SupplierResource` | 409, 422 |
| GET `/api/company/suppliers/{supplier}` | `SupplierController@show` | Scoped route binding | `company.suppliers.view` | Supplier roles | Q empty | 200 `SupplierResource` | 404, 422 |
| PATCH `/api/company/suppliers/{supplier}` | `SupplierController@update` | `SupplierService::update` | `company.suppliers.manage` | Supplier roles | M Supplier patch | 200 `SupplierResource` | 404, 409, 422 |
| PATCH `/api/company/suppliers/{supplier}/activate` | `SupplierController@activate` | `SupplierService::setActive(true)` | `company.suppliers.manage` | Supplier roles | M empty | 200 `SupplierResource` | 404, 422 |
| PATCH `/api/company/suppliers/{supplier}/deactivate` | `SupplierController@deactivate` | `SupplierService::setActive(false)` | `company.suppliers.manage` | Supplier roles | M empty | 200 `SupplierResource` | 404, 409, 422 |
| GET `/api/company/suppliers/{supplier}/parts` | `SupplierPartController@index` | `SupplierPartService::paginate` | `company.suppliers.view` + `company.parts.view` | Supplier roles | Q Terms list | 200 `SupplierPartResource` page | 404, 422 |
| POST `/api/company/suppliers/{supplier}/parts` | `SupplierPartController@store` | `SupplierPartService::create` | `company.suppliers.manage` + `company.parts.view` | Supplier roles | M Terms create | 201 `SupplierPartResource` | 404, 409, 422 |
| GET `/api/company/suppliers/{supplier}/parts/{part}` | `SupplierPartController@show` | `SupplierPartService::get` | `company.suppliers.view` + `company.parts.view` | Supplier roles | Q empty | 200 `SupplierPartResource` | 404, 422 |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}` | `SupplierPartController@update` | `SupplierPartService::update` | `company.suppliers.manage` + `company.parts.view` | Supplier roles | M Terms patch | 200 `SupplierPartResource` | 404, 422 |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}/activate` | `SupplierPartController@activate` | `SupplierPartService::setActive(true)` | `company.suppliers.manage` + `company.parts.view` | Supplier roles | M empty | 200 `SupplierPartResource` | 404, 409, 422 |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}/deactivate` | `SupplierPartController@deactivate` | `SupplierPartService::setActive(false)` | `company.suppliers.manage` + `company.parts.view` | Supplier roles | M empty | 200 `SupplierPartResource` | 404, 422 |
| GET `/api/company/parts/{part}/suppliers` | `SupplierPartController@suppliers` | `SupplierPartService::paginateForPart` | `company.suppliers.view` + `company.parts.view` | Supplier roles | Q Terms reverse list | 200 `SupplierPartResource` page | 404, 422 |

## Query inputs

Paginated lists accept `page` 1–1000000, `per_page` 1–100, `direction` of `asc` or `desc`, and `is_active` of `0` or `1`. Defaults are page 1, 15 records, and ascending order by the field below. Equal values are ordered by ID. When present, `search` is trimmed and requires 2–100 characters. Search parameters remain literal even if they contain wildcard characters. All filters apply inside the tenant and role scope.

| List | Search and additional filters | Sort allowlist and default |
| --- | --- | --- |
| Categories | Name | `id,name,created_at,is_active` (default `name`) |
| Parts | Name, SKU, OEM number, barcode, manufacturer, vehicle make, and model. Exact `sku`, `barcode`, `oem_number` up to 100 characters, and visible tenant `category_id`. | `id,name,sku,manufacturer,created_at,is_active` (default `name`) |
| Suppliers | Name, code, and contact person | `id,name,code,created_at,is_active` (default `name`) |
| Supplier parts | Visible linked part name and SKU. Hidden inactive part names and SKUs cannot be inferred through search. | `id,unit_cost,lead_time_days,minimum_order_quantity,created_at,is_active` (default `id`) |
| Part suppliers | Linked supplier name and code. The part must be visible to the actor. | Same as supplier parts |

Part search includes vehicle and manufacturer terms through the existing `search` parameter. Unsupported standalone query keys return 422. The relationship `is_active` filter selects the stored link flag. Procurement eligibility remains a distinct response field.

## Mutation inputs

Send a JSON object. PATCH requires at least one supported field. Omitted values are retained and nullable fields may be cleared with JSON null. Lifecycle changes use their own paths. Tenant ownership, timestamps, payload privilege fields, image paths, SKU, stock, quantities, and warehouse fields are outside metadata inputs. Database name, code, barcode, and pair uniqueness includes inactive rows. Updates that retain the same unique field are supported.

| Input | Create | Edit |
| --- | --- | --- |
| Category | Required `name` up to 255. Nullable `description` up to 5000. | Same fields. Category names are unique per tenant. |
| Part | Required `name` up to 255 and positive JSON integer `category_id`. Nullable `oem_number` and `barcode` up to 100, `manufacturer`, `vehicle_make`, and `vehicle_model` up to 255, `description` up to 5000, and JSON integer `year_from` and `year_to` from 1 to 9999. | Same fields. Validate the merged range after a partial change. Require `year_from <= year_to` when both exist. Barcode is tenant-unique when non-null. OEM can repeat. |
| Supplier | Required `name`, `phone` up to 255, and `code` up to 64. Nullable `contact_person`, `email`, `address` up to 255, and `notes` up to 5000. Validate email syntax. | Same fields. Supplier codes are unique per tenant. Keep phone values as strings. |
| Supplier-part | Required positive JSON integer `part_id` and exact positive decimal string `unit_cost`. Optional integer `lead_time_days` from 0 to 4294967295 (default 0) and integer `minimum_order_quantity` from 1 to 4294967295 (default 1). | Only cost, lead time, and minimum quantity. The route fixes both identities. |

Supplier cost fits the existing `DECIMAL(12,3)` column with values `0.001`–`999999999.999`. Accept 1–9 integer digits and at most three fractional places. Return exactly three fractional digits as a JSON string. JSON numbers, zeros, signs, grouping separators, and exponents fail validation. Currency is read-only and comes from the company's current currency field. Subscription currency and historical purchase order line prices remain independent.

## JSON responses

Single-record responses use `{"data":{...}}`. Paginated responses use `data`, `links`, and `meta` with current/last page, page size, and total. All four resources return `id`, `is_active`, `created_at`, and `updated_at`. Timestamps are UTC ISO 8601 when present. The resource classes explicitly map returned fields.

| Resource | Additional fields |
| --- | --- |
| `CategoryResource` | `name,description` |
| `PartResource` | `category_id,name,sku,oem_number,barcode,manufacturer,vehicle_make,vehicle_model,year_from,year_to,description` |
| `SupplierResource` | `name,code,contact_person,phone,email,address,notes` |
| `SupplierPartResource` | `supplier_id,part_id,unit_cost,currency,lead_time_days,minimum_order_quantity,is_procurement_eligible`. Bounded summaries include supplier `id,name,code,is_active` and part `id,name,sku,is_active`. For Purchasing Officers an inactive part or inactive part category yields a null part summary in history, with the linked ID retained. |

`GET /api/company/parts` includes `category_name` when the caller also has `company.categories.view` and the category is visible in the caller's company. A caller with only `company.parts.view` still receives `category_id` and the existing part fields. The list preserves its category filter and pagination. `image_url` continues to point to the authenticated image endpoint.

### Representative requests and responses

`POST /api/company/categories` accepts

~~~json
{"name":"Braking","description":"Braking system components"}
~~~

The 201 response contains

~~~json
{"data":{"id":4,"name":"Braking","description":"Braking system components","is_active":true,"created_at":"2026-12-08T09:30:00Z","updated_at":"2026-12-08T09:30:00Z"}}
~~~

`POST /api/company/parts` accepts

~~~json
{"category_id":4,"name":"Front brake pad","oem_number":"BP-052","barcode":null,"manufacturer":"Example Components","vehicle_make":"Example","vehicle_model":"Compact","year_from":2018,"year_to":2024}
~~~

The 201 response contains

~~~json
{"data":{"id":12,"category_id":4,"name":"Front brake pad","sku":"PART-01JQ9A6KTQ1E7TGM6F0S7X9V5K","oem_number":"BP-052","barcode":null,"manufacturer":"Example Components","vehicle_make":"Example","vehicle_model":"Compact","year_from":2018,"year_to":2024,"description":null,"is_active":true,"created_at":"2026-12-08T09:31:00Z","updated_at":"2026-12-08T09:31:00Z"}}
~~~

`POST /api/company/suppliers` accepts

~~~json
{"name":"Example Supplies","code":"EXAMPLE","phone":"00012345","contact_person":"Purchasing desk"}
~~~

Link part 12 to the created supplier with `POST /api/company/suppliers/8/parts`.

~~~json
{"part_id":12,"unit_cost":"19.450","lead_time_days":0,"minimum_order_quantity":5}
~~~

The 201 response contains

~~~json
{"data":{"id":14,"supplier_id":8,"part_id":12,"unit_cost":"19.450","currency":"JOD","lead_time_days":0,"minimum_order_quantity":5,"is_active":true,"is_procurement_eligible":true,"supplier":{"id":8,"name":"Example Supplies","code":"EXAMPLE","is_active":true},"part":{"id":12,"name":"Front brake pad","sku":"PART-01JQ9A6KTQ1E7TGM6F0S7X9V5K","is_active":true},"created_at":"2026-12-08T09:32:00Z","updated_at":"2026-12-08T09:32:00Z"}}
~~~

`PATCH /api/company/suppliers/8/parts/12` accepts a partial change such as `{"unit_cost":"20.125"}`. `GET /api/company/parts/12/suppliers` returns the reverse-paged links. A second create for the same pair returns 409.

~~~json
{"message":"This supplier-part relationship already exists.","code":"supplier_part_exists"}
~~~

## Lifecycle, dependency protection, and errors

New records are active, and there are no catalog delete routes. Category deactivation requires all referencing parts to be inactive. An active part can only move to an active category. Inactive parts can move within the tenant and require an active category to reactivate. Repeating activation preserves the stored identity and requires parents to satisfy eligibility. Link creation and activation require an active supplier, an active part, and an active category. Updating terms or deactivating an existing link may proceed under inactive parents. Deactivating either parent preserves the link flag and makes it ineligible for future procurement. Reuse the original link if reactivating a previously inactive relationship.

| Deactivation target | Blocking dependencies in order |
| --- | --- |
| Category | Active part referencing it |
| Part | Positive stock, then open PO line for the part, then an unfinished shipment item tied to a PO line for it |
| Supplier | Open PO for the supplier, then an unfinished shipment through any of its orders |
| Supplier-part | Existing purchase history imposes no new dependency on the terms row |

Open purchase order states include `draft`, `pending_approval`, `approved`, `ordered`, and `partially_received`. Received, rejected, or cancelled orders are terminal. Draft shipments block when relevant. Confirmed and cancelled shipments, zero stock, historical stock movements, supplier terms, and replenishment settings are preserved. Unknown status values are treated as unfinished. Checks read the dependency rows only. No metadata operation creates inventory or rewrites historical costs.

| Status | Error contract |
| --- | --- |
| 401 | Guest, lost session, or stale tenant session |
| 403 | Existing `role_denied`, `permission_denied`, `password_change_required`, `company_inactive`, `subscription_inactive`, or account-ineligible response |
| 404 | `resource_not_found` for tenant, resource visibility, and pair lookup failures |
| 409 Capacity | `part_limit_reached`, `part_limit_unavailable` |
| 409 Identity | `category_name_taken`, `part_barcode_taken`, `part_sku_generation_conflict`, `supplier_code_taken`, `supplier_part_exists` |
| 409 Eligibility | `category_inactive`, `supplier_inactive`, `part_inactive`. A Purchasing Officer attempting to create a link with a hidden part receives 404. |
| 409 Deactivation | `category_has_active_parts`, `part_has_stock`, `part_has_open_purchase_orders`, `part_has_draft_shipments`, `supplier_has_open_purchase_orders`, `supplier_has_draft_shipments` |
| 419 | Missing or invalid stateful CSRF token |
| 422 | Laravel `message` and field `errors` for invalid payloads and queries |
| 429 | Existing authentication throttling may return `Retry-After` |

### SKU and purchased part capacity

`PartSku` generates `PART-` plus an uppercase 26-character Laravel ULID. The 31-character output fits `VARCHAR(100)`. Store it once and preserve it across metadata and state changes. The tenant/SKU unique index includes inactive rows. A confirmed collision rolls back the attempt before obtaining a new transaction and generating another SKU. Allow up to three attempts. Only the tenant/SKU constraint qualifies. Barcode conflicts return their own 409 and other database errors follow standard error handling.

`SubscriptionCapacity::requirePartSeat` uses the qualifying purchased snapshot and active tenant parts. Explicit null is unlimited. Missing keys, zero, wrong types, and invalid limits return `part_limit_unavailable` on growth. A finite full plan returns `part_limit_reached`. Creation and inactive-to-active transitions consume a seat. Safe deactivation releases one, and an already-active request consumes no additional seat. Lowering a limit preserves committed parts. Company Dashboard and plan usage already use the same active query from the Warehouse phase. Warehouses, supplier links, and inventory quantities do not affect part usage.

### Transaction order

`OperationalWrite::runForOperations` opens the transaction and locks the company first, then actor rows and the qualifying subscription. It rechecks persisted roles, session credentials, temporary password state, company and subscription eligibility, and every required permission. Catalog services lock category → part → supplier → link as needed. Part reassignment locks both relevant categories in ID order before locking the part. The active-capacity threshold uses a current locking read. The SQL dependency queries run inside the company-locked transaction. Future inventory, procurement, and shipment writers must share that lock before reading or creating affected rows.

This ordering serializes category deactivation with part creation or activation, part creation with reactivation or another create, and link creation with supplier deactivation or another matching create. If a part deactivation commits first, the link activation sees an inactive parent and fails. If a link activates first, a later part deactivation preserves the link flag and removes its eligibility. Subscription changes use the same company lock, so a growth request observes the resulting subscription state if that change commits first. Phase 04 will verify these cases with independent workers.

## Implementation walkthroughs

### Create a category

`POST /api/company/categories` in the operations route file selects `CategoryController@store`. Sanctum, Company Admin role, eligibility gates, and `company.categories.manage` guard the route. `WarehouseCatalogMutation` validates name and description. `CategoryService::create` rechecks authority under the company transaction, derives company ID, and saves an active `Category` with Eloquent. The unique company/name index guards concurrent or inactive duplicates. `CategoryResource` serializes the new record under `data` with HTTP 201.

### Create a part

`POST /api/company/parts` uses the same middleware with `company.parts.manage`. `WarehouseCatalogMutation` validates metadata and the category identifier. `PartController@store` passes only validated fields to `PartService::create`. After company/actor/subscription locks, the service resolves and locks the same-tenant category, checks eligibility and the year range, and calls the shared part-seat check. Eloquent inserts the active `Part` with its server-generated SKU. The composite category FK and tenant/SKU and tenant/barcode indexes enforce database integrity. `PartResource` responds with 201 JSON or the scoped 409 for the corresponding business conflict.

### Associate a supplier with a part

`POST /api/company/suppliers/{supplier}/parts` checks supplier management and part view permissions, then resolves the supplier in tenant scope. `WarehouseCatalogMutation` validates `part_id` and exact terms. `SupplierPartController@store` calls `SupplierPartService::create`, which rechecks permissions under the company lock and locks the part category, part, and supplier. The guarded Eloquent model accepts only the trusted parent IDs and validated terms. The unique tenant/supplier/part constraint maps to `supplier_part_exists` without replacing a historical link. `SupplierPartResource` serializes exact cost, company currency, and eligibility with HTTP 201.

## Postman and Phase 04 handoff

Use the [disposable MariaDB setup](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment) with an eligible synthetic Company Admin and a purchased part seat. Retain the first-party cookie jar and send the matching CSRF token on writes. Use returned fixture IDs. The numbered actions marked **write** require the isolated environment and explicitly enabled mutations.

1. GET `/sanctum/csrf-cookie`. **Write** POST `/login`, then GET `/api/auth/me`.
2. GET `/api/company/categories`. **Write** POST the category example.
3. **Write** POST the part example using the returned category. Read its generated SKU and GET the part detail. **Write** PATCH a supported metadata field.
4. GET `/api/company/plan-usage` and compare active part counts with Dashboard.
5. **Write** POST the supplier, POST the supplier-part link, and PATCH the same link's cost.
6. GET the reverse list from the part, then **write** a duplicate link creation to verify 409.
7. **Write** attempt to deactivate the active part's category to verify `category_has_active_parts`. With appropriate fixtures, demonstrate a supplier or part dependency conflict. **Write** POST `/logout`.

The [guarded operations worker](../backend/scripts/stockmind-warehouse-contention-worker.php) can be used by the Phase 04 coordinator after its read-only `verify` step. New commands are `category.deactivate`, `part.create`, `part.activate`, `part.deactivate`, `supplier.deactivate`, `supplier-part.create`, and `supplier-part.activate`. Use fixture `category_id`, `part_id`, and `supplier_id` as applicable. Pair them with each other or the existing `subscription.cancel` as specified in the [concurrency plan](milestone-03-implementation-plan.md#verification-and-mariadb-concurrency). The coordinator checks independent InnoDB waiters and persistent outcomes. Worker preflight is an isolation check. No multi-worker or Postman execution is claimed here.

## Phase 03 verification

`php artisan route:list --path=api/company -v` shows 75 Company routes. These include the original 32, the 18 warehouse routes, and the 25 catalog routes. `php artisan route:list --path=api/platform -v` shows 32 Platform routes. Six authentication entry points bring the relevant total to 113. The warehouse options route and all 46 permissions are preserved. `php -l` and `git diff --check` passed.

From `backend`, the focused command was `php artisan test --compact --filter=CatalogApiTest`. The selected MariaDB regression command was `php artisan test --compact --filter="CatalogApiTest|WarehouseApiTest|SubscriptionCapacityTest|EmployeeCapacityTest|CompanyApiTest|AuthorizationTest|AuthenticationRegressionTest|PlatformApiTest"`. The consolidated SQLite command was `php artisan test --compact`. The SQLite launcher confirmed an empty `:memory:` connection. The MariaDB launcher confirmed the dedicated local engine, port, data directory, schema, and database-backed sessions before setup.

| Newly executed suite | Passed | Assertions | Failed | Skipped |
| --- | ---: | ---: | ---: | ---: |
| SQLite in memory, focused | 9 | 369 | 0 | 0 |
| SQLite in memory, consolidated | 90 | 1525 | 0 | 0 |
| Disposable MariaDB 10.4.32, focused | 9 | 360 | 0 | 0 |
| Disposable MariaDB 10.4.32, selected regression | 77 | 1363 | 0 | 0 |

These runs include real Laravel session authentication, company-level visibility and permission revocation, lifecycle dependencies, active part usage, forced SKU retries, valid and invalid supplier costs, pair identity, and preservation of inventory and historical costs. The existing warehouse, employee capacity, Company, Platform, and authentication regressions passed with their existing assertions. The focused implementation tests passed on their first run in each engine. Phase 02 results remain historical.

The guarded worker passed read-only preflight on the verified disposable MariaDB instance. Full MariaDB regression, genuine multi-worker contention, Postman Desktop, and Newman remain Phase 04 work. The disposable schema was dropped and its process stopped. The inactive test server files remain in the temporary directory outside the repository. The development database, XAMPP service, credentials, schema files, and dependencies were preserved.

## Implementation files

- The operations route file was extended with the 25 catalog routes.
- Added `CategoryController`, `PartController`, `SupplierController`, and `SupplierPartController`, plus their matching Company API Resources.
- Added `CategoryService`, `PartService`, `SupplierService`, `SupplierPartService`, and `PartSku` under Company Operations.
- Extended `CompanyQuery` and `WarehouseCatalogMutation` with catalog contracts. The company writer now rechecks both permissions on supplier-part writes. `SubscriptionCapacity` uses the existing active-part query, and `LocationDependencies` reuses procurement status rules for part and supplier checks.
- Added the shared `UniqueKey` matcher and switched warehouse metadata to it. Added `CatalogApiTest.php` and extended the existing guarded contention worker with catalog commands.
- `docs/authorization.md` documents the catalog role and relationship access boundary. Warehouse routes, frontend work, existing collections, models, migrations, dependency manifests, and planning documents remain preserved.
