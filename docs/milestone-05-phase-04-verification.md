# STOCKMIND Milestone 05 Phase 04 verification

Phase 04 exercises all 18 procurement contracts against real Laravel HTTP on a verified disposable MariaDB 10.4.32 instance. The route audit found 141 relevant routes (103 Company, 32 Platform, six auth/CSRF) and 46 existing permissions. PHP syntax, Node syntax, collection route bindings and Git whitespace checks passed. [Purchase Orders API](purchase-orders-api.md) · [Shipments API](shipments-api.md)

## Application and collection checks

New full runs passed **118 tests and 2,334 assertions on SQLite 3.39.2** and **118 tests and 2,241 assertions on disposable MariaDB 10.4.32**. SQLite was verified in memory. The MariaDB launcher verified its owned loopback listener, actual engine and data directory, migrated disposable schema and database-backed sessions before tests. Newman also proved the actual HTTP nonce, application environment, schema, cache and session driver before enabling mutations.

Both new collections leave sensitive environment fields blank and mutations disabled. Offline tests on each collection verified the development base, default mutation opt-out, missing server proof, wrong destination and missing CSRF paths were blocked, and a correctly initialized synthetic write passed the guard. Newman trials caught a missing foreign supplier template variable, an incorrect logout status, a numeric expectation for the string-valued balance count, and request names that resolved fixture IDs before route coverage was counted. The collection packages were corrected. Application code needed no changes. [Postman guide](procurement-postman-guide.md)

## Newman results

| Collection | Requests | Assertions |
| --- | ---: | ---: |
| Purchase Orders | 41 | 65 |
| Shipments | 73 | 124 |
| Auth | 21 | 36 |
| Platform | 65 | 141 |
| Company | 168 | 295 |
| Warehouse | 147 | 254 |
| Catalog | 147 | 270 |
| Inventory | 97 | 166 |
| Total | 759 | 1,351 |

Final runs had zero failures, skips, or runtime errors. Each procurement collection registered all nine contracted paths on successful real HTTP responses. Postman Desktop interaction was not tested. Public exports contain no credential values.

## HTTP invariants

Purchase Order tests verify commercial snapshots, exact decimal totals, inactive resources and supplier-part rules, cross-tenant scoping, creator and approval permissions, frozen approved terms, ordered and cancelled transitions, and rejection reasons. The isolated state checker found one cancelled order at the original price and one rejected order at the changed term price, with zero new shipments, balances or movements.

Shipment tests record a six-unit physical arrival with two rejected, reserving six until confirmation. A second draft reserves four, rejects an over-limit inspection, and releases its reservation on cancellation. The posted worksheet allocates four accepted units across two shelves. A later replacement shipment posts six and completes the order at ten accepted, twelve gross and two rejected. A separate manual receipt adds two units without changing the order counter. The committed ledger has four immutable rows, including three deterministic shipment-linked receipts, and shelf quantities end at 11 and 1.

The lost-response walkthrough ignores the initial confirmation body, reads the durable receipt and explicitly retries the same revision. The 200 replay returns identical movement IDs and snapshots. Before and after confirmation, arrival time and worksheet revision match on MariaDB. Opening Stock at an untouched shelf is rejected after the procurement receipt. The test-only trigger rejects the second ledger insert of another shipment after an earlier allocation was processed. HTTP returns a sanitized 500. The order stays ordered with zero accepted, the shipment stays draft with five gross reserved, and its part has zero new balances or movements. Protected fixture hashes and the final committed rows are checked independently of HTTP assertions.

## Contention evidence

The seven Phase 02 purchase-order races and nine Phase 03 shipment races remain valid. They already cover duplicate confirmation, shipment mutations and concurrent receipt/confirmation. These 16 procurement scenarios are retained evidence. [Purchase Order results](purchase-orders-api.md#verification) · [Shipment results](shipments-api.md#verification)

The manual Inventory writer's Phase 03 balance logic was extracted into the shared transaction-owned writer. Since every Milestone 04 inventory contention scenario exercises that path, Phase 04 reran the five Opening Stock cases, seven stock operation cases and two Phase 04 Inventory cases. All 14 passed with two independent InnoDB waiters in each case. Final assertions covered balance identity and snapshots, transfer conservation, replay, deactivation and concurrent missing-balance creation. [Inventory contention matrix](milestone-04-phase-04-verification.md#contention-evidence)

Two new procurement races used the Phase 04 scenarios in `php scripts/stockmind-shipment-concurrency.php --phase04`. An independent observer saw both connections in `INNODB_TRX` `LOCK WAIT` before releasing the company-row lock.

| Race | Observed and committed |
| --- | --- |
| Shipment confirmation vs Opening Stock on an untouched shelf | Opening posted first. Confirmation returned 200, opening returned 201, eight total units and two movements, with six accepted on the order. |
| Shipment confirmation vs revoking the manager's confirm permission | Confirmation committed first. Both calls returned 200, with one linked receipt, six accepted units and the permission revoked. Both branches of the runner enforce zero stock from any denied confirmation. |

The guarded fixtures reuse the approved schema and existing authorization. All three disposable schemas finished with zero user, session, procurement and inventory fixture rows and zero test triggers. The owned Laravel and MariaDB listeners stopped. Test logs remain outside the repository. Shipment cancellation retains its documented lack of cancellation actor/time/reason fields. Inspection stays a draft worksheet without an independent audit state. React integration is ready for owner-directed Phase 05. [React handoff](react-procurement-handoff.md)
