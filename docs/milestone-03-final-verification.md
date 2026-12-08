# STOCKMIND Milestone 03 final verification

Completed on 8 December 2026. Warehouse and Catalog Management is integrated into the Company Admin workspace. The local checkpoint is ready for owner approval.

| Phase | Completion evidence |
| --- | --- |
| 01 Business rules and API planning | PASS. Owner-approved tenant, lifecycle, capacity, monetary, and concurrency rules. [Business rules](milestone-03-business-rules.md) |
| 02 Warehouse backend | PASS. Warehouse, floor, and shelf contracts. [Warehouse API](warehouse-api.md) |
| 03 Catalog backend | PASS. Categories, parts, suppliers, and terms. [Catalog API](catalog-supplier-api.md) |
| 04 HTTP and contention | PASS. All 43 endpoints over HTTP, five Newman collections, and nine InnoDB contention scenarios. [Phase 04 evidence](milestone-03-phase-04-verification.md) |
| 05 React integration | PASS. All 43 browser-connected UI actions, plus 144 responsive checks in each of Chrome and Edge. [Phase 05 evidence and endpoint matrix](frontend-warehouse-catalog.md#endpoint-integration-matrix) |
| 06 Final integration and checkpoint preparation | PASS. The new runs and reviewed scope are recorded below. |

## Architecture and contract review

The runtime reported Laravel 12.74.0, PHP 8.2.12, and MariaDB 10.4.32. The source contains 25 Eloquent models, five roles, 46 registered permissions, and 29 migrations. The disposable MariaDB schema contained 33 tables after applying those migrations. The migration inventory identifies 25 business tables and eight framework tables including `migrations`. No schema changes were introduced in the milestone.

| Actual Artisan route group | Count |
| --- | ---: |
| Platform | 32 |
| Original Company Administration, including the warehouse options route | 32 |
| Warehouse, Floor, and Shelf | 18 |
| Category, Part, Supplier, and Supplier-Part | 25 |
| Authentication | 6 |
| Relevant total | 113 |

`php artisan route:list --path=api/company -v` returned 75 routes and `--path=api/platform -v` returned 32. `--path=api/auth -v` returned three. The other authentication entry points are `GET /sanctum/csrf-cookie`, `POST /login`, and `POST /logout`. The JSON manifest was compared against all 43 actual frontend service definitions, methods, concrete paths, and documented UI entry points. This review is distinct from Phase 05 browser coverage.

- **Storage.** Tenant resolution, the warehouse policy and effective permissions act before scoped warehouse, floor, and shelf access. Parent identities are fixed. Company Admin controls root creation and lifecycle. An assigned Warehouse Manager can perform approved metadata work under an active warehouse. The child-first transition guards read active children, positive stock, open orders and draft shipments or allocations according to location type. Existing employee assignments and historical references are preserved. The existing assignment options endpoint excludes inactive warehouses. Floors and shelves consume no seats and creating them writes no inventory balances.
- **Catalog and terms.** Categories require all referenced parts to be inactive before deactivation. Active parts belong to active categories and use an immutable server-generated `PART-` ULID. Only the tenant/SKU constraint triggers up to three generation attempts. Part and supplier lifecycle checks preserve stock, unfinished work and completed history. Supplier-part services resolve the tenant-bound exact pair and retain inactive pair identity. The resource separates stored activity from procurement eligibility. Unit cost uses exact `DECIMAL(12,3)` strings and company currency, and the lead-time and minimum-order fields are integers. Established order-line prices remain independent of current terms.
- **Purchased capacity.** `EmployeeCapacity` and warehouse/part writes use `SubscriptionCapacity` with the qualifying purchased snapshot. Only active resources count, and employee usage includes only the three employee roles. Explicit null is unlimited. Missing or malformed values block increases. Already-active records consume no extra seat and committed above-limit records remain active. Deactivation releases usage where allowed. Dashboard and plan usage share the count definitions. `OperationalWrite` takes company, actor and subscription locks first, then the domain services take resource locks in their defined order. The unchanged Phase 04 contention evidence remains applicable.
- **React.** The existing JavaScript, React Router, Vite, Axios, Context and Tailwind workspace is reused. Role and eligibility routing remain distinct from session and CSRF handling. Controlled forms and explicit lifecycle dialogs use the real API. Shared hooks cancel stale reads, prevent duplicate writes, and preserve explicit resubmission. URL-backed server pagination, bounded selectors, decimal strings and noneditable SKU are preserved. Module routes and the charts use separate chunks. [React frontend and full endpoint matrix](frontend-warehouse-catalog.md)

## Newly executed regressions

| Check | Actual result |
| --- | --- |
| `php artisan test --compact` with empty SQLite `:memory:` preflight | SQLite 3.39.2. 90 passed, 1,525 assertions, zero failures or skips, 6.43 seconds. |
| `php artisan migrate --force --no-interaction` then `php artisan test --compact` on the separate verified regression schema | MariaDB 10.4.32. 90 passed, 1,460 assertions, zero failures or skips, 11.50 seconds. |
| Focused loopback HTTP smoke | 33 requests passed using real Sanctum cookies and CSRF. Verified guest and post-logout 401, tenant-scoped hierarchical 404, paginated Warehouse and Catalog families, exact supplier terms, real SKU, matching active usage and Dashboard counts, and inactive exclusion from assignment options. |
| Postman static import audit | All five JSON collections loaded through the installed Postman Collection SDK. All five have dynamic request addresses and default mutation opt-out. Private environment values were blank. Warehouse and Catalog also verify the database proof before mutating. The full Newman runs are retained below. |
| `npm.cmd run lint` | Passed with zero warnings or errors. |
| `npm.cmd run build` | Passed with Vite 8.4.0, 2,977 transformed modules and no warnings. Rebuilt with the normal project configuration after running the isolated preview. |
| `git diff --check` | Passed. Git reported existing worktree line-ending conversion notices. The index was empty. |

The first MariaDB test launch exposed the suite's need for existing tables on MariaDB. It ran against a confirmed new disposable schema and produced missing-table errors. After applying the existing migrations there, the full suite passed. The regression subprocess kept the existing local Laravel encryption configuration. The isolated browser and HTTP server generated a separate runtime key. Expected smoke statuses for logout and password writes were corrected in the temporary harness after checking their implemented controllers. Phase 06 required no application code corrections.

### Retained results

The unchanged Phase 04 suite passed 548 Newman requests and 996 assertions with no failures, skips, or runtime errors. Auth ran 21/36, Platform 65/141, Company 168/295, Warehouse 147/254, and Catalog 147/270 requests/assertions. The nine genuine InnoDB contention cases and Phase 05's 43 browser-connected endpoint results and 288 responsive checks remain prior evidence. Postman Desktop interaction remains a manual owner check.

### Focused browser and accessibility results

- **Chrome 158.0.8127.108** passed Company login and Dashboard, warehouse details, floor and shelf navigation, categories, parts and full SKU, supplier terms and reverse lookup, assignments, subscription usage, notifications, profile, session restoration and logout. Chrome created a disposable warehouse, observed the next warehouse creation return 409 at capacity, and deactivated the warehouse to release the seat. Direct navigation to a missing part returned 404.
- **Chrome access and throttle** passed Super Admin Dashboard, Companies, Users and logout. A restricted Company Admin reached Account Status and Subscription, and an operational URL redirected to Account Status. A Warehouse Manager completed the required temporary-password change and could reach Account Status, with Company Admin pages guarded. Five invalid current-password validations on one dedicated disposable account produced 422, then its sixth submission returned real HTTP 429. The UI displayed its rate-limit message and kept the submit button disabled. Existing 419 token refresh without mutation replay and network retry behavior were reviewed in source and retain their Phase 05 browser evidence.
- **Edge 158.0.4370.61** passed the Company read and session-restoration workflow, and seven representative visual checks. These covered storage at 1440 px, supplier detail at 1024 px, a part form at 768 px, the full mobile SKU at 390 px, Account Status at desktop and mobile, and a mobile form dialog. English LTR, Arabic RTL, light, and dark appeared in the sample. Checked page width and action bounds, readable status and identifiers, associated labels, labeled navigation, Escape, visible focus and restoration. Inspected the mobile Account Status screenshot. No screen-reader audit or formal contrast conformance measurement was performed.
- Zero application console errors and zero uncaught browser exceptions were recorded in both browsers. Coverage was focused and used the installed Chromium-based browsers.

### Production bundle measured

The isolated browser-verified output contained the following chunks. The ordinary rebuild kept the same rounded sizes except Catalog gzip rounded to 0.37 kB. Vite hashes differ with the API URL configuration.

| Generated asset in browser build | kB | Gzip kB |
| --- | ---: | ---: |
| `index-Dit_0A_f.js` | 450.53 | 139.22 |
| `CompanyWorkspace-CDccD500.js` | 30.13 | 8.16 |
| `WarehousePages-BZi6bPkF.js` | 7.15 | 2.42 |
| `CategoryPage-Ca43UJ60.js` | 0.86 | 0.51 |
| `PartPages-C5DytAtC.js` | 6.21 | 2.60 |
| `SupplierPages-n10ZU6a2.js` | 2.64 | 1.15 |
| `catalog-D8gDvrMl.js` | 1.01 | 0.36 |
| `SupplierTerms-BslvDRlV.js` | 3.31 | 1.31 |
| `MetadataRecords-DhDca4nG.js` | 11.35 | 4.44 |
| `BarChart-BQuyzJoo.js` | 419.76 | 119.06 |
| `index-Br5Nq9yB.css` | 33.26 | 8.24 |

### Bounded performance review

A temporary disposable router counted actual Laravel SQL query events without storing SQL text, parameters, or session data. The loopback client measured 22 ordinary authenticated read samples from 127 to 183 ms. These times include the local PHP server, Laravel middleware and session, serialization and transfer. They describe the small fixture only.

| View | Rows returned with page size 1 and 15 | SQL queries per request in both samples |
| --- | --- | ---: |
| Warehouses | 1, 7 | 19 |
| Floors | 1, 3 | 23 |
| Shelves | 1, 3 | 24 |
| Categories | 1, 1 | 19 |
| Part search | 1, 5 | 19 |
| Suppliers | 1, 3 | 21 |
| Supplier parts | 1, 1 | 26 |
| Reverse supplier terms | 1, 1 | 27 |
| Dashboard | Resource | 27 |
| Plan usage | Resource | 24 |
| Category detail, used by the part list | Resource | 19 |

The samples with multiple returned rows had stable SQL counts. The two terms fixtures had one matching row each. Source review confirms eager loading of their bounded relations. Laravel list endpoints paginate server-side. The existing Part list additionally resolves one category name per distinct visible category ID under the current contract, caches per mount, and limits concurrent reads to eight. That fan-out can still grow on a mixed-category page. Searches using substring matching and the shared initial JavaScript chunk remain performance considerations for larger data volumes. No production-scale conclusions were drawn.

## Academy demonstration

| Topic | Source |
| --- | --- |
| Actual API routes and middleware | [`routes/stockmind-operations-api.php`](../backend/routes/stockmind-operations-api.php) |
| Warehouse endpoint, service, request and resource | [`WarehouseController`](../backend/app/Http/Controllers/Api/Company/WarehouseController.php), [`WarehouseService`](../backend/app/Services/Company/Operations/WarehouseService.php), [`WarehouseCatalogMutation`](../backend/app/Http/Requests/Company/WarehouseCatalogMutation.php), [`WarehouseResource`](../backend/app/Http/Resources/Company/WarehouseResource.php) |
| Parts, SKU and shared purchased limits | [`PartController`](../backend/app/Http/Controllers/Api/Company/PartController.php), [`PartService`](../backend/app/Services/Company/Operations/PartService.php), [`PartSku`](../backend/app/Services/Company/Operations/PartSku.php), [`SubscriptionCapacity`](../backend/app/Services/SubscriptionCapacity.php) |
| Supplier terms entry point | [`SupplierPartController`](../backend/app/Http/Controllers/Api/Company/SupplierPartController.php), [`SupplierPartService`](../backend/app/Services/Company/Operations/SupplierPartService.php) |
| React calls and form | [Warehouse API service](../frontend/src/services/warehouses.js), [Catalog API service](../frontend/src/services/catalog.js), [`PartForm` in `PartPages.jsx`](../frontend/src/pages/company/operations/PartPages.jsx) |
| Runnable Postman walkthroughs | [Warehouse collection](../backend/postman/STOCKMIND_Warehouse.postman_collection.json), [Catalog collection](../backend/postman/STOCKMIND_Catalog.postman_collection.json), [isolated Postman guide](warehouse-catalog-postman-guide.md) |

1. **Create Warehouse.** `WarehouseForm` submits validated supported fields via `warehouses.create`, the operations adapter and credentialed Axios. `POST /api/company/warehouses` applies Sanctum, tenant session, eligibility, role and `company.warehouses.manage` middleware. `WarehouseCatalogMutation` validates metadata. `WarehouseController::store` delegates to `WarehouseService::create`, which rechecks authority under `OperationalWrite::runForOperations` and uses `SubscriptionCapacity::requireWarehouseSeat` to check the locked purchased snapshot. Eloquent writes the active Warehouse in MariaDB and `WarehouseResource` responds with 201. React navigates to the new detail and refreshes floor data and capacity.
2. **Create Part.** `PartForm` uses a paginated category picker and calls `parts.create`. The authenticated route requires `company.parts.manage`. `WarehouseCatalogMutation` admits supported metadata and category ID. `PartController::store` delegates to `PartService::create`, which locks and verifies the category, checks `SubscriptionCapacity::requirePartSeat`, and issues an immutable SKU through `PartSku::generate`. Eloquent and the tenant-scoped MariaDB constraints persist the active part. The `PartResource` response supplies the SKU to `PartDetails` with updated usage.
3. **Associate Supplier and Part.** `SupplierPartManagement` collects a part ID and a decimal string. `supplierParts.create` posts through Axios to `/api/company/suppliers/{supplier}/parts`. Tenant binding and supplier manage plus part view permissions precede `WarehouseCatalogMutation`. `SupplierPartController::store` delegates to `SupplierPartService::create`, which rechecks eligibility, locks category, part and supplier, checks exact pair identity, and persists the decimal string through Eloquent. `SupplierPartResource` returns 201 with the original precision, currency and eligibility. The supplier terms list refreshes. An existing pair returns 409 and can be reopened from the dialog.

## Database, worktree and checkpoint

`main`, `HEAD` and the local `origin/main` reference were audited at `6506c47b51bc40378445564d9f1f49d1a3aca521`. The local reference has zero ahead/behind commits. It describes the last local tracking state. No remote verification was performed.

The dry checkpoint scope contains **86 paths**, of which 84 are full-file Milestone 03 paths and 2 contain mixed hunks. Phase 06 changed only `README.md` and this report. Keep the six Milestone 02 visual-polish changes in a separate local commit after owner approval. The four full-file polish paths are `frontend/src/locales/company.js`, `frontend/src/pages/auth/AuthPages.jsx`, `frontend/src/pages/company/EmployeeDetails.jsx`, and `frontend/src/pages/company/EmployeeForm.jsx`. In `frontend/src/index.css` the Account Status and existing Company spacing styles are polish, while the operations styles are Milestone 03. In `frontend/src/pages/company/Dashboard.jsx` the chart layout class is polish, while the active-count labels and links are Milestone 03. Review the split patches after approval, with the polish commit first if both are requested. Leave the owner's `docs/milestone-01-study-guide.md` outside both checkpoints.

The proposed Milestone 03 commit message is `feat: complete STOCKMIND warehouse and catalog management`. The Git index is empty. No files were staged, committed, or pushed.

Repository checks found no probable secret values in scope. All five Postman templates export empty credential and proof values. `.gitignore` excludes active environment files, database files, logs, dependencies, and frontend build output in their relevant locations. Private Postman exports, temporary credentials, browser profiles, and verification artifacts are excluded from the proposed manifest.

The browser and HTTP server used a dedicated schema and a verified MariaDB data directory on loopback port 13406, with separate regression data on the same test-owned server. Original protected fixture hashes for inventory, procurement, shipments, and warehouse assignments were preserved. The temporary fixture credential file was removed, both schemas were dropped, and the test database, HTTP, Vite and browser debugging listeners were stopped. The development database and XAMPP services were preserved. Inert test data directories, logs, browser profiles, and screenshots remain outside the repository.

<details>
<summary>Exact proposed Milestone 03 checkpoint path list</summary>

```text
README.md
backend/app/Http/Controllers/Api/Company/CategoryController.php
backend/app/Http/Controllers/Api/Company/PartController.php
backend/app/Http/Controllers/Api/Company/ShelfController.php
backend/app/Http/Controllers/Api/Company/SupplierController.php
backend/app/Http/Controllers/Api/Company/SupplierPartController.php
backend/app/Http/Controllers/Api/Company/WarehouseController.php
backend/app/Http/Controllers/Api/Company/WarehouseFloorController.php
backend/app/Http/Middleware/EnsureWarehouseAccess.php
backend/app/Http/Requests/Company/CompanyQuery.php
backend/app/Http/Requests/Company/WarehouseCatalogMutation.php
backend/app/Http/Resources/Company/CategoryResource.php
backend/app/Http/Resources/Company/PartResource.php
backend/app/Http/Resources/Company/ShelfResource.php
backend/app/Http/Resources/Company/SupplierPartResource.php
backend/app/Http/Resources/Company/SupplierResource.php
backend/app/Http/Resources/Company/WarehouseFloorResource.php
backend/app/Http/Resources/Company/WarehouseResource.php
backend/app/Services/Company/OperationalWrite.php
backend/app/Services/Company/Operations/CategoryService.php
backend/app/Services/Company/Operations/LocationDependencies.php
backend/app/Services/Company/Operations/LocationMetadata.php
backend/app/Services/Company/Operations/PartService.php
backend/app/Services/Company/Operations/PartSku.php
backend/app/Services/Company/Operations/ShelfService.php
backend/app/Services/Company/Operations/SupplierPartService.php
backend/app/Services/Company/Operations/SupplierService.php
backend/app/Services/Company/Operations/WarehouseFloorService.php
backend/app/Services/Company/Operations/WarehouseService.php
backend/app/Services/Company/PlanUsageService.php
backend/app/Services/EmployeeCapacity.php
backend/app/Services/SubscriptionCapacity.php
backend/app/Services/WarehouseAccessService.php
backend/app/Support/UniqueKey.php
backend/postman/STOCKMIND_Catalog.postman_collection.json
backend/postman/STOCKMIND_Catalog_Local.postman_environment.json
backend/postman/STOCKMIND_Company.postman_collection.json
backend/postman/STOCKMIND_Warehouse.postman_collection.json
backend/postman/STOCKMIND_Warehouse_Local.postman_environment.json
backend/routes/api.php
backend/routes/stockmind-operations-api.php
backend/scripts/stockmind-operations-concurrency.php
backend/scripts/stockmind-operations-newman.cjs
backend/scripts/stockmind-operations-test-router.php
backend/scripts/stockmind-operations-test-support.php
backend/scripts/stockmind-warehouse-contention-worker.php
backend/tests/Feature/Company/CatalogApiTest.php
backend/tests/Feature/Company/CompanyApiTest.php
backend/tests/Feature/Company/WarehouseApiTest.php
backend/tests/Unit/SubscriptionCapacityTest.php
docs/authorization.md
docs/catalog-supplier-api.md
docs/company-admin-api.md
docs/frontend-warehouse-catalog.md
docs/milestone-03-business-rules.md
docs/milestone-03-final-verification.md
docs/milestone-03-implementation-plan.md
docs/milestone-03-phase-04-verification.md
docs/react-warehouse-catalog-handoff.md
docs/warehouse-api.md
docs/warehouse-catalog-api-plan.md
docs/warehouse-catalog-postman-guide.md
frontend/src/components/ListPage.jsx
frontend/src/components/ui.jsx
frontend/src/context/Preferences.jsx
frontend/src/index.css  [Milestone 03 hunks only]
frontend/src/layouts/CompanyLayout.jsx
frontend/src/locales/operations.js
frontend/src/pages/company/CompanyWorkspace.jsx
frontend/src/pages/company/Dashboard.jsx  [Milestone 03 hunks only]
frontend/src/pages/company/WarehouseAssignments.jsx
frontend/src/pages/company/operations/CategoryPage.jsx
frontend/src/pages/company/operations/MetadataRecords.jsx
frontend/src/pages/company/operations/OperationsUI.jsx
frontend/src/pages/company/operations/PartPages.jsx
frontend/src/pages/company/operations/RecordForm.jsx
frontend/src/pages/company/operations/RecordPicker.jsx
frontend/src/pages/company/operations/SupplierPages.jsx
frontend/src/pages/company/operations/SupplierTerms.jsx
frontend/src/pages/company/operations/WarehousePages.jsx
frontend/src/pages/company/operations/fields.js
frontend/src/pages/company/operations/listOptions.js
frontend/src/services/catalog.js
frontend/src/services/operations.js
frontend/src/services/warehouses.js
frontend/src/utils/errors.js
```

</details>

## Milestone 04 Inventory Management handoff

`Inventory` is the tenant-owned balance table with an unsigned quantity and a unique company/part/shelf identity. It relates to `Company`, `Part`, and `Shelf`. The shelf's floor and warehouse relationships support scoped warehouse, shelf and part views. Tenant-composite foreign keys protect references, and the reverse shelf index supports location queries. `StockMovement` provides append-oriented history with `MovementType` and `IssueReason`, before and after quantities, actor and timestamp, source and destination shelves, reversal links, and an optional unique shipment allocation. A tenant-scoped idempotency key and indexes on part, movement type and both locations already exist. [Inventory migration](../backend/database/migrations/2026_12_03_230019_create_inventory_table.php) · [Stock movement migration](../backend/database/migrations/2026_12_03_230020_create_stock_movements_table.php)

Reuse existing `company.inventory.view`, `receive`, `issue`, `transfer`, and `adjust` permissions with effective role ceilings. `TenantContext`, tenant-scoped binding, `WarehouseAccessService`, and operational warehouse checks provide ownership, assignment and active-location validation. Every stock-changing transaction should acquire the company lock first through the existing writer, then take actor and qualifying subscription locks, followed by resource locks in a deterministic order coordinated with the catalog and location writers. Multi-location transfers need a stable warehouse → floor → shelf order across both sides. Lock the relevant balance keys before reading and changing quantities, including a race-safe missing row path. Validate nonnegative results, update balances and record the movement atomically, and preserve idempotency across retries. The company lock also serializes these writes with Milestone 03 deactivation and dependency checks. [Authorization](authorization.md) · [Operational writer](../backend/app/Services/Company/OperationalWrite.php)

Owner decisions for planning include how often an opening balance is permitted, who can perform manual receipts, the boundary with shipment receiving, issue and adjustment reasons, transfer authorization at both locations, quantity ceilings, reversal and backdating semantics, idempotency conflicts, and the visibility of archived locations in reads. Plan focused regressions for negative stock prevention, simultaneous issues and transfers, duplicate idempotency keys, scoped reports, and stock writes racing with deactivation. Inventory implementation remains pending the next milestone.
