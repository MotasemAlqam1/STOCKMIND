# Showcase data readiness

**Historical verification.** This audit records the schema before bilingual part names and image uploads were implemented. See the [catalog and image verification](bilingual-parts-images-verification.md) for the later contract.

The schema at the time of the audit supported a synthetic, tenant-scoped showcase using one stored name per record, catalog identifiers, supplier terms, warehouse locations, stock history, and procurement. Separate Arabic and English names and a product image workflow would require their own changes.

This review compared the migrations and live metadata from the isolated MariaDB graduation demo with the Eloquent models, Company API resources and validators, React editors, and existing fixture scripts. The database inspection used metadata reads only.

## Exact part contract

| Fields | Existing behavior |
| --- | --- |
| `name`, `category_id` | The only required create inputs. Name is a single string of up to 255 characters. Category ID is a positive JSON integer for an active category in the same company. |
| `oem_number`, `barcode` | Optional strings of up to 100 characters. Keep leading zeros. Non-null barcodes are unique per company. OEM numbers are searchable and may repeat. |
| `manufacturer`, `vehicle_make`, `vehicle_model` | Optional strings of up to 255 characters. Manufacturer supports a free-text brand. Vehicle make and model are separate free-text fields. |
| `year_from`, `year_to` | Optional JSON integers from 1 through 9999. When both are present, the end year must be at least the start year. |
| `description` | Optional text of up to 5,000 characters through the API. |
| `id`, `company_id`, `sku`, `is_active`, `created_at`, `updated_at` | Managed by the application in normal workflows. Company is assigned from the tenant. The service generates a `PART-` plus uppercase ULID SKU, unique per company. SKU is returned and displayed. New parts start active. Lifecycle uses the dedicated actions. |
| `image` | Nullable `varchar(255)` and a fillable model attribute. It is absent from the Company mutation rules, API resource, React editor, and catalog rendering. The part workflow has no upload, file storage, or render integration. |

Arabic text can be used in the single `name` field. The locale switch translates the interface. It does not select an alternate record name. [Parts migration](../backend/database/migrations/2026_12_03_230011_create_parts_table.php) · [Part resource](../backend/app/Http/Resources/Company/PartResource.php) · [React catalog fields](../frontend/src/pages/company/operations/fields.js)

## Records and uniqueness

All listed tables use an ID primary key and a unique `(company_id, id)` key for tenant-aware references. Additional keys below were confirmed in MariaDB.

| Record | Required creation context and additional unique keys |
| --- | --- |
| Categories | Name up to 255 characters, optional description. Unique company + name. |
| Suppliers | Name, code up to 64 characters, and phone. Optional contact person, email, address, and notes. Unique company + code. |
| Supplier parts | A supplier, a part, and unit cost. Lead time defaults to 0 and MOQ to 1. Unique company + supplier + part. Active supplier, relationship, part, and category are required for procurement eligibility. |
| Warehouses, floors, shelves | Warehouse requires name, code, address. Floor requires its parent warehouse, name, and an integer floor number from −32768 to 32767. Shelf requires its parent floor and code. Unique company + warehouse code, company + warehouse + floor number, and company + floor + shelf code, respectively. |
| Parts | Unique company + SKU and company + barcode. The nullable barcode accepts multiple missing values. |
| Inventory and movements | One balance per company + part + shelf. Movements are unique per company + idempotency key. A shipment allocation can be referenced by at most one movement. |
| Purchase orders | Order number, supplier, warehouse, and 1–100 distinct part lines. Unique company + order number and company + order + part. |
| Shipments | Shipment number and eligible order. Inspection items refer to order lines and allocations refer to storage shelves. Unique company + shipment number, company + shipment + order line, and company + shipment item + shelf. |

Operational relationships must stay inside the intended company. Order and shipment references are trimmed and uppercased, with a maximum of 64 characters. They start with an ASCII letter or digit and allow letters, digits, periods, underscores, and hyphens afterward. [Catalog validator](../backend/app/Http/Requests/Company/WarehouseCatalogMutation.php) · [Procurement validators](../backend/app/Http/Requests/Company/PurchaseOrderMutation.php) · [Shipment validator](../backend/app/Http/Requests/Company/ShipmentMutation.php)

## Currency and quantity rules

- Companies have a three-letter currency, defaulting to JOD. Supplier pricing inherits the company currency. Orders snapshot it and copy each line's unit cost from eligible supplier terms. There is no per-supplier currency or conversion in this workflow. The price is a decimal string above zero, up to `999999999.999`, stored as `DECIMAL(12,3)`. Procurement uses exact decimal arithmetic and returns calculated totals. This is separate from billing currency rules.
- Inventory balances are unsigned integers, including zero. Stock commands, ordered quantities, gross receipts, allocations, and MOQ use whole units from 1 through 4,294,967,295. Lead time is whole days from 0 through that maximum. Inventory commands use a UUID v4 idempotency key and enforce location eligibility, available stock, and overflow limits.
- A shipment inspection accepts up to 100 lines. Rejections may be zero and cannot exceed gross received. Positive rejections require a reason. Allocation input permits up to 400 rows, at most 20 distinct shelves per item. Confirmation requires exact accepted-quantity allocation, respects the outstanding order quantity, and posts accepted stock only. The order's cumulative received quantity reflects confirmed accepted units. [Inventory mutation rules](../backend/app/Http/Requests/Company/InventoryMutation.php) · [Exact purchase amounts](../backend/app/Services/Company/Procurement/PurchaseOrderAmounts.php)

## Safe showcase preparation

1. Use the repository's guarded graduation setup with a new, empty, explicitly named disposable MariaDB schema. Review the fixture and its counts first. Keep secrets in the existing private configuration. Leave Stripe disabled.
2. Validate the input offline before any future import. Keep values in UTF-8, use one name per record, preserve identifier strings and decimal costs, normalize blank optional barcodes to null, and resolve company-local duplicates and parents. Keep a source-to-record mapping, including service-generated SKUs.
3. Load company parents and the warehouse hierarchy, then categories, parts, suppliers, and supplier terms. Use established tenant-aware API or service flows under an appropriate synthetic actor. Build stock from opening stock and legitimate ledger commands, and procure through orders, inspection, allocation, and confirmation. Use the guarded fixture path for synthetic historical demand. Directly setting balances or fabricating movement timestamps through the normal public API would bypass or exceed the supported contracts.
4. Run the guarded verifier on the isolated data and reconcile ledger totals, accepted units, and draft reservations. Verify sample UI records and retain a private demo backup. Use a new schema for reset or restore.

Reuse `backend/scripts/stockmind-graduation-demo.php` for setup and verification, `backend/scripts/stockmind-graduation-fixtures.php` for the existing synthetic dependency order, ledger, and purchasing examples, and `backend/scripts/stockmind-local.ps1` for isolated startup and backup or restore. `StockmindDemoSeeder` supplies base demo tenants, subscriptions, and users. The existing setup composes those records with the showcase fixtures and guards the target before running existing migrations. No setup, restore, or import was run during this review. [Graduation demo guide](graduation-demo-guide.md) · [Local deployment](milestone-08-local-deployment.md)
