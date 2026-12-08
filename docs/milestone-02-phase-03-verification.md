# STOCKMIND Milestone 02 Phase 03 verification

**Result: PASS.** The Company API, compatibility regressions, six Company MariaDB contention cases, and separate-process session replay checks passed. Postman Desktop interaction was not tested. Phase 04 did not start.

## Route and test evidence

The local checkpoint remained `678807df0a1b94863e3fd4cb0b8ef44f97debd2d`. Phase 02 application changes and the existing study guide were preserved. Laravel's route manifest confirmed 32 Company endpoints, 32 Platform endpoints and the following six authentication entry points.

| Method | URI |
| --- | --- |
| GET | `/sanctum/csrf-cookie` |
| POST | `/login` |
| POST | `/logout` |
| GET | `/api/auth/me` |
| POST | `/api/auth/register-company` |
| PATCH | `/api/auth/password` |

Ran `php artisan route:list --path=api/company -v`, `php artisan route:list --path=api/platform -v`, `php artisan route:list --path=api/auth -v` and `php artisan route:list --json`. The Company collection sent successful requests to every Company endpoint and the shared tenant password action. It also covered the approved Platform employee activation restriction.

| Command from `backend` | Verified environment | Passed | Assertions | Failed | Skipped |
| --- | --- | ---: | ---: | ---: | ---: |
| `php artisan test --compact` | SQLite `:memory:`, Laravel `testing` | 67 | 857 | 0 | 0 |
| `php artisan test --compact` | MariaDB 10.4.32 on loopback port 13317, Laravel `testing`, disposable schema | 67 | 808 | 0 | 0 |

MariaDB used a fresh schema under a newly initialized data directory in the current user's temporary folder. Preflight checked the resolved database name, host and port, server version, actual data directory, and database sessions on the same connection. Only the existing 29 migrations were applied to the disposable schemas. SQLite used a memory connection confirmed by `PRAGMA database_list`.

## Newman and other HTTP results

| Collection or check | Command | HTTP address | Requests | Assertions | Failures | Skipped |
| --- | --- | --- | ---: | ---: | ---: | ---: |
| Company | `node scripts/stockmind-company-newman.cjs` | `http://127.0.0.1:18081` | 168 | 295 | 0 | 0 |
| Auth | `node scripts/stockmind-platform-newman.cjs` | `http://127.0.0.1:18081` | 21 | 36 | 0 | 0 |
| Platform | Same Auth and Platform runner | `http://127.0.0.1:18081` | 65 | 141 | 0 | 0 |
| Separate-process session and supplemental checks | `node scripts/stockmind-company-session-check.cjs` | `http://127.0.0.1:18082` and `http://127.0.0.1:18083` | 58 | Node assertions rather than Newman counts | 0 | 0 |

The full HTTP runs used Laravel `local` in the server process with debug disabled, a temporary app key, database-backed sessions, independent cookie jars where required and the configured first-party origin. They used isolated MariaDB fixtures and no bearer tokens. The new Postman environment exports blank account credentials and defaults to mutations disabled. The runner verifies the actual connection before seeding. The collection also requires the explicit opt-in and exact isolated URL and stops dependent requests on failed prerequisites.

Observed the required HTTP failure classes `401`, `403`, `404`, `405`, `409`, `419`, `422` and `429`. Verified tenant and same-tenant recipient boundaries, permitted lifecycle reads, role denials, global email uniqueness, privilege-field rejection, permission ceilings, override rollback, warehouse replacement rollback, currencies and decimal strings, and absence of sensitive fields on inspected responses. The existing Laravel authorization regression covers purchased feature entitlements and warehouse access with or without an assignment.

Capacity checks exercised creation with a remaining seat, a full plan, repeated active activation, deactivation and seat reuse, and full-plan denial through both APIs. The supplemental HTTP runner proved that explicit null permits growth, missing or malformed capacity blocks growth, and an above-limit company keeps its current employees while growth is rejected. The catalog fixture capacity was deliberately different from the purchased limit.

## MariaDB contention results

Ran `php scripts/stockmind-company-concurrency.php`. Each case used **two separate Laravel PHP worker processes** with independent MariaDB 10.4.32 connections. A coordinator held the tenant company row with `FOR UPDATE`. An independent observer confirmed two distinct InnoDB transactions simultaneously in `LOCK WAIT` before release. The workers invoked the actual services. HTTP statuses below are service outcomes or their mapped API statuses.

| Case | Expected invariant | Observed outcome and final state | Result |
| --- | --- | --- | --- |
| A. Company creation vs creation | At most one new active employee | 409 `employee_limit_reached` and 201. One active employee and one new account. | PASS |
| B. Company reactivation vs reactivation | Only one inactive target takes the seat | 200 and 409 `employee_limit_reached`. One active and one inactive employee. | PASS |
| C. Company creation vs Platform reactivation | Both entry points share the same capacity boundary | Company 201 and Platform 409 `employee_limit_reached`. One new active employee and the existing targets stayed inactive. | PASS |
| D. Company and Platform activate the same employee | Exactly one seat and at most one activation notification | Both 200 for the same employee, one active employee and one activation notification. | PASS |
| E. Role change vs permission update | The final role's ceiling governs overrides | Role change 200 and override 403. Final role `warehouse_employee`, zero incompatible override rows and no AI grant. | PASS |
| F. Subscription cancellation vs Company creation and Platform activation | A writer waiting behind cancellation sees committed eligibility | The coordinator cancelled inside its holding transaction after both workers were waiting. On release, Company returned 403 and Platform 409, both `subscription_inactive`. The subscription was cancelled, active usage stayed zero and no employee was created. | PASS |

The existing `php scripts/stockmind-concurrency-check.php` also reran its five Platform cases successfully. Both contention harnesses verified fixture cleanup. The first Company observation saw only one waiter before its deadline. Increasing the bounded observation window and polling interval yielded verified simultaneous lock waits in all six cases. The required two-waiter criterion stayed in place.

## Session and password lifecycle evidence

The independent HTTP-worker run paused an already authorized `GET /api/auth/me` immediately before Laravel's session save and verified the delayed worker process ID. A different PHP process performed the revocation. Administrative reset deleted the old session row. Laravel's normal delayed save left that row absent and its returned cookie replay failed with 401.

The second case kept the employee password unchanged across deactivate/reactivate. The test-only router deliberately exercised the database handler's late-insert path after confirming the old row was deleted. The separate worker recreated the stale row, but replay returned 401 and a fresh login returned 200. The delayed requests had been authorized earlier and were allowed to finish. The assertion concerns subsequent reuse of the old session.

Self-service password change retained the rotated current session and rejected both an older copy of that session and an independent second session. Newman also verified wrong current password, mismatched confirmation, old CSRF rejection after password change, old-password denial, and replacement-password login. The supplementary HTTP workflow observed five rejected password attempts followed by 429. These checks ran with generated disposable credentials that were not printed.

## Harness corrections and limits

- The original Company Newman run hit its overall timeout. The runner now allows a bounded 480 seconds for the full sequence and retains its ten-second per-request bound. The completed run had zero skipped requests.
- The session hook was initially registered before Laravel's provider installed its middleware binding. The test-only router now extends the resolved middleware. Both independent process scenarios passed.
- The existing contention harness now accepts a worker script and a pre-release callback so the Company cases reuse its actual lock observation. The original Platform contention cases still pass.
- No production application defect requiring a Phase 03 code change was found. Postman Desktop interaction was **NOT TESTED**. The Desktop-mode fixture startup and shutdown were verified by the runner, and the [owner walkthrough](company-admin-postman-guide.md) describes interaction with the Desktop app.
- The [React handoff](react-company-handoff.md) documents the verified contracts and client states. React implementation and browser integration remain Phase 04 work.

## Reproduce in an isolated environment

1. Use a separate MariaDB 10.4 process bound to `127.0.0.1`, a free port above 3306 and a newly created user-temporary data directory under a parent named `stockmind-*`. On XAMPP for Windows, use `mysql_install_db.exe --datadir=<verified-temp-data> --port=<test-port>`. Start `mysqld.exe --no-defaults --datadir=<verified-temp-data> --bind-address=127.0.0.1 --port=<test-port> --console` in a separate terminal. Do not start it as a Windows service or use the development data directory.
2. Connect to the explicit test host and port and check `SELECT @@port, @@datadir, VERSION()` before creating an empty schema named `stockmind_phase06_test_<12 hex digits>`. Use only test-instance credentials. From `backend` set `APP_ENV=testing`, `DB_CONNECTION=mariadb`, `DB_HOST=127.0.0.1`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_URL=null`, `SESSION_DRIVER=database`, `SESSION_CONNECTION=null`, and `STOCKMIND_TEST_DATADIR` to the verified absolute test data path.
3. Run `php scripts/stockmind-company-test-support.php verify` and confirm the expected schema, port and engine. Apply existing migrations with `php artisan migrate --force` in this verified empty schema. Use a clean disposable schema for each HTTP or contention run, or verify the previous runner emptied all fixtures before reuse. Point `NEWMAN_MODULE` at the already-installed Newman module if Node cannot resolve it.
4. Run the commands in the evidence tables. If desired, use `node scripts/stockmind-company-newman.cjs --desktop` in a separate clean schema and follow the manual guide. The Company contention runner needs access to InnoDB transaction monitoring on the isolated instance. Its worker outcomes are service assertions, while the Newman and separate-process scripts supply actual HTTP evidence.
5. Stop only the owned processes. Confirm the verified MariaDB tool target with the port and data directory before shutting it down. Confirm fixture rows and temporary credential exports are gone. For SQLite, set `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:` in a separate testing shell and verify the resolved connection before running Laravel.

## Cleanup and Git state

Verified zero fixture, session, and cache rows in all three disposable schemas. The owned MariaDB process, the owned PHP servers, and listeners on ports 13317 and 18081–18083 stopped. The private Desktop environment was removed. The automatic command safety control rejected recursive removal of the stopped test instance's temporary directory. That directory remains under the current user's temporary folder, outside the workspace. No alternate deletion was attempted.

The development database, existing account credentials, schema, project dependencies, and development services were untouched. The approved planning documents and existing study guide remain in place. PHP and Node syntax checks and `git diff --check` passed. Nothing was staged, committed, or pushed.
