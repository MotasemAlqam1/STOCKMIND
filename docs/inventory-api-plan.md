# STOCKMIND inventory API plan

Ten new endpoints under `/api/company/inventory` are planned. Warehouse, shelf and part views reuse the same filtered list and summary. The existing routes and 46-key permission registry are unchanged. [Business rules](milestone-04-business-rules.md)

## Routes and contracts

All endpoints use the current operational sequence `auth:sanctum`, `user.active`, tenant role gate, `tenant.session`, `tenant`, `password.changed`, `company.active`, `subscription.active`, then the listed effective permission. Use the four tenant roles permitted by the relevant registry key and the corresponding persisted-role check on writes. Existing Sanctum SPA cookie and CSRF contracts apply. Prefer scoped route binding for numeric `inventory` and `movement` IDs. Register static paths before numeric detail routes. Body IDs resolve under tenant context, with independent source and destination checks for transfers. History reads use the explicit read-scope policy, because active-only access helpers alone do not express Company Admin's historical visibility. [Current route pattern](../backend/routes/stockmind-operations-api.php)

| Method and URI suffix | Permission | Controller → service | Validation | Success |
| --- | --- | --- | --- | --- |
| GET `/` | `company.inventory.view` | `InventoryController@index` → `InventoryReadService::balances` | Balance query plus pagination | 200 balance page |
| GET `/summary` | `company.inventory.view` | `InventoryController@summary` → `InventoryReadService::summary` | Balance query without pagination or sort | 200 summary |
| GET `/{inventory}` | `company.inventory.view` | `InventoryController@show` → `InventoryReadService::balance` | Scoped numeric ID, no query | 200 balance |
| GET `/movements` | `company.inventory.view` | `StockMovementController@index` → `InventoryReadService::movements` | Movement query plus pagination | 200 movement page |
| GET `/movements/{movement}` | `company.inventory.view` | `StockMovementController@show` → `InventoryReadService::movement` | Scoped numeric ID, no query | 200 movement |
| POST `/opening-stock` | `company.inventory.adjust` | `StockMovementController@openingStock` → `InventoryWriteService::openingStock` | Common write fields plus `shelf_id` | 201 movement or 200 replay |
| POST `/receipts` | `company.inventory.receive` | `StockMovementController@receipt` → `InventoryWriteService::receipt` | Common fields plus `shelf_id`, required `notes` | 201 or 200 |
| POST `/issues` | `company.inventory.issue` | `StockMovementController@issue` → `InventoryWriteService::issue` | Common fields plus `shelf_id`, `issue_reason`, required notes for `other` | 201 or 200 |
| POST `/transfers` | `company.inventory.transfer` | `StockMovementController@transfer` → `InventoryWriteService::transfer` | Common fields plus distinct `from_shelf_id` and `to_shelf_id` | 201 or 200 |
| POST `/adjustments` | `company.inventory.adjust` | `StockMovementController@adjust` → `InventoryWriteService::adjust` | Common fields plus `direction=in\|out`, required `notes` as reason | 201 or 200 |

`InventoryQuery` validates a strict allowlist. Balance scope accepts `warehouse_id`, `shelf_id`, `part_id`, `include_zero=0|1`; default 0. Combined IDs are intersected after tenant and visibility checks. A shelf under a different selected warehouse is 404. A balance page supports `page=1..1000000`, `per_page=1..100` default 15, and `sort=id|quantity|updated_at` with `direction=asc|desc`, default `id asc`, and a stable ID tie-breaker. IDs are positive decimal route/query values constrained to the supported signed 64-bit application range. Use exact ID validation without floating-point conversion. UI links preserve full IDs.

For movement pages accept `part_id`, `warehouse_id`, `shelf_id`, `movement_type` from the six existing enum values, and inclusive `since` and exclusive `until` as UTC RFC 3339 timestamps with second precision. Reject inverted or empty paired ranges. Warehouse and shelf filters match either endpoint. A transfer is returned once and still requires both sides to be visible. Where both location filters are supplied, the shelf must belong to that warehouse. Apply the same bounded pagination with `sort=occurred_at|id` default `occurred_at desc`, then descending ID for equal timestamps unless direction changes.

`InventoryMutation` validates the exact route field set. Common fields are positive integer JSON `part_id`, `quantity` from 1 to 4,294,967,295 and optional text `notes` up to 2,000 characters after normalization, except where required. Shelf IDs are positive JSON integers. Browser clients must serialize IDs exactly and refuse values outside their supported safe-integer range. The required `Idempotency-Key` is a UUID v4. Validate positive integral JSON amounts without coercing strings or floats. Reject `company_id`, client actor, client time, quantity snapshots, shipment and reversal fields, and arbitrary type values.

## Responses and conflicts

- `InventoryResource` returns `id,part_id,shelf_id,quantity,created_at,updated_at` plus bounded part (`id,name,sku,is_active`) and shelf/floor/warehouse labels and activity. Return database identifiers as decimal strings on these new resources. Quantity and before/after values are JSON integers. Summary returns decimal strings `units_on_hand,balance_count,positive_balance_count,distinct_part_count` from matching visible rows, using one aggregate query and no floating-point conversion. Distinct parts count matching stored rows, including zeros only when requested.
- `StockMovementResource` returns `id,part_id,movement_type,quantity,from_shelf_id,to_shelf_id,source_quantity_before,source_quantity_after,destination_quantity_before,destination_quantity_after,issue_reason,notes,performed_by,occurred_at,created_at` plus bounded part/location labels that pass visibility. Do not return request keys in read responses. Prefer IDs for actor attribution and avoid exposing employee contact details. Return mutable display labels on reads only. POST 201 and 200 emit the same invariant movement fields under `data`, excluding mutable relation labels, and include a `Location` header only when the actor can read that movement. A 200 replay returns the stored historical outcome even if balances subsequently changed.
- Single-object and summary responses use `{data: ...}`. Lists use Laravel resource `data,links,meta`. Return UTC ISO 8601 timestamps. A current balance is never reconstructed by adding historical movement snapshots. Wrap names and identifiers appropriately in the RTL/LTR UI.

| Status and code | Condition |
| --- | --- |
| 401, 403, 419 | Existing session, effective permission, tenant eligibility and CSRF contract. Same-tenant unassigned or inactive shelf/ancestor for a write returns existing 403 warehouse access denial. |
| 404 | Foreign or absent reference, scoped mismatch, or a detail outside the read policy. Employee lookups hide parts outside their visible catalog. |
| 409 `inventory_part_inactive` | Part is visible to the actor but inactive at posting, including an inactive owning category. |
| 409 `inventory_opening_not_allowed` | Pair already used, existing row lacks pristine provenance, or company part opening window is closed. |
| 409 `inventory_insufficient_stock` | Issue, transfer source or downward adjustment would underflow. |
| 409 `inventory_quantity_limit_exceeded` | Destination or upward adjustment would exceed the permitted range. |
| 409 `inventory_idempotency_conflict` | An accessible prior command under the UUID differs in actor or canonical payload. Expose no original values. |
| 422 | Invalid header, payload, IDs, filters, reason or same-shelf transfer. Use Laravel field errors and `idempotency_key` for header validation failures. |
| 429 or server/network failure | Use existing handling. Respect `Retry-After`. An uncertain write allows an explicit retry with its original command/key under current access. No automatic unsafe retry. |

Authorization runs before returning prior command data or disclosing an expected conflict. A same-key attempt by a different otherwise authorized actor yields a generic idempotency conflict. Scope checks use the caller's command and, for a same-actor replay, all stored endpoints. Mutation permission and view permission are independent registry keys. A legitimate write-only actor can receive its command result but cannot follow inventory read routes without view permission. [Business rules and locking](milestone-04-business-rules.md#transaction-and-retry-protocol)
