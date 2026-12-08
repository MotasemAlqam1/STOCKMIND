# STOCKMIND Milestone 04 Phase 04 verification

Phase 04 passed. All ten Inventory endpoints received successful responses through real Laravel HTTP against disposable MariaDB. The audit found 123 relevant routes (85 Company, 32 Platform and six authentication) and all 46 permissions. PHP syntax, Node syntax, route-to-collection matching and Git whitespace checks passed. [Opening Stock API](inventory-opening-stock-api.md) · [Stock Operations API](inventory-stock-operations-api.md)

## Newly executed regressions

| Suite | Tests or HTTP requests | Assertions | Failures | Skipped | Runtime errors |
| --- | ---: | ---: | ---: | ---: | ---: |
| Laravel SQLite 3.39.2 in memory | 105 | 1,966 | 0 | 0 | — |
| Laravel MariaDB 10.4.32 | 105 | 1,886 | 0 | 0 | — |
| Inventory Newman | 97 | 166 | 0 | 0 | 0 |
| Auth Newman | 21 | 36 | 0 | 0 | 0 |
| Platform Newman | 65 | 141 | 0 | 0 | 0 |
| Company Newman | 168 | 295 | 0 | 0 | 0 |
| Warehouse Newman | 147 | 254 | 0 | 0 | 0 |
| Catalog Newman | 147 | 270 | 0 | 0 | 0 |
| Newman total | 645 | 1,162 | 0 | 0 | 0 |

Both Laravel results are full `php artisan test --compact` runs. SQLite used an empty `:memory:` connection verified with `PRAGMA database_list`. MariaDB used its own migrated disposable schema. The Phase 03 report records the earlier focused MariaDB result of 60 tests and 1,253 assertions. That result is historical.

Newman used the existing installed module, real Sanctum cookie sessions and the loopback HTTP listener on port 18081. The runners used `stockmind-inventory-newman.cjs`, `stockmind-platform-newman.cjs` (Auth and Platform), `stockmind-company-newman.cjs`, and `stockmind-operations-newman.cjs warehouse` and `catalog`. Each schema was verified against the actual dedicated MariaDB instance and data directory on port 13409 before migrations or fixtures. The Inventory runner independently verified the Laravel HTTP runtime, database, cache, sessions and nonce before enabling in-memory mutations. Five offline guard checks blocked a development base, default mutation opt-out, missing verified nonce, wrong destination, and missing CSRF token without network traffic. The public template has no private values.

## Inventory HTTP evidence and final invariants

- Every contract ran successfully, including the five scoped reads and five writes. Guest and post-logout calls returned 401. A second tenant received 404 for foreign balance and movement IDs while successfully posting its own stock. Manager scope was applied before pagination and aggregate totals. A transfer with a hidden opposite endpoint appeared in neither list nor detail. Source and destination assignment denials were exercised separately, along with foreign endpoints, inactive shelf and part, a revoked permission, Super Admin separation, expired subscription and mandatory password change.
- Opening checked retained zeros and historical closure. Receipt, demand issue, internal-use issue, other issue, transfer and both adjustment directions were verified with exact snapshots. The transfer moved ten units between shelves, made one ledger entry and preserved total stock at 14. Adjustment retained the zero row. Manual receipts had no shipment allocation. Required notes, over-range quantity, invalid ownership input and same-shelf transfer failed validation. Insufficient stock and destination overflow returned their documented conflicts. PATCH and DELETE of a movement returned 405, and a later read returned the original snapshots.
- All five commands returned 200 for identical authorized replay and 409 for changed canonical input. A receipt test deliberately discarded the first application's body and retried using the original UUID. The replay returned the lone receipt confirmed by a history lookup. This simulated loss of the client result. Tenant separation was verified by successful use of the same UUID in the second tenant, and an Opening Stock retry normalized case and note line endings. A manager's receipt replay returned 403 after real administrative permission revocation.
- A disposable trigger rejected a ledger insert after the transfer write path reached MariaDB. Laravel returned a sanitized HTTP 500. Subsequent real HTTP reads found the source at 8, no destination row, and no movement. The fixture runner independently verified unchanged hashes for all original balances and movements, purchasing rows, confirmed shipments and allocations, replenishment data and warehouse assignments.
- Final state after the positive cases was exactly three new balance rows. The main tenant had 2 and 10 at its two shelves, and the second tenant had 4. There were ten new movements total, including one transfer, with the expected types, issue reasons and quantities. No rejected command or successful replay added a balance change or ledger row.

## Contention evidence

The existing production balance and locking implementation did not change. The 12 Phase 02 and 03 races below are retained evidence with two independent InnoDB waiters per case. [Opening Stock contention](inventory-opening-stock-api.md#verification-and-phase-04-contention) · [Stock operations contention](inventory-stock-operations-api.md#mariadb-contention)

| Retained race | Reviewed committed invariant |
| --- | --- |
| Opening, identical key and command | One balance and one movement with a 200 replay |
| Opening, same key with different payload | One committed movement and one UUID conflict |
| Opening, distinct keys for one missing pair | One balance and one eligibility conflict |
| Opening, distinct missing pairs | Two balances and movements, total 14 |
| Opening versus shelf deactivation | Winning opening leaves stock and blocks deactivation |
| Competing issues | One deduction, stock 3 |
| Opposing transfers | Two movements, balances 9 and 7, total 16 |
| Competing transfers | Source 3, winning destination 7, losing destination absent |
| Competing downward adjustments | One movement and the stored zero row |
| Duplicate receipt | One addition, quantity 5, original movement replayed |
| Independent receipts to one missing row | One balance of 10 with consecutive 0 and 5 snapshots |
| Receipt versus deactivation | Winning receipt leaves active shelf and quantity 5 |

Two new Phase 04 races ran using `php scripts/stockmind-inventory-concurrency.php --phase04`. The observer saw both distinct worker connections in `INNODB_TRX` `LOCK WAIT` on the company-row barrier before release in each case. Results below are service-level equivalents, separate from the real HTTP evidence.

| New race | Responses | Final committed outcome |
| --- | --- | --- |
| Receipt and inbound adjustment with the same UUID, quantity, note and shelf | 201 receipt, 409 `inventory_idempotency_conflict` | One movement, one balance of 5 |
| Transfer and independent receipt into the same missing destination | 201 transfer, 201 receipt | Source 5 and one destination row at 7, two movements, total 12 from base 8 plus receipt 4 |

## Fixes, files and readiness

The Inventory collection's first trial exposed two harness defects. The generated request script needed an explicit JSON Content-Type, and its test script used Newman's reserved `data` binding. Both were corrected and the final collection passed. The new contention check used an empty, previously cleaned suite schema after its preflight rejected the previously used Laravel regression schema. No production application or compatibility defects were found.

Added the Inventory collection and blank environment, its Newman entry point and isolated fixture helper, and the documentation below. The shared operations Newman runner exposes the existing workflow to Inventory. The contention runner adds only the two Phase 04 scenarios. Existing application routes, registry, frontend, schema and dependencies were preserved.

- [Postman guide and academy demonstration](inventory-postman-guide.md)
- [React Inventory handoff](react-inventory-handoff.md)

Postman Desktop interaction was not tested. The handoff is ready for owner-directed Phase 05. The six disposable schemas were dropped, owned listeners stopped and fixtures cleaned. Stopped server files and verification logs remain outside the repository. Development records, XAMPP services, existing UI polish and the study guide were preserved. No files were staged, committed or pushed.
