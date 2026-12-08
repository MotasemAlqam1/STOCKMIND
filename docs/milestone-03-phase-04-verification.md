# STOCKMIND Milestone 03 Phase 04 verification

Phase 04 passed on 8 December 2026. All 43 new endpoints received successful requests through Laravel over HTTP, and all eight required MariaDB contention scenarios passed.

This report records new Phase 04 evidence for the Warehouse and Catalog backend. The [Warehouse API](warehouse-api.md), [Catalog and Supplier API](catalog-supplier-api.md), and [business rules](milestone-03-business-rules.md) define the expected contracts. The Phase 02 and 03 reports are historical evidence.

## Route and permission verification

| Command or source | Observed result |
| --- | --- |
| `php artisan route:list --path=api/company -v` | 75 routes, including 32 original Company Administration, 18 warehouse, and 25 catalog routes |
| `php artisan route:list --path=api/platform -v` | 32 Platform routes |
| `php artisan route:list --path=api/auth -v` | Three `/api/auth/*` routes. `GET /sanctum/csrf-cookie`, `POST /login`, and `POST /logout` bring authentication to six. |
| JSON route manifest and permission registry | 113 relevant routes and 46 existing permissions. The 43 operations in the React handoff match their registered route and permission middleware. |

The real Warehouse collection verified the static `GET /api/company/warehouses/options` route. Dynamic identifier routes use numeric constraints, and the nested routes verify the bound tenant and parent chain. Platform and administrative routes kept their established registrations.

## New Laravel regression runs

From `backend`, ran `php artisan test --compact` once against each verified database environment. The SQLite preflight saw an empty `:memory:` connection. The MariaDB preflight verified the actual engine, schema, port, and data directory before applying existing migrations to the empty disposable schema. The regression runs cover authentication, hybrid permissions, Company and Platform APIs, employee capacity, warehouse assignments and hierarchy, part capacity and SKU, supplier terms, and operational history.

| Engine | Passed | Assertions | Failed | Skipped |
| --- | ---: | ---: | ---: | ---: |
| SQLite in memory | 90 | 1525 | 0 | 0 |
| Disposable MariaDB 10.4.32 | 90 | 1460 | 0 | 0 |

The Catalog SKU regression forces a real duplicate-key condition on SKU, verifies rollback and retry, forces exhaustion at three attempts, and distinguishes a duplicate barcode from a retryable SKU collision. Those specific cases use the Laravel suite. Successful automatic SKU generation and immutable SKU updates also ran over HTTP, with parallel unique generation covered by contention scenario D.

## HTTP coverage and verification approach

The [Warehouse](../backend/postman/STOCKMIND_Warehouse.postman_collection.json) and [Catalog](../backend/postman/STOCKMIND_Catalog.postman_collection.json) collections require the verified disposable loopback HTTP process. The [Warehouse](../backend/postman/STOCKMIND_Warehouse_Local.postman_environment.json) and [Catalog](../backend/postman/STOCKMIND_Catalog_Local.postman_environment.json) environment templates keep fixture IDs, credentials, and runtime proofs blank and writes disabled. The shared runner resolves the database configuration before seeding. The HTTP runtime then independently proves its actual MariaDB schema, port, engine, application environment, database-backed sessions, database cache isolation, and per-run nonce. Request scripts keep the exact loopback origin, require mutation opt-in, refresh XSRF from session cookies, validate IDs, and stop dependent requests on failed prerequisites. Eight offline checks confirmed that the guards block an ordinary development address, explicit non-opt-in, absent proof, and an unexpected destination. Those guard checks sent no HTTP traffic.

The two runner executions used `node scripts/stockmind-operations-newman.cjs warehouse` and `node scripts/stockmind-operations-newman.cjs catalog` at `http://127.0.0.1:18081`, with separate disposable MariaDB schemas on port 13404. `node scripts/stockmind-platform-newman.cjs` ran Auth and Platform on their own schema, and `node scripts/stockmind-company-newman.cjs` used a separate schema. The existing Newman dependency was reused with `NEWMAN_MODULE`. There was no installation. Newman used real Laravel cookie and CSRF behavior.

| Collection | HTTP requests | Assertions | Failed | Skipped | Runtime errors | Milestone 03 endpoint coverage |
| --- | ---: | ---: | ---: | ---: | ---: | --- |
| Warehouse | 147 | 254 | 0 | 0 | 0 | 18 of 18 |
| Catalog | 147 | 270 | 0 | 0 | 0 | 25 of 25 |
| Auth | 21 | 36 | 0 | 0 | 0 | Regression |
| Platform | 65 | 141 | 0 | 0 | 0 | Regression |
| Company | 168 | 295 | 0 | 0 | 0 | Regression |
| Total | 548 | 996 | 0 | 0 | 0 | 43 of 43 |

### Coverage by behavior

- **Warehouse hierarchy.** All 18 endpoints passed. Coverage includes filtering, pagination, ground and basement floors, code and floor-number uniqueness, metadata validation, and explicit root/floor/shelf activation and deactivation. Company Admin controls root creation and lifecycle. Assigned staff see their allowed active warehouses. An assigned Manager managed a child floor, an unassigned Manager could not edit the warehouse, and a permission revocation blocked Warehouse Officer reads. The second tenant could list its own warehouse and received 404 for the first tenant's warehouse. The suite also checks unauthorized root actions, missing identifiers, and actual parent mismatches. Child-first deactivation preserved descendants and assignments. Parent activation left inactive children unchanged.
- **Purchased warehouse capacity.** An active warehouse consumed the one remaining seat. Creating or reactivating another returned `warehouse_limit_reached`. Creating floors and shelves and repeating an already-active transition consumed no additional seat. Safe deactivation restored availability. Explicit null allowed growth. Missing and invalid capacity returned `warehouse_limit_unavailable`. Above-limit tenants retained their records and could edit metadata. The live catalog plan had different limits from the purchased snapshot. Dashboard and plan usage used the purchased values and active counting.
- **Storage dependencies.** The real HTTP suite reached checks for active descendants, positive stock on warehouse, floor, and shelf paths, an open PO, a draft shipment, and draft floor/shelf allocations. It verified successful child-first deactivation of an empty hierarchy and of a zero-stock hierarchy with completed history. The runner compared before/after database row hashes for inventory, movements, purchases, purchase lines, shipments, shipment items, allocations, replenishment settings, and warehouse assignments. All were preserved.
- **Catalog and capacity.** All six category and six part operations passed with real HTTP, including visible same-tenant categories, field allowlists, barcode uniqueness, part metadata search, SKU generation and immutability, and inactive-parent rules. Active parts blocked category deactivation. Positive stock, open PO items, or draft shipment items blocked relevant parts. A zero-stock part with completed history could deactivate. A finite seat was consumed and released under the same active-part count used by Dashboard and plan usage. The suite exercised over-limit, null, missing, and invalid snapshots. Supplier terms did not consume a part seat.
- **Suppliers and terms.** All six supplier and seven supplier-part operations passed. An inactive pair remained unique and was reactivated using its original ID. Cross-tenant or mismatched parents and disallowed roles received the established denials. Revoking part view blocked forward and reverse link reads and term writes. Purchasing Officer history hid inactive part details, including from name search. Requests rejected zero, negative, JSON numeric, and over-precision costs, invalid lead time, and zero minimum quantity. MariaDB returned `999999999.999` exactly through a separate read and the link used JOD company currency. Historical order lines kept the captured price after a separate term update.

The combined HTTP negative matrix observed 401 on guest and post-logout calls, 403 on standard role, assignment, password, and company/subscription gates, 404 on tenant and scoped-parent lookups, 405 on unsupported DELETE, 409 on verified business conflicts, 419 on a write without the CSRF header, 422 on field/query failures, and 429 with `Retry-After` on the existing shared tenant password limiter. Full regression covered role ceilings and existing authorization behavior. The prior specialized tenant session-revocation evidence was retained.

## Genuine MariaDB contention

Executed `php scripts/stockmind-operations-concurrency.php` on an independent disposable MariaDB 10.4.32 schema. Each row represents two independent Laravel CLI workers and a separate observer connection. The coordinator held the tenant company row, observed both unique worker connections in `INNODB_TRX` state `LOCK WAIT`, then released the company lock. Worker outcomes are service-level equivalents of HTTP statuses. Newman supplies separate actual HTTP evidence. The final checks read committed state.

| Scenario | Workers / observed waits | Responses in command order | Committed state | Result |
| --- | --- | --- | --- | --- |
| A. Warehouse create vs create | 2 / 2 | 409 `warehouse_limit_reached`, 201 | One warehouse, active | PASS |
| B. Warehouse reactivation vs reactivation | 2 / 2 | 409 `warehouse_limit_reached`, 200 | Two warehouse records, one active | PASS |
| C. Part create vs create, one seat | 2 / 2 | 409 `part_limit_reached`, 201 | One part, active | PASS |
| D. Part create vs create, two seats | 2 / 2 | 201, 201 | Two active parts with distinct valid `PART-` ULIDs | PASS |
| E. Part create vs reactivation | 2 / 2 | 201, 409 `part_limit_reached` | Two part records, one active | PASS |
| F. Subscription cancel vs part create | 2 / 2 | 200 cancel, 403 `subscription_inactive` | Cancellation committed before the capacity writer checked eligibility. Zero parts. | PASS |
| G. Duplicate supplier-part creation | 2 / 2 | 409 `supplier_part_exists`, 201 | One original pair with exact `1.000` cost | PASS |
| H. Warehouse deactivate vs child create | 2 / 2 | 200 deactivate, 409 `warehouse_inactive` | Inactive warehouse and zero newly created floors | PASS |
| I. Additional category deactivate vs part activate | 2 / 2 | 409 `category_has_active_parts`, 200 activate | Active category and one active part | PASS |

All planned scenarios and the focused category case passed. The fixture coordinator removed its rows afterward. Future inventory and procurement writers must continue to take the same company lock before touching dependent rows. Those later workflows were outside this verification.

## Confirmed correction

Company Newman's dashboard fixture historically expected `warehouse_count=3`, which included one inactive warehouse. Phase 02 explicitly approved and implemented a count of active warehouses. The first Company run reached request 007 and failed this stale assertion. The fixture has two active warehouses, so the expectation now reads `2`. Other expectations and fixture state are unchanged. No application source changes were required in Phase 04.

## Handoff and safety

- Created the two Postman collections and blank environments, one shared guarded Newman runner, isolated fixture and HTTP proof utilities, the contention coordinator, this report, the [Postman guide](warehouse-catalog-postman-guide.md), and the [React handoff](react-warehouse-catalog-handoff.md).
- Updated only the affected assertion in the existing Company collection. The Auth and Platform collections, Warehouse and Catalog API implementation, migrations, dependency definitions, frontend work, and owner study guide were preserved.
- Postman Desktop is installed locally. Interactive Desktop verification is **NOT TESTED**. The manual guide is ready and Newman supplies the actual HTTP evidence.
- The test-owned MariaDB coordinator verified the data directory a final time, dropped all six owned schemas, and shut down its server. The final listener check found both port 13404 and HTTP port 18081 closed. The stopped data directory and verification logs remain in the disposable `stockmind-m03p04-WVfpuw` folder outside the repository. Older temporary directories were left in place.
- Development data, XAMPP, real credentials, and the Git checkpoint were preserved. `git diff --check` passed. `main` and the local `origin/main` reference both remained at `6506c47b51bc40378445564d9f1f49d1a3aca521`, with no staged changes or push.
- The verified contracts and React handoff are ready for Phase 05. Phase 05 remains pending owner direction.
