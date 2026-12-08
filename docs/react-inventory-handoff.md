# STOCKMIND React Inventory handoff

Use the existing Company workspace, lazy routes, Axios/Sanctum client, operational guard, account-level fallback, locale and theme conventions. Keep Platform routing and deferred employee workspaces intact. Effective API authorization remains authoritative. [Existing Warehouse and Catalog frontend](frontend-warehouse-catalog.md)

## Permissions and ten endpoint contracts

The prefix is `/api/company/inventory`. A qualifying active tenant session and subscription are required. Company Admin can read retained inactive records in its own tenant. Employee reads require assigned active warehouses, active floor and shelf, and a catalog-visible part. A transfer is omitted from employee history unless both endpoints pass visibility. Company Admin and Warehouse Manager can perform all writes listed when permitted. Warehouse Employee can receive and issue in assigned warehouses. Purchasing Officer can read in assigned warehouses. Super Admin follows the existing Platform workspace. Each request needs the effective key even for default-allowed roles.

| Method and suffix | Permission | Inputs | Success |
| --- | --- | --- | --- |
| GET `/` | `company.inventory.view` | Balance filters and pagination | 200 paginated balance resources |
| GET `/summary` | `company.inventory.view` | Balance filters only | 200 totals under `data` |
| GET `/{inventory}` | `company.inventory.view` | Scoped numeric ID | 200 stored balance |
| GET `/movements` | `company.inventory.view` | Movement filters and pagination | 200 paginated movement resources |
| GET `/movements/{movement}` | `company.inventory.view` | Scoped numeric ID | 200 stored movement |
| POST `/opening-stock` | `company.inventory.adjust` | `part_id,shelf_id,quantity,notes?` | 201 or 200 replay |
| POST `/receipts` | `company.inventory.receive` | `part_id,shelf_id,quantity,notes` | 201 or 200 replay |
| POST `/issues` | `company.inventory.issue` | `part_id,shelf_id,quantity,issue_reason,notes?` | 201 or 200 replay |
| POST `/transfers` | `company.inventory.transfer` | `part_id,from_shelf_id,to_shelf_id,quantity,notes?` | 201 or 200 replay |
| POST `/adjustments` | `company.inventory.adjust` | `part_id,shelf_id,quantity,direction,notes` | 201 or 200 replay |

POSTs require the UUID header. Issue reason is `demand`, `internal_use` or `other`. Require notes for `other`, receipt and adjustment. Adjustment direction is `in` or `out` and quantity is positive. Distinct transfer shelves are mandatory. Inputs are strict positive JSON integers for identifiers and quantities. Refuse to serialize identifiers beyond the frontend safe-integer range. Keep read identifiers and summary totals as decimal strings and never round them.

Balance filters are `warehouse_id,shelf_id,part_id,include_zero`. Default to positive rows, with `include_zero=1` for retained zeros. Movement filters are those three IDs plus `movement_type,since,until`. Timestamps are UTC RFC 3339 using second precision, inclusive since and exclusive until. Warehouse and shelf filters match either side after scope, and a transfer appears once. List pagination uses `page` up to 1,000,000 and `per_page` up to 100 (default 15). Balance sorting uses `id,quantity,updated_at`, default ID ascending. Movement sorting uses `occurred_at,id`, default occurrence descending. Both accept `direction=asc|desc` with stable IDs on ties. No query parameters on detail. See the resource field examples and envelopes. [Opening Stock API](inventory-opening-stock-api.md) · [Stock Operations API](inventory-stock-operations-api.md)

## Pages and forms

- `/company/inventory` shows server-paginated balances and a summary under identical filters. Use `/company/inventory/:id` for balance detail. Warehouse, shelf and part links apply filters to the same balance and summary queries. Show quantity on hand independently of subscription capacity. Distinguish zero, no visible matching row, loading, and error states.
- `/company/inventory/movements` and `/company/inventory/movements/:id` provide filters and historical detail. Use actor ID only, both visible shelf sides, reasons, and snapshot values. History has no edit or delete action. A stored receipt describes the committed operation and may differ from the present balance.
- Show forms for Opening Stock, Receipt, Issue, Transfer and Adjustment according to eligible Company Admin routing. Use bounded authorized part selectors and active warehouse → floor → shelf selectors. Source and destination selections have independent state and clear descendant choices when the parent changes. A scoped balance list or summary can show source availability. Missing row means zero availability within an authorized active scope. Show that a browser balance is informational until the server locks and validates it. Both sides of transfer should be visible in confirmation.

## Explicit retry behavior

Generate a UUID with `crypto.randomUUID()` at the start of each logical submission and keep the UUID and normalized command together. Disable duplicate clicks. On an ambiguous error, freeze that submission's payload and allow an explicit retry with the identical UUID. The Company Workspace can restore known note-free commands within the same tab and account and requires confirmation before replay. When a command with notes is lost on navigation or reload, use scoped history to reconcile before creating another logical submission. A 419 requires the existing CSRF refresh/session flow and then explicit resubmission with the same UUID. A 201 or 200 confirms the original movement. Re-read current balances, summary and movement history for affected views after either success. [Current React integration](frontend-inventory.md#uuid-and-explicit-retries)

Route 401 and operational 403 through the existing auth guards. Show scoped 404 without leaking foreign details. Map `inventory_insufficient_stock`, `inventory_quantity_limit_exceeded`, `inventory_opening_not_allowed`, `inventory_part_inactive` and `inventory_idempotency_conflict` to localized messages. A UUID conflict should prompt reconciliation and preserve the original frozen command. Show 422 field errors including header errors at `idempotency_key`. Respect 429 retry guidance. Keep authorized current selections after recoverable errors and revalidate them before dispatching a new logical command.

Use shared locale tooling for Arabic RTL and English LTR, readable dates and bidi-isolated SKU/IDs. Reuse light/dark tokens, mobile drawer, contained table scrolling, labeled fields, accessible status and confirmation dialogs, Escape dismissal and focus restoration. Cancel stale reads and avoid parallel duplicate writes.
