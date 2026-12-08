# STOCKMIND Inventory and Opening Stock API

Milestone 04 Phase 02 implements five reads and Opening Stock. The registered scope is 119 relevant routes, comprising 81 Company, 32 Platform and six authentication routes. The 46-key permission registry and existing Inventory and StockMovement migrations are reused. Receipt, issue, transfer and adjustment writers belong to Phase 03. Existing ledger entries of those types are readable subject to scope. [Inventory business rules](milestone-04-business-rules.md) · [Full API plan](inventory-api-plan.md)

## Routes and permissions

The base is `/api/company/inventory`. The group uses Sanctum, active tenant-role guard, tenant session, tenant resolution, password-change, active company, qualifying subscription and effective permission middleware. Requests to a detail route validate a positive signed-64-bit decimal identifier before exact tenant-and-visibility lookup. Opening verifies body identifiers inside the company-locked transaction. The active warehouse options and other existing routes remain in place. [Inventory route declarations](../backend/routes/stockmind-inventory-api.php)

| Method and suffix | Required permission | Controller → service | Response |
| --- | --- | --- | --- |
| GET `/` | `company.inventory.view` | `InventoryController@index` → `InventoryReadService::balances` | 200 balance page |
| GET `/summary` | `company.inventory.view` | `InventoryController@summary` → `InventoryReadService::summary` | 200 totals |
| GET `/{inventory}` | `company.inventory.view` | `InventoryController@show` → `InventoryReadService::balance` | 200 stored balance |
| GET `/movements` | `company.inventory.view` | `StockMovementController@index` → `InventoryReadService::movements` | 200 ledger page |
| GET `/movements/{movement}` | `company.inventory.view` | `StockMovementController@show` → `InventoryReadService::movement` | 200 history entry |
| POST `/opening-stock` | `company.inventory.adjust` | `StockMovementController@openingStock` → `InventoryWriteService::openingStock` | 201 first commit, 200 replay |

Company Admin can see retained inactive locations and parts. Warehouse Manager, Warehouse Employee and Purchasing Officer require the view permission, assigned active warehouse, active floor and shelf, and a visible part in an active category. Transfers are visible only when both endpoints pass the employee scope. The same SQL restrictions precede pagination, summaries and detail lookup. An explicit existing same-tenant warehouse or shelf outside assignment scope yields 403. A mismatched warehouse/shelf pair or an inaccessible balance or movement detail yields 404. Opening is available to Company Admin and to Warehouse Manager with effective adjustment permission in assigned active locations. Receipt replay can be returned to a write-only actor, and the `Location` header is emitted only if movement read access is available.

## Filters and representations

- Balances and summaries accept `warehouse_id`, `shelf_id`, `part_id` and `include_zero=0|1` (default 0). A summary counts matching stored rows and returns `units_on_hand`, `balance_count`, `positive_balance_count` and `distinct_part_count` as decimal strings. Detail can retrieve a stored zero row by ID.
- Movement filters include the same three scope IDs, `movement_type`, `since` (inclusive) and `until` (exclusive) in UTC `YYYY-MM-DDTHH:MM:SSZ`. Each location filter matches either side after authorization with one row per transfer. Detail allows no query fields. All GET bodies and unsupported query fields are rejected.
- List pagination accepts `page=1..1000000` and `per_page=1..100`, defaulting to 15 rows. Balance sort accepts `id|quantity|updated_at` and defaults to `id asc`. Movement sort accepts `occurred_at|id` and defaults to `occurred_at desc`. Sort ties use ID in the selected direction. Lists include `data`, `links` and `meta`. All output IDs are decimal strings. Individual quantities are JSON integers up to 4,294,967,295. Read resources include bounded part and location labels. Movement receipts from POST use the immutable core fields and omit relation labels and the request key.

An example summary from `GET /api/company/inventory/summary?warehouse_id=8&include_zero=1` is

```json
{"data":{"units_on_hand":"24","balance_count":"2","positive_balance_count":"1","distinct_part_count":"2"}}
```

Use a credentialed first-party Sanctum session and its CSRF header for Opening Stock. This is an illustrative request using disposable fixture IDs.

```http
POST /api/company/inventory/opening-stock
Accept: application/json
Content-Type: application/json
Idempotency-Key: ceff18ea-6ca8-4eee-ad7d-e4387bc7f73f

{"part_id":14,"shelf_id":22,"quantity":24,"notes":"Initial physical count"}
```

```json
{
  "data": {
    "id": "51", "part_id": "14", "movement_type": "opening_balance", "quantity": 24,
    "from_shelf_id": null, "to_shelf_id": "22",
    "source_quantity_before": null, "source_quantity_after": null,
    "destination_quantity_before": 0, "destination_quantity_after": 24,
    "issue_reason": null, "notes": "Initial physical count", "performed_by": "3",
    "occurred_at": "2026-12-08T12:00:00.000000Z", "created_at": "2026-12-08T12:00:00.000000Z"
  }
}
```

Except for optional notes of up to 2,000 characters after normalization, every field shown is required. ID and quantity inputs are strict JSON integers. Reject actor, tenant, timestamps, snapshots and all other body fields. The UUID v4 is normalized to lowercase and supplied as a header only. Notes are trimmed, line endings are normalized, and absent and blank notes are equivalent.

## Opening, errors and replay

A stored balance row, including zero, or any history referencing that part/shelf blocks opening there. A non-opening movement for the part closes the whole company's opening window for that part. Multiple unused shelves can receive opening stock before that point. Administrative Part CRUD retains its stock-field restrictions.

| Status | Code or behavior |
| --- | --- |
| 401, 403, 419 | Existing auth, operational, permission and CSRF handling. Unassigned or inactive write location yields warehouse access 403. |
| 404 | `resource_not_found` for missing, foreign, hidden or mismatched records. |
| 409 | `inventory_part_inactive` when a visible part or its category is inactive. |
| 409 | `inventory_opening_not_allowed` for a prior balance, prior shelf history or closed opening window. |
| 409 | `inventory_idempotency_conflict` for a mismatched canonical command with a committed key. |
| 422 | Invalid header, field, query, type or range. Header failures are attributed to `idempotency_key`. |

An identical authorized retry receives the same movement ID and historical snapshots with 200, even when its balance changed afterward. The canonical comparison includes actor, type, part, source/destination, quantity, issue reason and normalized notes. Current access still governs replay. Lost responses can be retried with the original key and unchanged payload. A known rollback leaves the key available. A different UUID describes a new command and is evaluated against current opening rules.

## Complete Opening Stock lifecycle

1. `stockmind-inventory-api.php` matches the request and runs the existing operational gates with `company.inventory.adjust`. `InventoryMutation` applies the strict JSON and UUID rules. `StockMovementController` passes only validated values to the write service.
2. `InventoryWriteService` builds an `InventoryCommand`. `OperationalWrite::runForOperations` opens the transaction, locks company, actor and qualifying subscription, and rechecks session and permissions. The write service looks up the request key with a current read. It locks warehouse, floor, and shelf by increasing ID within each level, checks active scope through `WarehouseAccessService`, and locks category and part through `PartService::lockWithCategory`.
3. If the key already committed, authorization and immutable canonical comparison determine replay or conflict. A new command checks active part/category, locks the pair lookup, checks movement history and creates its previously missing balance. It records the tenant, actor, UTC time and original quantity snapshots in one `opening_balance` row. Model guards are bypassed only with explicit server-vetted attributes. Both inserts share the transaction, so a failed ledger insert leaves neither a balance nor a reserved key.
4. A recognized balance or request-key uniqueness error retries the whole scope once, and the existing writer bounds deadlock retries. Reauthorization and decisions rerun from the company lock. The same company row serializes location or part deactivation and subscription changes. After commit the controller serializes the movement with `StockMovementResource` and returns 201 or 200.

## Verification and Phase 04 contention

- Full SQLite 3.39.2 in memory passed **98 tests and 1,733 assertions**. Focused disposable MariaDB 10.4.32 passed **53 tests and 1,027 assertions**, including Inventory, Warehouse, Catalog, shared capacity and authorization. The preflight checked the actual schema and loopback instance before applying the repository's existing migrations. The initial MariaDB selection exposed three existing tests' reliance on the `localhost:5173` Sanctum origin. The final run used that origin.
- The eight new feature tests exercise all six routes, scope and leakage, thresholds, archived reads, replay identity, failed transactions, and location/part deactivation protection. PHP syntax, route-count and permission-count audits, and Git whitespace checks passed.
- To reproduce the contention checks, use an empty, migrated disposable MariaDB schema, database-backed sessions and the guard variables documented for [disposable operations verification](warehouse-catalog-postman-guide.md#prepare-and-import). From `backend`, run `php scripts/stockmind-company-test-support.php verify` and then `php scripts/stockmind-inventory-concurrency.php`. The coordinator seeds its own fixtures, places a barrier on the company row, uses two separate Laravel worker connections and an independent observer, and verifies fixture cleanup. These are service-level status equivalents. HTTP validation and a full Newman workflow remain separate Phase 04 work.

| Scenario | Expected invariant | Observed response pair |
| --- | --- | --- |
| Identical UUID and command | One balance and one movement, with replay referring to the same movement | 201 and 200 |
| Same UUID with different quantity | One balance and one movement using the winner's quantity | 201 and 409 `inventory_idempotency_conflict` |
| Different keys competing to open the same missing pair | One balance and one ledger entry | 201 and 409 `inventory_opening_not_allowed` |
| Same part opening two distinct missing balances | Two balances and two movements, total 14 | 201 and 201 |
| Opening versus shelf deactivation | Opening first blocks deactivation. Deactivation first denies opening and leaves no balance. | Opening first, 201 and 409 `location_has_stock` |

The observer saw two distinct InnoDB lock waiters before releasing the company row in each case. Phase 04 can rerun the scenarios and extend them with concurrent Phase 03 writers and real Newman HTTP workflows.

The implementation is limited to Laravel source, feature tests, the disposable contention harness and this document. The development database, existing schema, dependencies and frontend work were preserved. The test schema and listener were removed. Inert test logs and stopped server files remain outside the repository.
