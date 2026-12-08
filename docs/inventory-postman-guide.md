# STOCKMIND Inventory Postman guide

The Inventory collection exercises the five reads and five stock commands through real Laravel. Use the exported blank template for import and a private disposable environment for execution. [Opening Stock API](inventory-opening-stock-api.md) · [Stock Operations API](inventory-stock-operations-api.md)

## Prepare a disposable run

1. Start dedicated MariaDB 10.4 on `127.0.0.1`, a test port above 3306 and its own temporary data directory. Create an empty schema matching `stockmind_phase06_test_<12 hex digits>`. Set the isolated DB connection and `STOCKMIND_TEST_DATADIR`. Follow the existing disposable procedure for actual runtime checks. [Isolated setup](warehouse-catalog-postman-guide.md#prepare-and-import)
2. From `backend`, run `php scripts/stockmind-company-test-support.php verify`. Apply the existing migrations only after the actual database, port, engine, directory and database session guard pass. Use a fresh schema for the runner. The Inventory fixture helper seeds synthetic stock and adds a disposable trigger for one generated rollback UUID.
3. Run `node scripts/stockmind-inventory-newman.cjs`. Set `NEWMAN_MODULE` to the existing installed module when it is outside the repository. The runner starts Laravel at `http://127.0.0.1:18081`, checks its nonce, actual database, cache and sessions, and opts into mutations in memory only for Newman.
4. For Postman Desktop, run `node scripts/stockmind-inventory-newman.cjs --desktop`. Import the Inventory collection and the runner's private environment from the printed path. Start with **Verify disposable Laravel process** and explicitly enable `allow_mutations=true` in the private environment. Keep its credentials, cookie jar, generated identifiers and runtime proof private. Press Enter at the runner after the walkthrough to stop HTTP, remove the trigger and fixture rows, and remove the private export. Desktop interaction remains a manual check.
5. Leave the shareable template at `allow_mutations=false`. Its credentials, runtime proof and fixture IDs are blank. Use a new fixture run before replaying the complete collection. The same-shelf and authorization denials are expected checks on the provided fixtures.

For manual requests use `Accept: application/json`, `Origin: http://localhost:5173` and `Referer: http://localhost:5173/`. Initialize with `GET /sanctum/csrf-cookie`, then sign in with `POST /login`, sending the current decoded XSRF cookie in `X-XSRF-TOKEN` on each non-GET. Refresh from `Set-Cookie` after session changes. Use the actual session cookie and `GET /api/auth/me` to confirm identity. Stock writes also require JSON and one UUID v4 via `Idempotency-Key`. Sign out with `POST /logout`.

## Academy walkthrough

The table describes the positive path for the fresh primary fixture. Substitute numeric JSON IDs from the private environment for the names in the examples. The collection uses known fixture scope, captures result IDs, and checks history and balances as separate responses.

| Request under `/api/company/inventory` | Example or expected result | Actual implementation |
| --- | --- | --- |
| GET `/summary?part_id={{inventory_part}}` | 200, zero units and zero balance rows before opening | `InventoryController@summary` → `InventoryReadService::summary` |
| POST `/opening-stock` | `{part_id, shelf_id: assigned_shelf, quantity:12, notes:"Initial count"}`. 201, destination 0 → 12. An unchanged UUID replay returns 200 and the same movement. | `StockMovementController@openingStock` → `InventoryWriteService::openingStock` |
| GET `/?part_id={{inventory_part}}&per_page=1`, then GET `/{inventory}` | 200, one balance at 12. Use the returned ID to open the detail. | `InventoryController@index/show` → `InventoryReadService::balances/balance` |
| POST `/receipts` | `{part_id, shelf_id: assigned_shelf, quantity:5, notes:"Direct intake"}`. New key. 201, 12 → 17. | `StockMovementController@receipt` → `InventoryWriteService::receipt` |
| POST `/issues` | `{part_id, shelf_id: assigned_shelf, quantity:3, issue_reason:"demand"}`. New key. 201, 17 → 14 and reason preserved. | `StockMovementController@issue` → `InventoryWriteService::issue` |
| POST `/transfers` | `{part_id, from_shelf_id: assigned_shelf, to_shelf_id: other_shelf, quantity:10}`. New key. 201, source 14 → 4 and destination 0 → 10. | `StockMovementController@transfer` → `InventoryWriteService::transfer` |
| POST `/adjustments` | `{part_id, shelf_id: assigned_shelf, quantity:4, direction:"out", notes:"Verified count"}`. New key. 201, source 4 → 0. | `StockMovementController@adjust` → `InventoryWriteService::adjust` |
| GET `/movements?part_id={{inventory_part}}`, then GET `/movements/{movement}` | 200. The transfer detail shows both shelves and immutable original snapshots. Roles without both assignments cannot see the transfer. | `StockMovementController@index/show` → `InventoryReadService::movements/movement` |

Stock writes use `InventoryMutation` for validation, `OperationalWrite` for company-first locks and `StockMovementResource` for receipts. A receipt test discards the original application body and retries with its retained UUID, then reads the ledger to confirm the original movement. The rollback check uses the fixture trigger, observes sanitized HTTP 500, and independently reads both affected balances and history. Every request uses the actual route file. [Inventory routes](../backend/routes/stockmind-inventory-api.php)
