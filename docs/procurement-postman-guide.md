# STOCKMIND Procurement Postman guide

Purchase Orders and Shipments each have a Postman collection and an environment template under `backend/postman/`. Their environment names end in **Disposable Local**. Exported fixture credentials, tenant IDs, request UUIDs and isolation proof values are blank. The templates start with `allow_mutations=false`. The collection verifies the disposable Laravel nonce and database-backed sessions/cache before enabling writes. It sends JSON with the normal first-party Sanctum cookie and CSRF flow.

| Workflow | Collection and blank template |
| --- | --- |
| Purchase Orders | `STOCKMIND_Purchase_Orders.postman_collection.json`, `STOCKMIND_Purchase_Orders_Local.postman_environment.json` |
| Shipments | `STOCKMIND_Shipments.postman_collection.json`, `STOCKMIND_Shipments_Local.postman_environment.json` |

## Guarded Newman

1. Start a dedicated loopback MariaDB instance using a new test-owned temporary data directory. Verify the actual port and data directory. Use a fresh migrated schema named `stockmind_phase06_test_<12 hex digits>`. The suffix is a harness convention. Run `php scripts/stockmind-company-test-support.php verify` from `backend` with the disposable environment before seeding or migrating. [Isolation procedure](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment)
2. Use the installed Newman module. Set `NEWMAN_MODULE` if it is outside the repository. Run one workflow at a time on the disposable HTTP listener.

   ```powershell
   node scripts/stockmind-procurement-newman.cjs orders
   node scripts/stockmind-procurement-newman.cjs shipments
   ```

3. The guarded runner requires empty fixture tables, seeds temporary actors and records, starts actual Laravel on `127.0.0.1:18081`, and verifies the runtime identity. Only its in-memory Newman environment opts into mutations. It compares protected row hashes and verifies final state independently of response assertions, then stops Laravel and removes the fixtures and controlled failure trigger. Use a fresh or verified empty test schema for each run.

## Optional Postman Desktop walkthrough

Import only the public collection and blank template. Use a disposable Laravel instance started through the existing operations test router and independently verify its nonce, schema, port, database cache and session backend. Provision synthetic test actors and fixture IDs inside that verified schema only. Enter disposable fixture values locally for the demonstration and keep the template itself blank. Leave mutations disabled while verifying isolation. Enable them manually in the local Desktop environment only after **Verify disposable Laravel process** and **Initialize CSRF** succeed. Clear the temporary values and cookies afterward. [Operations HTTP setup](inventory-postman-guide.md)

- **Purchase Order.** As Company Admin, create a draft with the active supplier and its linked part, and inspect the fixed-scale cost. Change the supplier term, then update the quantity on the draft and compare the historical snapshot. Submit with the current revision, approve as Company Admin, mark ordered, and cancel with a reason. The collection exercises a Purchasing Officer's denied approval and a second tenant's 404. [Order contracts and roles](purchase-orders-api.md)
- **Shipment.** Start with an ordered PO for ten units. Save one draft with six gross and two rejected, then save a competing draft with four gross. The full reservation prevents a new arrival and over-receiving. Cancel the competing draft and allocate the four accepted units to two authorized shelves. Confirm with the final revision. Read the shipment receipt and explicitly resend the same revision to see the replay and original movement IDs. Capture replacements through the next shipment. The controlled rollback case makes one later ledger insert fail, leaving the entire receipt absent and the draft intact. [Shipment contracts and roles](shipments-api.md)

Newman runs the exported request scripts and verifies the database separately. Postman Desktop interaction is a separate check. [Phase 04 results](milestone-05-phase-04-verification.md)
