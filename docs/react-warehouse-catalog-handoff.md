# STOCKMIND React Warehouse and Catalog handoff

Phase 05 uses the implemented [Warehouse API](warehouse-api.md) and [Catalog and Supplier API](catalog-supplier-api.md). This handoff adds the frontend integration choices and one index of the 43 operations. The existing [Company Admin React handoff](react-company-handoff.md) remains the reference for session handling and shared components.

## Session, routing, and permissions

Reuse `frontend/src/services/api.js` for credentialed Axios requests, first-party XSRF, and the existing session-recovery events. Use `useAuth` and `CompanyOperationalRoute` to require the eligible Company Admin workspace. Keep the existing Company-only shell guard on `/company/*`. Employees can hold the documented API permissions, while their operational workspace remains deferred. `/api/auth/me` gives the current role and company, and Company Admin has the fixed Company permissions. Treat the backend as the authority on eligibility even when a local UI action is shown.

| Group | Actual eligible roles and access |
| --- | --- |
| Admin | Company Admin, with the listed effective key. Tenant-wide administrative scope for its own company. |
| Warehouse readers | Company Admin, Warehouse Manager, Warehouse Employee, Purchasing Officer. Employee access requires assignment to an active warehouse. Assigned managers with effective manage permission can inspect inactive child metadata. Ordinary employee readers see active descendants only. |
| Warehouse maintainers | Company Admin and assigned Warehouse Manager with the listed manage permission. Manager scope uses the assigned active warehouse. Admin can recover inactive resources. |
| Catalog readers | All four tenant roles with the listed permission. Admin can inspect both states. Employees see active categories and parts in active categories. Company-level scope. |
| Supplier roles | Company Admin and Purchasing Officer with each listed permission. Every link route also requires part view. Company-level scope. |

Super Admin remains in the Platform workspace. Restricted Company Admin accounts keep their existing Account Status and permitted account routes. Temporary password workflows redirect through the existing change-password page. Do not expose application actions from role assumptions made outside the current session.

## All 43 operations

**Q list** means the named query profile below. **Q empty** takes no body or query. **M** names the JSON field set. **M empty** sends `{}` or no body. Every route can return 401 or 403. Writes can additionally return 419, and authentication throttles may return 429. The listed 409 codes are detailed by resource below. The record and list success envelopes use the same `data` convention as Company Admin.

| Route | Roles | Required permission | Input | Success | Additional statuses | Lifecycle and ownership |
| --- | --- | --- | --- | --- | --- | --- |
| GET `/api/company/warehouses` | Warehouse readers | `company.warehouses.view` | Q Warehouse list | 200 Warehouse page | 422 | Scoped warehouse list |
| POST `/api/company/warehouses` | Admin | `company.warehouses.manage` | M Warehouse create | 201 Warehouse | 409, 422 | Active creation and warehouse seat |
| GET `/api/company/warehouses/{warehouse}` | Warehouse readers | `company.warehouses.view` | Q empty | 200 Warehouse | 404, 422 | Scoped warehouse membership |
| PATCH `/api/company/warehouses/{warehouse}` | Warehouse maintainers | `company.warehouses.manage` | M Warehouse patch | 200 Warehouse | 404, 409, 422 | Root metadata and unique code |
| PATCH `/api/company/warehouses/{warehouse}/activate` | Admin | `company.warehouses.manage` | M empty | 200 Warehouse | 404, 409, 422 | Root activation and warehouse seat |
| PATCH `/api/company/warehouses/{warehouse}/deactivate` | Admin | `company.warehouses.manage` | M empty | 200 Warehouse | 404, 409, 422 | Root deactivation dependencies |
| GET `/api/company/warehouses/{warehouse}/floors` | Warehouse readers | `company.warehouses.view` | Q Floor list | 200 Floor page | 404, 422 | Scoped parent warehouse |
| POST `/api/company/warehouses/{warehouse}/floors` | Warehouse maintainers | `company.warehouses.manage` | M Floor create | 201 Floor | 404, 409, 422 | Active parent and unique floor number |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}` | Warehouse readers | `company.warehouses.view` | Q empty | 200 Floor | 404, 422 | Confirm warehouse and floor hierarchy |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}` | Warehouse maintainers | `company.warehouses.manage` | M Floor patch | 200 Floor | 404, 409, 422 | Fixed parent and unique floor number |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/activate` | Warehouse maintainers | `company.warehouses.manage` | M empty | 200 Floor | 404, 409, 422 | Active parent |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/deactivate` | Warehouse maintainers | `company.warehouses.manage` | M empty | 200 Floor | 404, 409, 422 | Floor deactivation dependencies |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | Warehouse readers | `company.warehouses.view` | Q Shelf list | 200 Shelf page | 404, 422 | Scoped warehouse and floor |
| POST `/api/company/warehouses/{warehouse}/floors/{floor}/shelves` | Warehouse maintainers | `company.warehouses.manage` | M Shelf create | 201 Shelf | 404, 409, 422 | Active ancestors and unique floor code |
| GET `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | Warehouse readers | `company.warehouses.view` | Q empty | 200 Shelf | 404, 422 | Confirm warehouse, floor, and shelf hierarchy |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}` | Warehouse maintainers | `company.warehouses.manage` | M Shelf patch | 200 Shelf | 404, 409, 422 | Fixed parent and unique floor code |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/activate` | Warehouse maintainers | `company.warehouses.manage` | M empty | 200 Shelf | 404, 409, 422 | Active ancestors |
| PATCH `/api/company/warehouses/{warehouse}/floors/{floor}/shelves/{shelf}/deactivate` | Warehouse maintainers | `company.warehouses.manage` | M empty | 200 Shelf | 404, 409, 422 | Shelf deactivation dependencies |
| GET `/api/company/categories` | Catalog readers | `company.categories.view` | Q Category list | 200 Category page | 422 | Scoped state filter |
| POST `/api/company/categories` | Admin | `company.categories.manage` | M Category create | 201 Category | 409, 422 | Active creation and unique name |
| GET `/api/company/categories/{category}` | Catalog readers | `company.categories.view` | Q empty | 200 Category | 404, 422 | Scoped category visibility |
| PATCH `/api/company/categories/{category}` | Admin | `company.categories.manage` | M Category patch | 200 Category | 404, 409, 422 | Unique category name |
| PATCH `/api/company/categories/{category}/activate` | Admin | `company.categories.manage` | M empty | 200 Category | 404, 422 | Category activation |
| PATCH `/api/company/categories/{category}/deactivate` | Admin | `company.categories.manage` | M empty | 200 Category | 404, 409, 422 | Block active part references |
| GET `/api/company/parts` | Catalog readers | `company.parts.view` | Q Part list | 200 Part page | 404, 422 | Scoped state and category filters |
| POST `/api/company/parts` | Admin | `company.parts.manage` | M Part create | 201 Part | 404, 409, 422 | Active category, part seat, and generated SKU |
| GET `/api/company/parts/{part}` | Catalog readers | `company.parts.view` | Q empty | 200 Part | 404, 422 | Scoped part and category visibility |
| PATCH `/api/company/parts/{part}` | Admin | `company.parts.manage` | M Part patch | 200 Part | 404, 409, 422 | Immutable SKU, scoped category, and merged years |
| PATCH `/api/company/parts/{part}/activate` | Admin | `company.parts.manage` | M empty | 200 Part | 404, 409, 422 | Active category and part seat |
| PATCH `/api/company/parts/{part}/deactivate` | Admin | `company.parts.manage` | M empty | 200 Part | 404, 409, 422 | Part deactivation dependencies |
| GET `/api/company/suppliers` | Supplier roles | `company.suppliers.view` | Q Supplier list | 200 Supplier page | 422 | Scoped state filter |
| POST `/api/company/suppliers` | Supplier roles | `company.suppliers.manage` | M Supplier create | 201 Supplier | 409, 422 | Active creation and unique code |
| GET `/api/company/suppliers/{supplier}` | Supplier roles | `company.suppliers.view` | Q empty | 200 Supplier | 404, 422 | Scoped supplier visibility |
| PATCH `/api/company/suppliers/{supplier}` | Supplier roles | `company.suppliers.manage` | M Supplier patch | 200 Supplier | 404, 409, 422 | Unique supplier code |
| PATCH `/api/company/suppliers/{supplier}/activate` | Supplier roles | `company.suppliers.manage` | M empty | 200 Supplier | 404, 422 | Supplier activation |
| PATCH `/api/company/suppliers/{supplier}/deactivate` | Supplier roles | `company.suppliers.manage` | M empty | 200 Supplier | 404, 409, 422 | Block unfinished orders and draft shipments |
| GET `/api/company/suppliers/{supplier}/parts` | Supplier roles | `company.suppliers.view` + `company.parts.view` | Q Terms list | 200 SupplierPart page | 404, 422 | Scoped supplier and associated parts |
| POST `/api/company/suppliers/{supplier}/parts` | Supplier roles | `company.suppliers.manage` + `company.parts.view` | M Terms create | 201 SupplierPart | 404, 409, 422 | Same-tenant active parents and unique pair |
| GET `/api/company/suppliers/{supplier}/parts/{part}` | Supplier roles | `company.suppliers.view` + `company.parts.view` | Q empty | 200 SupplierPart | 404, 422 | Find pair under the bound supplier |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}` | Supplier roles | `company.suppliers.manage` + `company.parts.view` | M Terms patch | 200 SupplierPart | 404, 422 | Update terms on an existing pair |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}/activate` | Supplier roles | `company.suppliers.manage` + `company.parts.view` | M empty | 200 SupplierPart | 404, 409, 422 | Active parents and original pair |
| PATCH `/api/company/suppliers/{supplier}/parts/{part}/deactivate` | Supplier roles | `company.suppliers.manage` + `company.parts.view` | M empty | 200 SupplierPart | 404, 422 | Preserve pair and purchase history |
| GET `/api/company/parts/{part}/suppliers` | Supplier roles | `company.suppliers.view` + `company.parts.view` | Q Terms reverse list | 200 SupplierPart page | 404, 422 | Scoped part and associated suppliers |

## List inputs

All page requests use `page` 1–1000000, `per_page` 1–100 (default 15), `direction=asc|desc`, and an allowlisted `sort`. Defaults are ascending on the marked field with an ID tie-breaker. Status flags in the query are `is_active=1` or `is_active=0`. Search is optional and 2–100 characters after trimming. Keep filters in the URL and cancel stale reads.

| List profile | Filters and search | Sort keys and default |
| --- | --- | --- |
| Warehouse | Status. Search name, code, address. | `id,name,code,created_at,is_active` (default `name`) |
| Floor | Status. Exact signed `floor_number`. Search name. | `id,floor_number,name,created_at,is_active` (default `floor_number`) |
| Shelf | Status. Search code. | `id,code,created_at,is_active` (default `code`) |
| Category | Status. Search name. | `id,name,created_at,is_active` (default `name`) |
| Part | Status, own visible `category_id`, exact `sku`, `barcode`, and `oem_number`. Search also covers name, manufacturer, make, and model. | `id,name,sku,manufacturer,created_at,is_active` (default `name`) |
| Supplier | Status. Search name, code, contact person. | `id,name,code,created_at,is_active` (default `name`) |
| Terms list | Stored link status. Search the visible linked part name and SKU. | `id,unit_cost,lead_time_days,minimum_order_quantity,created_at,is_active` (default `id`) |
| Terms reverse list | Stored link status. Search linked supplier name and code. | Same as Terms list |

## Mutation fields and response data

General updates send only changed fields and require at least one field. Preserve null versus absent values and keep ownership in the route. Identifiers and numeric values use JSON integers where documented. Exact costs remain strings. Send lifecycle changes through the dedicated PATCH route.

| Form | JSON keys and limitations |
| --- | --- |
| Warehouse | Required on create `name,address` ≤255 and `code` ≤64. Nullable `description` ≤5000. |
| Floor | Required on create `name` ≤255 and signed `floor_number` from −32768 to 32767. Zero is a valid ground floor. |
| Shelf | Required on create `code` ≤64. Nullable `description` ≤5000. |
| Category | Required on create `name` ≤255. Nullable `description` ≤5000. |
| Part | Required `category_id,name` on create. Name ≤255. Nullable `oem_number,barcode` ≤100 and `manufacturer,vehicle_make,vehicle_model` ≤255. Nullable integer `year_from,year_to` from 1 to 9999. Validate the final year pair. Nullable `description` ≤5000. SKU is immutable and server-owned. |
| Supplier | Required on create `name,phone` ≤255 and `code` ≤64. Nullable `contact_person,email,address` ≤255 and `notes` ≤5000. Preserve phone as a string. |
| Terms | On create send `part_id` and `unit_cost`. Optional integer `lead_time_days` defaults to 0, `minimum_order_quantity` defaults to 1. Allowed maxima are 4294967295. On edit send only terms fields. Cost is a positive decimal string from `0.001` to `999999999.999`, with at most three decimal places. |

Read one row or mutation result from `response.data.data`. List results contain `data`, standard `links`, and `meta` with `current_page,last_page,per_page,total`. Every resource has `id,is_active,created_at,updated_at`, with UTC ISO 8601 timestamps where present. Warehouse, Floor, Shelf, Category, Part, and Supplier expose their permitted metadata. Floor returns `warehouse_id`, Shelf returns `warehouse_floor_id`, and Part returns `sku`. SupplierPart also returns `supplier_id,part_id,unit_cost,currency,lead_time_days,minimum_order_quantity,is_procurement_eligible` and bounded supplier/part summaries. Cost always has three fractional digits. A hidden inactive part may return a null summary and the linked ID. Display the API currency and avoid JavaScript floating-point calculations, formatting away trailing precision, or changing the submitted scale.

## Workspace integration

| Browser route | Interaction |
| --- | --- |
| `/company/warehouses`, `/company/warehouses/new`, `/company/warehouses/:warehouse`, `/company/warehouses/:warehouse/edit` | List, dedicated warehouse form, status, and details. Keep floors nested under warehouse details and shelves nested under a selected floor. Use the full verified parent chain for all requests. Use short dialogs for adding or editing floors and shelves. |
| `/company/categories` | Searchable list, detail, and compact add/edit dialogs. Use status badges and keep inactive categories visible to Admin where useful. |
| `/company/parts`, `/company/parts/new`, `/company/parts/:part`, `/company/parts/:part/edit` | Dedicated part form, active category selector, grouped vehicle fields, read-only returned SKU, and supplier reverse lookup loaded on request. |
| `/company/suppliers`, `/company/suppliers/new`, `/company/suppliers/:supplier`, `/company/suppliers/:supplier/edit` | Supplier records and contact form. Put related terms under supplier details. Show the stored link flag and effective procurement eligibility separately. Reactivate the existing pair after a duplicate response. |

Use new `frontend/src/services/warehouses.js` and `catalog.js` clients around the shared Axios instance. Keep `company.js` assignment/option calls. `GET /api/company/warehouses/options` is the active-only employee assignment picker with its current Company Admin contract. Existing inactive assignments can still be retained or removed through employee details. Warehouse metadata listing is a different scope. Use bounded list endpoints with `is_active=1` for category, part, and supplier selectors. While editing a historical record, retain its current (possibly inactive) selection until the user makes an eligible replacement.

Reuse `WorkspaceLayout`, `ListPage`, `DataTable`, `Card`, `Details`, `Badge`, `PageHeader`, shared fields, `ConfirmAction`, `useResource`, and `useAction`. Keep English LTR, Arabic RTL, light and dark modes, and the navy/blue tokens. Group labels and values in compact cards. Use a consistent action height and spacing. Separate destructive and routine controls, use logical CSS properties, keep labels readable, confine table scrolling to its container, and check 1440, 1024, 768, and 390 px in both languages and themes. Employee dashboards and inventory workflows stay deferred.

## Capacity, lifecycle, and errors

Use the current Dashboard and plan-usage response as the display source for active usage. A finite limit shows used, limit, and available, with zero available at capacity. Unlimited shows unlimited and a factual used count. Unknown shows the count and an unavailable limit state. Above-limit shows over-limit status and preserves existing records. A legal deactivate releases a seat. Refresh the relevant record, lists, and usage on successful lifecycle operations and on capacity conflicts. Preflight UI visibility helps navigation. API eligibility, assignment, and nested checks remain authoritative.

| Error | UI behavior |
| --- | --- |
| 401 | Reset or restore authentication through the existing session flow. |
| 403 | Show action denial. For company or subscription restriction, refresh account status. For required password change, use the existing password flow. |
| 404 | Show the same unavailable state for absent or inaccessible resources. Do not infer tenant ownership or retry different parent IDs. |
| 409 capacity | Localize `warehouse_limit_reached`, `warehouse_limit_unavailable`, `part_limit_reached`, and `part_limit_unavailable`. Refresh usage. |
| 409 active states | Use the exact identifiers `warehouse_inactive`, `floor_inactive`, `category_inactive`, `supplier_inactive`, `part_inactive`. Refresh parents and existing state. |
| 409 dependencies | `location_has_active_children`, `location_has_stock`, `location_has_open_purchase_orders`, `location_has_draft_shipments`, `category_has_active_parts`, `part_has_stock`, `part_has_open_purchase_orders`, `part_has_draft_shipments`, `supplier_has_open_purchase_orders`, `supplier_has_draft_shipments`. Show the safe reason and preserve form context. |
| 409 uniqueness | Map `warehouse_code_taken`, `floor_number_taken`, `shelf_code_taken`, `category_name_taken`, `part_barcode_taken`, `supplier_code_taken` to fields. Handle `supplier_part_exists` by loading the original link. Surface `part_sku_generation_conflict` as retryable by user action. |
| 419 | Refresh CSRF and verify the session. Let the user explicitly resubmit. |
| 422 | Render Laravel field errors. Preserve valid inputs with no silent replay. |
| 429 | Honor `Retry-After` and existing action throttling states. |
| Network error | Keep entered data, report uncertain outcomes, and reload relevant state before the user retries. |

Do not silently replay any sensitive mutation. Lifecycle pages must show explicit child-first transitions and retained historical states.
