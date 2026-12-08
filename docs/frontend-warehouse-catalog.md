# STOCKMIND Warehouse and Catalog frontend

The existing Company Admin workspace provides Warehouse, Categories, Auto parts, and Suppliers in the navy sidebar. Each module loads as a lazy route group inside `CompanyWorkspace`. `CompanyRoute` requires the Company Admin role, enforces temporary password changes, and preserves Platform and employee destinations. `CompanyOperationalRoute` and `CompanyLayout` use the backend's `operations_allowed` value. Restricted Company Admin sessions retain their existing account and billing links. Company Admin permissions are fixed in the 46-key registry. `/api/auth/me` does not expose an employee's effective permission set, so employee workspaces remain deferred.

## Routes and components

| Browser route under `/company` | Components and actions |
| --- | --- |
| `/warehouses`, `/warehouses/new`, `/warehouses/:warehouse`, `/warehouses/:warehouse/edit` | `WarehouseList`, `WarehouseForm` and `WarehouseDetails` cover search, filters, metadata, status and purchased capacity. `FloorManagement` lists floors and creates signed floor numbers under the selected warehouse. |
| `/warehouses/:warehouse/floors/:floor` | `FloorDetails` shows the warehouse and floor state and provides editing and lifecycle actions. `ShelfManagement` lists and manages shelf metadata under the complete parent chain. |
| `/categories` | `CategoryPage` lists categories and uses `MetadataRecords` for detail, create, edit, and status dialogs. |
| `/parts`, `/parts/new`, `/parts/:part`, `/parts/:part/edit` | `PartList`, `PartForm` and `PartDetails` handle identifiers, paginated category selection, vehicle years, immutable SKU, and purchased capacity. |
| `/parts/:part/suppliers` | `PartSupplierLookup` lists authorized supplier terms on demand. |
| `/suppliers`, `/suppliers/new`, `/suppliers/:supplier`, `/suppliers/:supplier/edit` | `SupplierList`, `SupplierForm` and `SupplierDetails` cover contact and business data. `SupplierPartManagement` lists and manages related terms, including reopening an existing pair after a duplicate conflict. |

The module files live in `frontend/src/pages/company/operations/`. `services/warehouses.js` and `services/catalog.js` declare each operation explicitly over the shared client in `services/operations.js` and `services/api.js`. Axios retains `VITE_API_URL`, JSON response expectations, credentialed Sanctum cookies, and XSRF behavior. `OperationsList` uses the established `ListPage` for URL-backed search, sorting, filters, and bounded server pagination. `useResource` cancels superseded reads. Part responses have a category ID and the list resolves category names only for distinct IDs on visible pages, caching names for the current list mount and limiting supplemental fetches to eight at a time.

`RecordPicker` pages and searches the actual related endpoints. A part form retains its current category including an inactive historical choice, and filters new choices based on the part's activity. Supplier-part creation requests active parts. `RecordForm` sends allowlisted fields and only changed fields on metadata updates. It keeps values after rejected requests and prevents duplicate submission.

`Capacity` reads `/api/company/plan-usage` and displays finite, exhausted, above-limit, unlimited, and unknown states using `CapacityDetails`. Warehouse and part detail transitions re-read usage, and navigation to their lists, Dashboard or Subscription reads current data. Dashboard links show active warehouse and part counts. Existing employee assignments still use `GET /api/company/warehouses/options` for active choices and display retained inactive assignments separately.

Lifecycle writes require confirmation. Warehouse and floor dialogs explain child-first deactivation, and failed writes keep the record available with localized conflicts from `utils/errors.js`. Terms use a text input and preserve decimal digits from React through JSON to the API. Stored link status is displayed separately from procurement eligibility. API currency is rendered alongside the exact three-decimal cost. The UI supports 401, operational 403 redirection, 404, localized 409 errors, 419 token refresh with explicit resubmission, 422 field errors, 429 retry windows, and network read retry.

New locale strings live in `locales/operations.js`. `Preferences` applies RTL or LTR and light or dark theme tokens. Storage codes, SKU, barcode, and decimal values use isolated text direction. Forms wrap into one column on small screens. Wide tables scroll inside their labeled table regions. The mobile part list keeps the full SKU beneath the part name within the first column. Shared dialogs provide labels, Escape dismissal, and trigger focus restoration.

## Request lifecycles

### Create a warehouse

1. `WarehouseForm` renders `RecordForm` with `warehouseFields` for name, code, address, and optional description. `Capacity` reads the current plan usage.
2. Submitting calls `warehouses.create` through `operations.create` and credentialed Axios at `POST /api/company/warehouses`. Tenant identity comes from the authenticated session.
3. `routes/stockmind-operations-api.php` selects `WarehouseController::store`. Sanctum, the active account and tenant-session gates, password-change and operational eligibility, Company Admin role and `company.warehouses.manage` guard the route. `WarehouseCatalogMutation` validates the JSON.
4. `WarehouseService::create` uses `OperationalWrite::runForOperations` and the warehouse policy. The company-first transaction rechecks access and `SubscriptionCapacity::requireWarehouseSeat` reads the purchased snapshot and active count. Eloquent inserts an active warehouse, and MariaDB enforces the per-company code constraint.
5. `WarehouseResource` returns 201 and the new record under `data`. React navigates to its real ID, refreshes the detail, floor list, and plan usage, and shows confirmation. A 409 keeps the filled form available.

### Create a part

1. `PartForm` uses `RecordPicker` on `categories.list`. `RecordForm` groups safe metadata and checks the year pair. SKU is generated by the server.
2. `parts.create` sends `POST /api/company/parts` through shared Axios. The operations route authorizes Company Admin and `company.parts.manage`. `WarehouseCatalogMutation` validates the category ID, barcode, supported metadata, and year fields.
3. `PartController::store` calls `PartService::create`. The locked transaction checks the same-tenant active category and uses `SubscriptionCapacity::requirePartSeat`. `PartSku` generates a `PART-` ULID. Eloquent and MariaDB enforce tenant/part integrity and unique identifiers. Confirmed SKU index collisions retry in a fresh transaction with a new SKU, up to three attempts.
4. `PartResource` returns 201 with the persisted SKU. `PartDetails` presents it with Copy SKU and current capacity. Later edits omit SKU and status fields.

### Associate a supplier with a part

1. In `SupplierPartManagement`, `RecordPicker` searches the bounded part list. `purchasingFields` takes cost as a string with up to three decimals and integer lead time and minimum quantity.
2. `supplierParts.create` sends `POST /api/company/suppliers/{supplier}/parts` through shared Axios. The route requires supplier management plus part view, binds the supplier in tenant scope, and uses `WarehouseCatalogMutation` to validate the body.
3. `SupplierPartController::store` calls `SupplierPartService::create`. The transaction rechecks role, permissions, and subscription, locks category, part and supplier, and verifies active parents. MariaDB stores the exact cost in `DECIMAL(12,3)` and enforces the unique pair across both link states.
4. `SupplierPartResource` returns 201 with three fractional digits, company currency, and procurement eligibility. The modal closes and Supplier Details refreshes its terms list. A 409 duplicate displays Open existing relationship, reads the original link, and offers activation when it is eligible.

## Endpoint integration matrix

Expected responses are the successful HTTP status and resource type. Browser results are recorded independently of service and UI implementation.

| Method | URI | API service | React component | User action | Expected response | Service | UI | Browser |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| GET | `/api/company/warehouses` | `warehouses.list` | `WarehouseList` | Open Warehouses | 200 Warehouse page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/warehouses` | `warehouses.create` | `WarehouseForm` | Submit Create warehouse | 201 Warehouse | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/warehouses/{warehouse}` | `warehouses.get` | `WarehouseDetails` | Open a warehouse | 200 Warehouse | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}` | `warehouses.update` | `WarehouseForm` | Save edited warehouse metadata | 200 Warehouse | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/activate` | `warehouses.activate` | `WarehouseDetails` | Confirm Activate | 200 Warehouse | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/deactivate` | `warehouses.deactivate` | `WarehouseDetails` | Confirm Deactivate | 200 Warehouse | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/warehouses/{warehouse}/floors` | `floors.list` | `FloorManagement` | Open a warehouse | 200 Floor page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/warehouses/{warehouse}/floors` | `floors.create` | `FloorManagement` | Submit Create floor | 201 Floor | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/warehouses/{warehouse}/floors/{floor}` | `floors.get` | `FloorDetails` | Open a floor from the warehouse | 200 Floor | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/floors/{floor}` | `floors.update` | `FloorDetails` | Save Edit floor | 200 Floor | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/floors/{floor}/activate` | `floors.activate` | `FloorDetails` | Confirm Activate | 200 Floor | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/floors/{floor}/deactivate` | `floors.deactivate` | `FloorDetails` | Confirm Deactivate | 200 Floor | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | `shelves.list` | `ShelfManagement` | Open a floor | 200 Shelf page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | `shelves.create` | `ShelfManagement` | Submit Create shelf | 201 Shelf | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | `shelves.get` | `ShelfManagement` | Open a shelf by code | 200 Shelf | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | `shelves.update` | `ShelfManagement` | Save Edit shelf | 200 Shelf | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/activate` | `shelves.activate` | `ShelfManagement` | Confirm Activate | 200 Shelf | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/deactivate` | `shelves.deactivate` | `ShelfManagement` | Confirm Deactivate | 200 Shelf | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/categories` | `categories.list` | `CategoryPage` | Open Categories | 200 Category page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/categories` | `categories.create` | `CategoryPage` | Submit Create category | 201 Category | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/categories/{category}` | `categories.get` | `CategoryPage` | Open the category by name | 200 Category | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/categories/{category}` | `categories.update` | `CategoryPage` | Save Edit category | 200 Category | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/categories/{category}/activate` | `categories.activate` | `CategoryPage` | Confirm Activate | 200 Category | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/categories/{category}/deactivate` | `categories.deactivate` | `CategoryPage` | Confirm Deactivate | 200 Category | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/parts` | `parts.list` | `PartList` | Open Auto parts | 200 Part page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/parts` | `parts.create` | `PartForm` | Choose a category and submit Create part | 201 Part | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/parts/{part}` | `parts.get` | `PartDetails` | Open a part and read its SKU | 200 Part | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/parts/{part}` | `parts.update` | `PartForm` | Save edited part metadata | 200 Part | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/parts/{part}/activate` | `parts.activate` | `PartDetails` | Confirm Activate | 200 Part | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/parts/{part}/deactivate` | `parts.deactivate` | `PartDetails` | Confirm Deactivate | 200 Part | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/suppliers` | `suppliers.list` | `SupplierList` | Open Suppliers | 200 Supplier page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/suppliers` | `suppliers.create` | `SupplierForm` | Submit Create supplier | 201 Supplier | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/suppliers/{supplier}` | `suppliers.get` | `SupplierDetails` | Open a supplier | 200 Supplier | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/suppliers/{supplier}` | `suppliers.update` | `SupplierForm` | Save edited supplier metadata | 200 Supplier | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/suppliers/{supplier}/activate` | `suppliers.activate` | `SupplierDetails` | Confirm Activate | 200 Supplier | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/suppliers/{supplier}/deactivate` | `suppliers.deactivate` | `SupplierDetails` | Confirm Deactivate | 200 Supplier | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/suppliers/{supplier}/parts` | `supplierParts.list` | `SupplierPartManagement` | Open a supplier | 200 SupplierPart page | Implemented | Connected | Verified in Chrome |
| POST | `/api/company/suppliers/{supplier}/parts` | `supplierParts.create` | `SupplierPartManagement` | Choose a part and save the relationship | 201 SupplierPart | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/suppliers/{supplier}/parts/{part}` | `supplierParts.get` | `SupplierPartManagement` | Open linked part details within the supplier | 200 SupplierPart | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/suppliers/{supplier}/parts/{part}` | `supplierParts.update` | `SupplierPartManagement` | Save Edit purchasing terms | 200 SupplierPart | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/suppliers/{supplier}/parts/{part}/activate` | `supplierParts.activate` | `SupplierPartManagement` | Confirm Activate on the stored link | 200 SupplierPart | Implemented | Connected | Verified in Chrome |
| PATCH | `/api/company/suppliers/{supplier}/parts/{part}/deactivate` | `supplierParts.deactivate` | `SupplierPartManagement` | Confirm Deactivate on the stored link | 200 SupplierPart | Implemented | Connected | Verified in Chrome |
| GET | `/api/company/parts/{part}/suppliers` | `parts.suppliers` | `PartSupplierLookup` | Select View part suppliers from Part Details | 200 SupplierPart page | Implemented | Connected | Verified in Chrome |

## Phase 05 verification

Phase 05 passed on 8 December 2026. These are new frontend results. Laravel, Newman and contention results in the [Phase 04 report](milestone-03-phase-04-verification.md) remain historical evidence.

| Check | Observed result |
| --- | --- |
| `npm.cmd run lint` | Passed with zero errors or warnings. |
| `npm.cmd run build` | Passed for the isolated browser preview and again with the normal project configuration. Initial JavaScript was 450.53 kB, or 139.22 kB gzip. CSS was 33.26 kB, or 8.24 kB gzip. Warehouse (7.15 kB), Categories (0.86 kB), Parts (6.21 kB), and Suppliers (2.64 kB) remained lazy entry chunks with shared form and terms chunks. |
| Chrome 158.0.8127.108 connected workflows | Successful browser-triggered Laravel responses for all 43 endpoints in the matrix. Verified list filtering, warehouse capacity conflict, nested storage lifecycle, child-first conflicts, category dependency, generated and immutable SKU, real clipboard copy, part capacity conflict, supplier lifecycle, exact decimal terms, duplicate recovery, and reverse lookup. |
| Capacity and assignments | Chrome exercised available, exhausted, unlimited, missing, invalid, and above-limit Warehouse and Part usage. A new active warehouse appeared in employee assignment options. After assignment and deactivation, it stayed on the employee with an inactive badge and disappeared from active choices. Removing it restored the original assignment fixture set. |
| Account and errors | Chrome exercised Company Dashboard, Employees, permissions, assignments, Subscription, Payments, Notifications, Settings, Profile and Account Status. It verified 401 redirect, real restricted-account 403 and route guards, missing detail 404, localized 409, 422 field feedback, 419 refresh and explicit resubmission, network Retry, session restoration, restricted billing, and the temporary-password gate. |
| Platform regression | Chrome exercised Super Admin login, Dashboard, Companies, Users, Notifications, Profile, Company route redirection and logout. |
| Chrome and Edge 158.0.4370.61 layout | 144 checks per browser on nine pages at 1440, 1024, 768 and 390 px in English and Arabic, light and dark. No page-wide overflow or clipped page actions. Both browsers passed mobile drawer navigation, form label association, Escape dismissal and focus restoration. Final runs recorded zero uncaught exceptions and zero application console errors. |

During verification, the mobile RTL table clipped the SKU in the scroll viewport and the capacity bar used the browser's default green. The SKU now fits below the part name on mobile, and the bar uses the app's blue theme token. The final lint and browser runs used these corrections. No backend integration defect required a PHP correction.

The [isolated test fixture support](../backend/scripts/stockmind-operations-test-support.php) and [proof router](../backend/scripts/stockmind-operations-test-router.php) allowed real browser access only after preflight confirmed the disposable MariaDB 10.4.32 schema, test data directory and port, Laravel environment, and database sessions and cache. Browser commands used Vite preview at `http://127.0.0.1:15174` and Laravel at `http://127.0.0.1:18081`. The protected hashes for inventory, operational history, and assignments matched their pre-run values. The supervisor removed the private fixture file, dropped the disposable schema and stopped MariaDB. The test HTTP server, Vite preview, and browser debugging ports were closed. Stopped server files, browser profiles, screenshots, and sanitized verification logs remain in temporary directories outside the repository.

- **Added** `services/{operations,warehouses,catalog}.js`, `locales/operations.js`, the `pages/company/operations/` modules and this guide.
- **Updated** `components/{ListPage,ui}.jsx`, `context/Preferences.jsx`, `layouts/CompanyLayout.jsx`, `pages/company/{CompanyWorkspace,Dashboard,WarehouseAssignments}.jsx`, `utils/errors.js` and `index.css`.
- **Safety** `git diff --check` passed and the index is empty. Development records, schema, backend source, existing Postman files, dependency definitions and owner work were preserved. `main` remains at `6506c47b51bc40378445564d9f1f49d1a3aca521`. No commit or push was made.
- **Remaining limits** The existing 429 retry behavior was reviewed in source. A live browser 429 was outside the executed matrix. Accessibility evidence covers the focused checks in the table. Employee operational dashboards, image uploading, inventory and purchasing workflows remain deferred.

The implementation is ready for Phase 06 verification and checkpoint work when the owner starts that phase.
