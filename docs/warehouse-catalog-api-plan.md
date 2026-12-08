# STOCKMIND Warehouse and Catalog API plan

Proposed contract for Milestone 03. See the [business rules](milestone-03-business-rules.md) for exact lifecycle predicates, and the [implementation plan](milestone-03-implementation-plan.md) for the file map and phase order.

## Route and middleware contract

Add **43 routes**, consisting of 18 warehouse hierarchy routes in Phase 02 and 25 catalog and supplier routes in Phase 03. The 43 include 15 GET, seven POST, and 21 PATCH endpoints. The existing 32 Company endpoints remain, giving 75 under `/api/company`. The 32 Platform endpoints and six existing authentication entry points remain. Use a separate `backend/routes/stockmind-operations-api.php`, included after `stockmind-company-api.php` from `routes/api.php`, with named `company.operations.*` routes and explicit numeric constraints on every resource identifier. Keep `GET /api/company/warehouses/options` registered as it is. Register the static path before the dynamic routes, and constrain `{warehouse}` to numbers either way. Company Admin selection uses the bounded category, part, and supplier list queries with `is_active=1`. There are no additional selector endpoints.

All groups use Laravel's stateful Sanctum session and CSRF, then `auth:sanctum`, `user.active`, a validated tenant role, `tenant.session`, `tenant`, `password.changed`, `company.active`, `subscription.active`, and the exact permission keys in the matrix. Reuse the order defined in `bootstrap/app.php`, with tenant resolution and permission checks ahead of `SubstituteBindings`. Warehouse access middleware and resource authorization run after binding. Writes repeat authorization in the locked transaction. For more than one listed key, use the existing middleware's all-permissions behavior.

| Group | Roles | Assignment and resource checks |
| --- | --- | --- |
| Administrator | `company_admin` | All tenant warehouse states where the route is about warehouses. Other writes use scoped company resources. No warehouse assignment for catalog data. |
| Tenant warehouse read | `company_admin`, `warehouse_manager`, `warehouse_employee`, `purchasing_officer` | Company Admin can read the tenant's full hierarchy. Employees need an assigned active root. Ordinary employee reads also require active descendants. Assigned managers with effective manage permission can read maintenance metadata for inactive children. List filters intersect authorized scope. |
| Warehouse management | `company_admin`, `warehouse_manager` | Company Admin across the tenant. Manager requires assignment to an active root and can manage that root's metadata and its children. Use a scoped metadata-access mode after binding. Existing active-only warehouse authorization stays in effect for other callers. |
| Tenant catalog read | `company_admin`, `warehouse_manager`, `warehouse_employee`, `purchasing_officer` | Company-level category and part ownership. Employees receive active catalog records with active category ancestry. Company Admin also sees inactive records. No warehouse assignment applies. |
| Supplier access | `company_admin`, `purchasing_officer` | Scoped supplier, part, and pair. Both ends must belong to the tenant. Historical relationship reads include the linked IDs and current eligibility. No warehouse assignment applies. |

The base error set for all routes is 401 for no valid session, 403 for authorization or eligibility failure, and 429 if an applicable limiter or retry policy returns it. Stateful non-GET requests may return 419. The matrix adds resource, input, and domain errors. Validation and ownership run before changes. Resource lifecycle and capacity checks use the locked server state.

## Endpoint matrix

**Q** is the existing `CompanyQuery` Form Request with new route-name rules. **Q empty** accepts no query or body. **M** is the proposed `WarehouseCatalogMutation` extending `StrictJsonRequest`. Its validation branches are below. **M empty** accepts an empty body or `{}`, with no query or fields. Class names in the matrix are planned under `App\Http\Controllers\Api\Company` and `App\Services\Company\Operations`. The response names refer to the resource fields below. Common errors also apply.

| Method and full URI | Controller / service | Effective permission | Middleware group | Form Request and input | Response | Additional errors | Ownership and lifecycle |
| --- | --- | --- | --- | --- | --- | --- | --- |
| GET `/api/company/warehouses` | `WarehouseController@index` / `WarehouseService::paginate` | `company.warehouses.view` | Tenant warehouse read | Q Warehouse list | 200 Warehouse page | 422 | Scoped warehouse list |
| POST `/api/company/warehouses` | `WarehouseController@store` / `WarehouseService::create` | `company.warehouses.manage` | Administrator | M Warehouse create | 201 Warehouse | 409, 422 | Active creation and warehouse seat |
| GET `/api/company/warehouses/{warehouse}` | `WarehouseController@show` / `WarehouseService::get` | `company.warehouses.view` | Tenant warehouse read | Q empty | 200 Warehouse | 404, 422 | Scoped warehouse membership |
| PATCH `/api/company/warehouses/{warehouse}` | `WarehouseController@update` / `WarehouseService::update` | `company.warehouses.manage` | Warehouse management | M Warehouse patch | 200 Warehouse | 404, 409, 422 | Root metadata and unique code |
| PATCH `/api/company/warehouses/{warehouse}/activate` | `WarehouseController@activate` / `WarehouseService::activate` | `company.warehouses.manage` | Administrator | M empty | 200 Warehouse | 404, 409, 422 | Root activation and warehouse seat |
| PATCH `/api/company/warehouses/{warehouse}/deactivate` | `WarehouseController@deactivate` / `WarehouseService::deactivate` | `company.warehouses.manage` | Administrator | M empty | 200 Warehouse | 404, 409, 422 | Root deactivation dependencies |
| GET `/api/company/warehouses/{warehouse}/floors` | `WarehouseFloorController@index` / `WarehouseFloorService::paginate` | `company.warehouses.view` | Tenant warehouse read | Q Floor list | 200 Floor page | 404, 422 | Scoped parent warehouse |
| POST `/api/company/warehouses/{warehouse}/floors` | `WarehouseFloorController@store` / `WarehouseFloorService::create` | `company.warehouses.manage` | Warehouse management | M Floor create | 201 Floor | 404, 409, 422 | Active parent and unique floor number |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}` | `WarehouseFloorController@show` / `WarehouseFloorService::get` | `company.warehouses.view` | Tenant warehouse read | Q empty | 200 Floor | 404, 422 | Confirm warehouse and floor hierarchy |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}` | `WarehouseFloorController@update` / `WarehouseFloorService::update` | `company.warehouses.manage` | Warehouse management | M Floor patch | 200 Floor | 404, 409, 422 | Fixed parent and unique floor number |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/activate` | `WarehouseFloorController@activate` / `WarehouseFloorService::activate` | `company.warehouses.manage` | Warehouse management | M empty | 200 Floor | 404, 409, 422 | Active parent |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/deactivate` | `WarehouseFloorController@deactivate` / `WarehouseFloorService::deactivate` | `company.warehouses.manage` | Warehouse management | M empty | 200 Floor | 404, 409, 422 | Floor deactivation dependencies |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | `ShelfController@index` / `ShelfService::paginate` | `company.warehouses.view` | Tenant warehouse read | Q Shelf list | 200 Shelf page | 404, 422 | Scoped warehouse and floor |
| POST `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | `ShelfController@store` / `ShelfService::create` | `company.warehouses.manage` | Warehouse management | M Shelf create | 201 Shelf | 404, 409, 422 | Active ancestors and unique floor code |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | `ShelfController@show` / `ShelfService::get` | `company.warehouses.view` | Tenant warehouse read | Q empty | 200 Shelf | 404, 422 | Confirm warehouse, floor, and shelf hierarchy |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | `ShelfController@update` / `ShelfService::update` | `company.warehouses.manage` | Warehouse management | M Shelf patch | 200 Shelf | 404, 409, 422 | Fixed parent and unique floor code |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/activate` | `ShelfController@activate` / `ShelfService::activate` | `company.warehouses.manage` | Warehouse management | M empty | 200 Shelf | 404, 409, 422 | Active ancestors |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/deactivate` | `ShelfController@deactivate` / `ShelfService::deactivate` | `company.warehouses.manage` | Warehouse management | M empty | 200 Shelf | 404, 409, 422 | Shelf deactivation dependencies |
| GET `/api/company/categories` | `CategoryController@index` / `CategoryService::paginate` | `company.categories.view` | Tenant catalog read | Q Category list | 200 Category page | 422 | Scoped state filter |
| POST `/api/company/categories` | `CategoryController@store` / `CategoryService::create` | `company.categories.manage` | Administrator | M Category create | 201 Category | 409, 422 | Active creation and unique name |
| GET `/api/company/categories/{category}` | `CategoryController@show` / `CategoryService::get` | `company.categories.view` | Tenant catalog read | Q empty | 200 Category | 404, 422 | Scoped category visibility |
| PATCH `/api/company/categories/{category}` | `CategoryController@update` / `CategoryService::update` | `company.categories.manage` | Administrator | M Category patch | 200 Category | 404, 409, 422 | Unique category name |
| PATCH `/api/company/categories/{category}/activate` | `CategoryController@activate` / `CategoryService::activate` | `company.categories.manage` | Administrator | M empty | 200 Category | 404, 422 | Category activation |
| PATCH `/api/company/categories/{category}/deactivate` | `CategoryController@deactivate` / `CategoryService::deactivate` | `company.categories.manage` | Administrator | M empty | 200 Category | 404, 409, 422 | Block active part references |
| GET `/api/company/parts` | `PartController@index` / `PartService::paginate` | `company.parts.view` | Tenant catalog read | Q Part list | 200 Part page | 404, 422 | Scoped state and category filters |
| POST `/api/company/parts` | `PartController@store` / `PartService::create` | `company.parts.manage` | Administrator | M Part create | 201 Part | 404, 409, 422 | Active category, part seat, and generated SKU |
| GET `/api/company/parts/{part}` | `PartController@show` / `PartService::get` | `company.parts.view` | Tenant catalog read | Q empty | 200 Part | 404, 422 | Scoped part and category visibility |
| PATCH `/api/company/parts/{part}` | `PartController@update` / `PartService::update` | `company.parts.manage` | Administrator | M Part patch | 200 Part | 404, 409, 422 | Immutable SKU, scoped category, and merged years |
| PATCH `/api/company/parts/{part}/activate` | `PartController@activate` / `PartService::activate` | `company.parts.manage` | Administrator | M empty | 200 Part | 404, 409, 422 | Active category and part seat |
| PATCH `/api/company/parts/{part}/deactivate` | `PartController@deactivate` / `PartService::deactivate` | `company.parts.manage` | Administrator | M empty | 200 Part | 404, 409, 422 | Part deactivation dependencies |
| GET `/api/company/suppliers` | `SupplierController@index` / `SupplierService::paginate` | `company.suppliers.view` | Supplier access | Q Supplier list | 200 Supplier page | 422 | Scoped state filter |
| POST `/api/company/suppliers` | `SupplierController@store` / `SupplierService::create` | `company.suppliers.manage` | Supplier access | M Supplier create | 201 Supplier | 409, 422 | Active creation and unique code |
| GET `/api/company/suppliers/{supplier}` | `SupplierController@show` / `SupplierService::get` | `company.suppliers.view` | Supplier access | Q empty | 200 Supplier | 404, 422 | Scoped supplier visibility |
| PATCH `/api/company/suppliers/{supplier}` | `SupplierController@update` / `SupplierService::update` | `company.suppliers.manage` | Supplier access | M Supplier patch | 200 Supplier | 404, 409, 422 | Unique supplier code |
| PATCH `/api/company/suppliers/{supplier}/activate` | `SupplierController@activate` / `SupplierService::activate` | `company.suppliers.manage` | Supplier access | M empty | 200 Supplier | 404, 422 | Supplier activation |
| PATCH `/api/company/suppliers/{supplier}/deactivate` | `SupplierController@deactivate` / `SupplierService::deactivate` | `company.suppliers.manage` | Supplier access | M empty | 200 Supplier | 404, 409, 422 | Block unfinished orders and draft shipments |
| GET `/api/company/suppliers/{supplier}/parts` | `SupplierPartController@index` / `SupplierPartService::paginate` | `company.suppliers.view` + `company.parts.view` | Supplier access | Q Terms list | 200 Terms page | 404, 422 | Scoped supplier and associated parts |
| POST `/api/company/suppliers/{supplier}/parts` | `SupplierPartController@store` / `SupplierPartService::create` | `company.suppliers.manage` + `company.parts.view` | Supplier access | M Terms create | 201 Terms | 404, 409, 422 | Active same-tenant parents and part category, unique pair |
| GET `/api/company/suppliers/{supplier}/parts/{part}` | `SupplierPartController@show` / `SupplierPartService::get` | `company.suppliers.view` + `company.parts.view` | Supplier access | Q empty | 200 Terms | 404, 422 | Find pair under the bound supplier |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}` | `SupplierPartController@update` / `SupplierPartService::update` | `company.suppliers.manage` + `company.parts.view` | Supplier access | M Terms patch | 200 Terms | 404, 422 | Update terms on an existing pair |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}/activate` | `SupplierPartController@activate` / `SupplierPartService::activate` | `company.suppliers.manage` + `company.parts.view` | Supplier access | M empty | 200 Terms | 404, 409, 422 | Active parents and part category, original pair |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}/deactivate` | `SupplierPartController@deactivate` / `SupplierPartService::deactivate` | `company.suppliers.manage` + `company.parts.view` | Supplier access | M empty | 200 Terms | 404, 422 | Preserve pair and purchase history |
| GET `/api/company/parts/{part}/suppliers` | `SupplierPartController@suppliers` / `SupplierPartService::paginateForPart` | `company.suppliers.view` + `company.parts.view` | Supplier access | Q Terms reverse list | 200 Terms page | 404, 422 | Scoped part and associated suppliers |

## Query parameters

All lists accept `page` from 1 to 1000000, `per_page` from 1 to 100, `sort` from the list below, and `direction=asc|desc`. Defaults are page 1 and 15 records. Reuse `PlatformList::paginate` with the listed defaults and the same-direction ID tie-breaker. `is_active` accepts the query strings `0` or `1`. For ordinary storage and catalog read roles, an inactive-only filter returns an empty list where the role can see active rows only. Single catalog records outside employee lifecycle visibility return the safe 404. A same-tenant bound storage resource that fails assignment or active operational-context checks returns 403. Missing and mismatched nested IDs return safe 404 before assignment checking where both are known to be in tenant scope.

| List | Filters | Sort allowlist and default |
| --- | --- | --- |
| Warehouse | `is_active`, `search` matches name, code, and address. | `id,name,code,created_at,is_active` (default `name asc`) |
| Floor | `is_active`, exact signed `floor_number`, `search` matches name. | `id,floor_number,name,created_at,is_active` (default `floor_number asc`) |
| Shelf | `is_active`, `search` matches code. | `id,code,created_at,is_active` (default `code asc`) |
| Category | `is_active`, `search` matches name. | `id,name,created_at,is_active` (default `name asc`) |
| Part | `is_active`, tenant `category_id`, exact `sku`, `barcode` and `oem_number`, plus `search` across name, SKU, OEM, barcode, manufacturer, vehicle make, and vehicle model. | `id,name,sku,manufacturer,created_at,is_active` (default `name asc`) |
| Supplier | `is_active`, `search` across name, code, and contact person. | `id,name,code,created_at,is_active` (default `name asc`) |
| Terms and reverse terms | `is_active` filters the stored link state. `search` matches visible linked part name/SKU for a supplier or linked supplier name/code for a part. Eligibility remains a separate response flag. | `id,unit_cost,lead_time_days,minimum_order_quantity,created_at,is_active` (default `id asc`) |

Trim `search`, require 2–100 characters when supplied, and bind escaped literals using the existing `PlatformList::search` approach. Use indexed exact lookups for SKU/barcode/OEM and tenant-scoped relationship filters. Reject unsupported query keys, request bodies on GET, invalid ranges, and unallowlisted sorts. Verify category filter IDs within the caller's visible scope before listing, with safe 404 for a missing or inaccessible category. Part broad searches over manufacturer and vehicle text can scan within the tenant because the schema has no dedicated indexes for them. Scope first, paginate, eager-load only the bounded associations needed by each resource, and inspect MariaDB query plans with realistic tenant volumes before claiming performance. Keep all filter keys and SQL column names server-allowlisted.

## JSON mutation inputs

Use `Content-Type: application/json` and `Accept: application/json`. Required on create means present and nonempty. PATCH updates only supplied allowed keys, requires at least one, and accepts explicit null only for nullable fields. Missing values are left unchanged. Validate strings before using existing allowlisted Eloquent fill fields. Max lengths count characters. Codes trim surrounding whitespace and use existing database uniqueness rules. Phone accepts a phone string up to 255 to preserve existing local formats and leading zeros. Validate nullable email to 255 with Laravel email validation. Free text uses an API limit of 5000 characters within existing TEXT columns. Numeric JSON values below require integers except for the decimal cost string. Reject JSON ownership keys, unlisted foreign keys, timestamps, lifecycle flags, permission data, price/capacity values outside listed inputs, quantity, stock, and image fields.

| M input | Required create keys | Optional/nullable keys and validation | PATCH behavior |
| --- | --- | --- | --- |
| Warehouse | `name` ≤255, `code` ≤64, `address` ≤255 | Nullable `description` text. | Same fields. Code tenant-unique across states. |
| Floor | `floor_number` integer −32768..32767, `name` ≤255 | None. | Same fields. Number is unique within requested tenant warehouse. Warehouse ID comes from the route. |
| Shelf | `code` ≤64 | Nullable `description` text. | Same fields. Code unique within requested floor and tenant. Floor and warehouse IDs come from route. |
| Category | `name` ≤255 | Nullable `description` text. | Same fields. Name tenant-unique across states. |
| Part | `category_id` positive integer, `name` ≤255 | Nullable `oem_number`, `barcode` ≤100, `manufacturer`, `vehicle_make`, `vehicle_model` ≤255, `year_from`, `year_to` integers 1..9999, and text `description`. | Same fields. Validate merged year bounds `year_from <= year_to` if both are set, including one-sided PATCH. Category verified in tenant, with active category required for active parts. Non-null barcode unique within company. SKU and image are server-owned outside the metadata input. |
| Supplier | `name` ≤255, `code` ≤64, `phone` ≤255 | Nullable `contact_person`, `email`, `address` ≤255, and text `notes`. | Same fields. Code tenant-unique across states. |
| Terms | `part_id` positive integer, `unit_cost` decimal string | `lead_time_days` integer 0..4294967295 default 0, and `minimum_order_quantity` integer 1..4294967295 default 1. Cost is greater than zero and at most `999999999.999`, with at most three fractional places. Reject exponents, signs, separator formatting, and JSON numbers. | Only cost, lead time, and minimum quantity. Pair bound by the two route IDs. Currency is read-only company context. |
| Empty | None | No keys. | Only when selecting an explicit lifecycle route. |

Resolve linked IDs by constrained lookup after validating shape. With implicit binding, models and parameter names must match the declared URI. Use explicit relationship predicates where Laravel's inferred names would differ, including `Warehouse::warehouseFloors()` for `{floor}` and the pair lookup on `SupplierPart` for `{part}`. A valid part outside the requested supplier pair returns safe 404. A Purchasing Officer creating a link can select only a part visible in the active catalog and receives the same 404 for an inactive or missing part. Existing links stay available through the authorized supplier history contract. Keep `exists` and `unique` checks within the tenant. Tenant uniqueness checks and integrity-error mapping use the exact index, tenant, and current row exclusion when updating. A matched unique conflict returns 409 even if another request committed after validation. Composite FK restrictions are the backstop.

## Resource shapes

A record returns `{"data":{...}}`. Lists return `data` arrays and Laravel paginator `links` and `meta`, including `current_page`, `last_page`, `per_page`, and `total`. All seven resources return integer `id`, boolean `is_active`, and UTC ISO 8601 `created_at` and `updated_at`. Return nullable values as JSON null. Controllers use explicit resources and the declared 200/201 statuses. This route set has no deletes or bodyless success, since the updated state is useful for React. Existing APIs retain their existing 204s.

| Response | API Resource | Additional fields |
| --- | --- | --- |
| Warehouse | `WarehouseResource` | `name,code,address,description`. |
| Floor | `WarehouseFloorResource` | `warehouse_id,floor_number,name`. |
| Shelf | `ShelfResource` | `warehouse_floor_id,code,description`. Warehouse can be inferred from the scoped route. |
| Category | `CategoryResource` | `name,description`. |
| Part | `PartResource` | `category_id,name,sku,oem_number,barcode,manufacturer,vehicle_make,vehicle_model,year_from,year_to,description`. Exclude image path until the storage contract is approved. |
| Supplier | `SupplierResource` | `name,code,contact_person,phone,email,address,notes`. |
| Terms | `SupplierPartResource` | `supplier_id,part_id,unit_cost,currency,lead_time_days,minimum_order_quantity,is_procurement_eligible`. Unit cost has three fractional digits. The flag requires an active link, supplier, part, and active part category. Include bounded `supplier` summary `{id,name,code,is_active}` and `part` summary `{id,name,sku,is_active}` only in the relationship context. For a Purchasing Officer whose linked part is inactive or has an inactive category, return the part ID and null summary for historical rows. Reverse lookup requires the selected part to be visible in the catalog. |

Use the bound tenant's currency, never the subscription's currency. No payload returns other tenants, raw model fields, internal constraints, stack traces, or sensitive account/session data. For safe demos below, IDs and timestamps are illustrative.

### Create a warehouse

`POST /api/company/warehouses`

~~~json
{"name":"Central warehouse","code":"CENTRAL","address":"Amman","description":null}
~~~

~~~json
{"data":{"id":9,"name":"Central warehouse","code":"CENTRAL","address":"Amman","description":null,"is_active":true,"created_at":"2026-12-08T09:30:00Z","updated_at":"2026-12-08T09:30:00Z"}}
~~~

### Create a part

`POST /api/company/parts`

~~~json
{"category_id":4,"name":"Front brake pad","oem_number":"BP-052","barcode":null,"manufacturer":"Example Components","vehicle_make":"Example","vehicle_model":"Compact","year_from":2018,"year_to":2024}
~~~

~~~json
{"data":{"id":12,"category_id":4,"name":"Front brake pad","sku":"PART-01JQ9A6KTQ1E7TGM6F0S7X9V5K","oem_number":"BP-052","barcode":null,"manufacturer":"Example Components","vehicle_make":"Example","vehicle_model":"Compact","year_from":2018,"year_to":2024,"description":null,"is_active":true,"created_at":"2026-12-08T09:31:00Z","updated_at":"2026-12-08T09:31:00Z"}}
~~~

### Associate a supplier with a part

`POST /api/company/suppliers/8/parts`

~~~json
{"part_id":12,"unit_cost":"19.450","lead_time_days":0,"minimum_order_quantity":5}
~~~

~~~json
{"data":{"id":14,"supplier_id":8,"part_id":12,"unit_cost":"19.450","currency":"JOD","lead_time_days":0,"minimum_order_quantity":5,"is_active":true,"is_procurement_eligible":true,"supplier":{"id":8,"name":"Example Supplies","code":"EXAMPLE","is_active":true},"part":{"id":12,"name":"Front brake pad","sku":"PART-01JQ9A6KTQ1E7TGM6F0S7X9V5K","is_active":true},"created_at":"2026-12-08T09:32:00Z","updated_at":"2026-12-08T09:32:00Z"}}
~~~

### List and conflict responses

`GET /api/company/warehouses?is_active=1&search=central&per_page=15` returns the same Warehouse resource inside `data`, with standard Laravel paginator `links` and `meta`. A successful `PATCH /api/company/warehouses/9/activate` uses an empty JSON object and returns the Warehouse resource, including when it was already active.

~~~json
{"message":"The purchased warehouse limit has been reached.","code":"warehouse_limit_reached"}
~~~

~~~json
{"message":"This shelf contains stock.","code":"location_has_stock"}
~~~

~~~json
{"message":"The year to field must be greater than or equal to the year from field.","errors":{"year_to":["The year to field must be greater than or equal to the year from field."]}}
~~~

## Error catalogue

| Status | Contract |
| --- | --- |
| 401 | `unauthenticated` with the existing session response, including stale tenant sessions. |
| 403 | Existing `role_denied`, `permission_denied`, `password_change_required`, `company_inactive`, `subscription_inactive`, or existing account/warehouse policy denial where only the message is currently defined. Feature entitlements retain `feature_unavailable` for keys that use them. |
| 404 | `resource_not_found` for missing resources, invalid dynamic route segments, foreign-tenant IDs, or mismatched nested IDs where the Company JSON handler applies. |
| 409 Capacity | `warehouse_limit_reached`, `warehouse_limit_unavailable`, `part_limit_reached`, `part_limit_unavailable`. |
| 409 Lifecycle | `warehouse_inactive`, `floor_inactive`, `category_inactive`, `supplier_inactive`, `part_inactive` for prerequisites. Tenant-controlled deactivation uses the [dependency codes](milestone-03-business-rules.md#deactivation-dependency-matrix). |
| 409 Uniqueness | `warehouse_code_taken`, `floor_number_taken`, `shelf_code_taken`, `category_name_taken`, `part_barcode_taken`, `supplier_code_taken`, `supplier_part_exists`, `part_sku_generation_conflict`. Retained inactive records reserve their identities. Show the existing scoped link by its GET route to reactivate it. |
| 419 | Existing CSRF failure. Refresh CSRF/session state, then require explicit user resubmission. |
| 422 | Laravel's `message` and `errors` map for invalid structure, fields, object types, query, year range, or unsupported keys. |
| 429 | Honor `Retry-After` if returned. Existing auth throttling stays in effect. No new endpoint-specific limit is required for this proposal. |

## Test and Postman plan

Create `STOCKMIND_Warehouse.postman_collection.json` for the 18 hierarchy routes and `STOCKMIND_Catalog.postman_collection.json` for the 25 catalog/supplier routes, plus blank local environment templates with mutations off by default. Preserve the Auth, Platform and Company collections. Reuse the guard that permits mutation only when `allow_mutations=true` and the exact disposable loopback API matches the preflight-confirmed disposable MariaDB engine, port, schema, and data directory. Database identity is verified server-side by the launcher before any fixture changes. Use real Sanctum login, independent cookie jars, CSRF initialization, and only synthetic local accounts. Never export filled credentials, cookies, or an active environment. The established procedure is in the [Company verification handoff](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment).

For the academy demonstration, start the disposable fixture bridge, import the two collections and blank templates, set the verified disposable endpoint and local credentials, initialize CSRF, and sign in as Company Admin. Create a warehouse, ground floor, and shelf. Create a category and part, copy the returned server SKU, create a supplier, and use its available part list plus reverse lookup. Show a dependency conflict on a preseeded disposable case and the resulting active usage. Verify permitted assigned reads as a Warehouse Manager and supplier access as a Purchasing Officer. Sign out and stop the disposable environment. Use current generated fixture values and keep run exports private.

Cover all 43 methods and statuses. Use Laravel for request shapes, role/permission and session rules, parent/tenant scoping, inactive ancestors, state idempotency, case/collation uniqueness, block reasons and rollback. Use Newman for real HTTP happy paths and resource shapes plus representative invalid, cross-tenant, role, missing, mismatch, capacity, money precision, and repeated-state responses. Verify options route ordering and backward-compatible Company/Platform contracts. The [implementation plan](milestone-03-implementation-plan.md#verification-and-mariadb-concurrency) details independent connection races, final-state assertions, and run isolation. Phase 01 executes no new application tests.
