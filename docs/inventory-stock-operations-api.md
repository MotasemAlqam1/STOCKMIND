# STOCKMIND Stock Receipt, Issue, Transfer and Adjustment API

Milestone 04 Phase 03 adds four stock write endpoints. The inventory group now has ten routes, and the application has 123 relevant routes, comprising 85 Company, 32 Platform and six authentication routes. All 46 existing permissions remain registered. Existing balances, history reads and Opening Stock retain their contracts. [Inventory and Opening Stock API](inventory-opening-stock-api.md)

## Routes and permissions

All four paths are under `/api/company/inventory`. The existing Sanctum cookie and CSRF flow applies. The route checks active account, tenant role, tenant session, tenant context, password state, active company, qualifying subscription and the listed effective permission. The write transaction rechecks these gates. [Route declarations](../backend/routes/stockmind-inventory-api.php)

| Method and suffix | Required permission | Controller → service | Allowed tenant roles |
| --- | --- | --- | --- |
| POST `/receipts` | `company.inventory.receive` | `StockMovementController@receipt` → `InventoryWriteService::receipt` | Company Admin, Warehouse Manager, Warehouse Employee |
| POST `/issues` | `company.inventory.issue` | `StockMovementController@issue` → `InventoryWriteService::issue` | Company Admin, Warehouse Manager, Warehouse Employee |
| POST `/transfers` | `company.inventory.transfer` | `StockMovementController@transfer` → `InventoryWriteService::transfer` | Company Admin, Warehouse Manager |
| POST `/adjustments` | `company.inventory.adjust` | `StockMovementController@adjust` → `InventoryWriteService::adjust` | Company Admin, Warehouse Manager |

Warehouse scope applies to every supplied shelf. Company Admin is tenant-wide, and employees must be assigned to the active warehouse. An active floor, shelf, part and category are required for a new operation. Transfers authorize both ends, including within a single warehouse. Purchasing Officer retains the existing scoped read capability. Super Admin has no implicit tenant access.

## Requests and receipts

Send a JSON object and a client-generated UUID v4 in `Idempotency-Key`. There are no query parameters. `part_id`, shelf IDs and `quantity` are strict JSON integers. Quantity is positive and at most 4,294,967,295. Notes are normalized to LF, trimmed, and limited to 2,000 characters after normalization. An optional blank note becomes null. Request ownership, actor, snapshots, time and shipment fields are server-owned or out of scope. [InventoryMutation](../backend/app/Http/Requests/Company/InventoryMutation.php)

| Operation | Example body | Behavior |
| --- | --- | --- |
| Receipt | `{"part_id":14,"shelf_id":22,"quantity":12,"notes":"Direct physical intake"}` | Required explanatory note. Add to destination, creating its row if absent. Manual receipt keeps `shipment_allocation_id` null. |
| Issue | `{"part_id":14,"shelf_id":22,"quantity":3,"issue_reason":"demand"}` | Deduct from source. The enum values are `demand`, `internal_use` and `other`, with a note required for `other`. Genuine demand is an `issue` movement with `issue_reason=demand`. |
| Transfer | `{"part_id":14,"from_shelf_id":22,"to_shelf_id":24,"quantity":4}` | Distinct shelves with an optional note. Move the same quantity between the two balances. Create a missing destination after validating both sides. Record one `transfer` row with both sets of snapshots. |
| Adjustment | `{"part_id":14,"shelf_id":22,"quantity":2,"direction":"out","notes":"Physical count correction"}` | Direction `in` adds and records `adjustment_in`. Direction `out` deducts and records `adjustment_out`. The required reason is stored in `notes`, while `issue_reason` remains null. |

Successful posts return 201 with the committed movement under `data`. A matching replay returns 200 with the original movement ID and historical snapshots. A `Location` header identifies the movement detail route when the current actor can read it. All identifiers in the response are strings, and quantities are JSON integers. The unused side is null. Example below shows a transfer after the sample receipt and issue.

```json
{
  "data": {
    "id": "51", "part_id": "14", "movement_type": "transfer", "quantity": 4,
    "from_shelf_id": "22", "to_shelf_id": "24",
    "source_quantity_before": 9, "source_quantity_after": 5,
    "destination_quantity_before": 0, "destination_quantity_after": 4,
    "issue_reason": null, "notes": null, "performed_by": "3",
    "occurred_at": "2026-12-08T12:00:00.000000Z", "created_at": "2026-12-08T12:00:00.000000Z"
  }
}
```

## Errors and retries

| Status | Meaning |
| --- | --- |
| 401, 403, 419 | Existing session, permission, operational and CSRF handling. Same-tenant unassigned or inactive storage endpoints yield 403. |
| 404 `resource_not_found` | Missing, foreign or hidden reference, including a part outside the employee catalog scope. |
| 409 `inventory_part_inactive` | A part or its category is inactive where the actor can see it. |
| 409 `inventory_insufficient_stock` | Source is absent or would fall below zero. |
| 409 `inventory_quantity_limit_exceeded` | The destination result would exceed the unsigned balance limit. |
| 409 `inventory_idempotency_conflict` | The UUID was committed for a different command or actor. |
| 422 | Invalid UUID, quantity, IDs, payload fields, direction, reasons, or same-shelf transfer. |

The same `InventoryCommand` and tenant-unique movement UUID mechanism serve Opening Stock and all four operations. The comparison covers the stored actor, type, part, both endpoint positions, quantity, issue reason and normalized note. Adjustment direction is captured by movement type. Current permission and location access are checked before replay. A response lost after commit can be retried explicitly with the same key and unchanged command. A rollback leaves neither a movement nor a reserved key. Different UUIDs remain distinct commands.

## Transaction and source walkthroughs

`OperationalWrite::runForOperations` locks the company, persisted actor and qualifying subscription. After a current UUID lookup, the inventory writer locks warehouse → floor → shelf by ascending ID within each level, then category → part. It checks both endpoint hierarchies where applicable. For a new write, `applyBalances` locks exact tenant/part/shelf keys in ascending shelf order, validates every resulting quantity before persisting, and inserts any missing destination under that same lock and the existing unique constraint. It retains depleted rows at zero. It records one ledger entry with the authenticated actor and database snapshots in the same transaction. Known key or balance uniqueness conflicts have a bounded whole-transaction retry, and the existing writer retries detected deadlocks. The company lock also serializes these operations with deactivation and subscription changes. Committing any Phase 03 operation closes the part's Opening Stock window.

- **Stock Issue.** The `/issues` route validates the issue enum and optional or required note through `InventoryMutation`. `StockMovementController::issue` calls `InventoryWriteService::issue`, which creates a source-only command and passes it through the shared operational writer. `applyBalances` calculates the deduction from the locked source and rejects underflow. On success it keeps the source row, persists its before/after snapshots and reason in the immutable `issue` movement, then returns a `StockMovementResource`.
- **Stock Transfer.** The `/transfers` route validates two distinct IDs. `StockMovementController::transfer` calls `InventoryWriteService::transfer`. The writer reauthorizes both shelves, locks their hierarchy and exact balance keys, checks both arithmetic results, then writes the two balances and a single `transfer` row. The shared transaction rolls back both sides if the ledger insert fails. The resource returns the original two-side receipt on both creation and replay.

[Controller](../backend/app/Http/Controllers/Api/Company/StockMovementController.php) · [Write service](../backend/app/Services/Company/Inventory/InventoryWriteService.php) · [Command](../backend/app/Services/Company/Inventory/InventoryCommand.php) · [Resource](../backend/app/Http/Resources/Company/StockMovementResource.php)

## Verification

The full SQLite 3.39.2 in-memory run passed **105 tests and 1,966 assertions**. The focused disposable MariaDB 10.4.32 run passed **60 tests and 1,253 assertions**, including Stock Operations, Inventory and Opening Stock, Warehouse, Catalog, capacity and authorization. Both had zero failures and skips. Seven new feature tests cover all four routes, exact ledger and balance snapshots, zero and unsigned limits, reasons, transfer access and conservation, conflicts, replays, opening closure, history immutability and rollback after both transfer balances were written. PHP syntax, route and permission auditing, and `git diff --check` passed.

### MariaDB contention

An independent observer saw two distinct InnoDB transactions in `LOCK WAIT` in each of these races. The workers called real Laravel services in the verified disposable schema. The status equivalents below are in command order. Feature tests supply HTTP contract coverage separately.

| Race | Responses | Final committed state |
| --- | --- | --- |
| Two issues of 7 against a balance of 10 | 409 `inventory_insufficient_stock`, 201 | Balance 3, one movement |
| Opposing transfers of 3 and 2 | 201, 201 | Balances 9 and 7, two movements, total 16 unchanged |
| Two transfers of 7 to distinct missing destinations from a balance of 10 | 201, 409 `inventory_insufficient_stock` | Source 3, winner destination 7, other destination absent, one movement |
| Two downward adjustments of 2 against a balance of 2 | 201, 409 `inventory_insufficient_stock` | Stored zero balance, one movement |
| Same UUID and receipt command | 201, 200 | Same movement in both responses, one balance of 5, one movement |
| Independent receipts at the same missing destination | 201, 201 | One balance of 10, two movements with before values 0 and 5 |
| Receipt versus shelf deactivation | 201, 409 `location_has_stock` | Active shelf, balance 5, one movement |

The five existing Opening Stock contention scenarios also passed again with two observed waiters each. To rerun, verify the empty, migrated disposable MariaDB instance with `php scripts/stockmind-company-test-support.php verify`, then from `backend` run `php scripts/stockmind-inventory-concurrency.php --stock-operations` and `php scripts/stockmind-inventory-concurrency.php --opening-stock`. The runner asserts balances, movement snapshots and actor identity, and cleans its fixtures. [Disposable setup](warehouse-catalog-postman-guide.md#prepare-and-import)

The disposable schema and server were removed after verification. Stopped server files remain outside the repository. Development data, frontend work, schema, dependencies and existing procurement history were preserved. Full Newman and consolidated contention verification remain in Phase 04.
