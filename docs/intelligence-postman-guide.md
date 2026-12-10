# STOCKMIND Intelligence Postman guide

Import the [Intelligence collection](../backend/postman/STOCKMIND_Intelligence.postman_collection.json) and the [blank local environment](../backend/postman/STOCKMIND_Intelligence_Local.postman_environment.json). Public exports leave fixture credentials, IDs and connection proof blank and disable mutations. Use a dedicated temporary MariaDB instance on loopback, an empty migrated `stockmind_phase06_test_<12 hex digits>` schema, and the existing [disposable test configuration](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment).

## Newman

1. Set the disposable Laravel `DB_*` variables with `DB_URL=null`, `STOCKMIND_TEST_DATADIR` to the owned instance's real temporary data directory and, if needed, `PHP_BINARY` and `NEWMAN_MODULE` to existing local executables. Use a port above 3306.
2. From `backend`, run `node scripts/stockmind-intelligence-newman.cjs`. Reserve `127.0.0.1:18081` for this runner. The runner proves the database and actual Laravel HTTP process, including nonce, sessions and cache, before supplying in-memory credentials and enabling mutations.
3. The runner exercises all six Intelligence contracts. It also uses existing Company inbox and Platform subscription endpoints to prove notification visibility after cancellation. It compares inventory, procurement, shipments, ledger and assignments before and after, then removes disposable rows and stops its HTTP process.
4. Run `node scripts/stockmind-intelligence-contention.cjs` against a separate empty disposable schema. The coordinator observes independent InnoDB connections and company-row waits, releases its test-owned blocker, checks the committed results and cleans its fixtures. The disposable DB account needs permission to query InnoDB transaction and lock metadata.

## Postman Desktop walkthrough

Start the runner with `--desktop`. It creates a private temporary environment for the verified instance. Import it locally, keep `allow_mutations=false` until explicitly using this disposable walkthrough, and keep the file private. Run the proof request first, initialize CSRF, then sign in. The proof, configured loopback destination, CSRF and explicit opt-in are required for login and writes. The full scripted walkthrough cancels a disposable subscription near the end. Use a fresh fixture for another complete run. Press Enter in the runner to remove the private export, stop the listener and clean its fixtures.

The useful order is overview, demand, settings read/replace, forecast, and recommendations. The zero-demand part shows `"0"` on eligible days and null WAPE with `zero_actual_total`. The new part returns insufficient history. The eligible supplier proposal shows on-hand 5, outstanding 12, lead position and reorder point both 11, 20 net units, and 25 at MOQ. Test the recipient's inbox before and after the Platform cancellation. Use the foreign, assigned, revoked, expired and unentitled fixture accounts to inspect the authorization responses. [Verified contracts and results](milestone-06-phase-04-verification.md)
