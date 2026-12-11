# STOCKMIND graduation demo

The local demo uses a separate MariaDB instance, a new empty schema, the current React workspace and synthetic auto-parts records. The setup reuses the platform and subscription seeders, user factory, inventory writer, procurement services and Intelligence alert evaluator. [Demo entry point](../backend/scripts/stockmind-graduation-demo.php)

## Set up an isolated local instance

1. Start a dedicated MariaDB instance on `127.0.0.1` with a free port above 3306 and a new `%TEMP%/stockmind-graduation-<label>/data` directory. On XAMPP Windows, initialize that directory using `mysql_install_db.exe --datadir=<absolute-demo-data> --port=<demo-port>`, then start `mysqld.exe --no-defaults --datadir=<absolute-demo-data> --bind-address=127.0.0.1 --port=<demo-port> --console` in its own terminal. Use a demo-only DB account and instance. Leave XAMPP's existing service and data directory alone.
2. Connect explicitly by TCP to the dedicated host and port. Run `SELECT @@port, @@datadir, VERSION();` and confirm the port, absolute disposable directory and MariaDB version. Create a new empty schema named `stockmind_graduation_demo_<12 lowercase hex digits>` on that connection using `utf8mb4`. Use the schema name in the next step.
3. Set the following process-local variables in a new PowerShell terminal. Choose the actual loopback ports and directory. Load a private Laravel app key and two distinct 12–72 byte passwords from private storage into `APP_KEY`, `STOCKMIND_ADMIN_PASSWORD` and `STOCKMIND_DEMO_PASSWORD`. Use private DB credentials for `DB_USERNAME` and `DB_PASSWORD`. Keep these values off screen and outside Git.

```powershell
$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:18218'
$env:FRONTEND_URL = 'http://127.0.0.1:18219'
$env:SANCTUM_STATEFUL_DOMAINS = '127.0.0.1:18219'
$env:DB_CONNECTION = 'mariadb'
$env:DB_URL = 'null'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '13490'
$env:DB_SOCKET = ''
$env:DB_DATABASE = '<verified-empty-demo-schema>'
$env:STOCKMIND_DEMO_DATADIR = '<verified-absolute-demo-data-directory>'
$env:APP_CONFIG_CACHE = Join-Path $env:STOCKMIND_DEMO_DATADIR 'unused-app-config.php'
$env:SESSION_DRIVER = 'database'
$env:SESSION_CONNECTION = 'null'
$env:SESSION_COOKIE = 'stockmind_graduation_demo'
$env:SESSION_DOMAIN = 'null'
$env:SESSION_SECURE_COOKIE = 'false'
$env:CACHE_STORE = 'database'
$env:DB_CACHE_CONNECTION = 'null'
$env:DB_CACHE_LOCK_CONNECTION = 'null'
$env:STRIPE_CHECKOUT_ENABLED = 'false'
$env:STRIPE_SECRET_KEY = 'null'
$env:STRIPE_WEBHOOK_SECRET = 'null'
$env:STRIPE_ACCOUNT_ID = 'null'
$env:AI_PROVIDER = 'ollama'
$env:OLLAMA_BASE_URL = 'http://127.0.0.1:11434'
$env:OLLAMA_MODEL = 'qwen3.5:4b'
$env:STOCKMIND_ADMIN_EMAIL = 'platform@stockmind-demo.test'
```

From `backend`, run:

```powershell
php scripts/stockmind-graduation-demo.php setup
php scripts/stockmind-graduation-demo.php verify
php artisan serve --host=127.0.0.1 --port=18218
```

The setup command verifies the connected server identity and requires an empty schema before applying the existing migrations. The verify command reads the row counts, reconstructs balances and confirmed receipts from the ledger, compares the purchase order counters and runs the actual Intelligence services. In a separate terminal in `frontend`, set `VITE_API_URL=http://127.0.0.1:18218` and run `npm.cmd run dev -- --host 127.0.0.1 --port 18219 --strictPort`. For a locally built copy, use the same Vite API URL at build time and serve the build on the configured frontend origin with SPA fallback.

**Reset between rehearsals.** Stop the demo Laravel process and close its browser profile. Recheck the disposable DB endpoint, create another empty matching schema and point `DB_DATABASE` at it. Run `setup` and `verify`, then restart against the new schema. The previous schema, including chat history, stays intact. Use this same procedure after a partially initialized setup. Stop the owned MariaDB process when finished.

## Roles and opening data

| Demo sign-in | Access |
| --- | --- |
| `platform@stockmind-demo.test` | Super Admin. Use the separate platform password. |
| `admin.vertex@stockmind-demo.test` | Vertex Enterprise Company Admin with Forecasting and AI. |
| `admin.atlas@stockmind-demo.test` | Atlas Business Company Admin with Forecasting and no AI entitlement. |
| `manager.vertex@stockmind-demo.test`, `operator.vertex@stockmind-demo.test`, `buyer.vertex@stockmind-demo.test` | Warehouse Manager, Warehouse Employee and Purchasing Officer. They share the demo tenant password and are assigned to Amman Central only. Use authorized API actions for employees. The operational React workspace is for Company Admin. |
| `admin.nova@stockmind-demo.test`, `admin.orbit@stockmind-demo.test`, `admin.summit@stockmind-demo.test`, `admin.horizon@stockmind-demo.test` | Expired subscription, pending company/subscription, suspended company and rejected company respectively. |

## Demonstration sequence

1. Register a fictional company. Sign in as Super Admin, approve it, create a monthly subscription and confirm the manual payment. Return to its Company Admin account to show operational access and recorded billing. Show Nova or Orbit for the restricted account path.
2. In Vertex, open employee details, inspect the effective permissions and Amman Central assignment, then revoke and restore a supported employee permission. Demonstrate an assigned and unassigned warehouse in a private API session. Atlas can see its own depot and alternator.
3. Browse Amman Central, Ground/PICK-A01 and Mezzanine/BULK-B02. Create a practice category and part, or use the untouched `SPK-710` for Opening Stock. Transfer some units between shelves, issue a unit and compare the inventory totals and the corresponding history.
4. Read `PO-DEMO-204` at 389.000 JOD. The first confirmed shipment received 10, rejected 2 and posted 8 across two shelves. The second draft holds a gross reservation of 4, with 1 rejected and 3 allocated. Confirm the draft to see inventory rise from 8 to 11, accepted quantity rise from 8 to 11, and outstanding fall from 12 to 9. Rejected and reserved units remain separate.
5. Filter Inventory Intelligence to Amman Central. Select a 100-day demand window. Brake pads `BRK-204` show 200 fulfilled units and a seven-day forecast of 14.000. Oil filters `OIL-108` show 20 units and slow movement. Drums `DRM-030` show 100 observed zero-demand days and dead stock. Cabin filters `CAB-022` show zero on hand and immediate risk. Unused spark plugs `SPK-710` show insufficient history. Use the seeded inbox alert and explain that the history tracks fulfilled issues.
6. Open cabin-filter recommendations. The preferred supplier has a three-day lead time, reorder point 5 and target 19. MOQ raises 19 to 24 at 8.250 JOD each, or 198.000 JOD. The alternate shows 23 at 182.850 JOD with a seven-day lead time. Open the purchase-order handoff, review the prefilled quantities and click Create only when ready. Verify that opening the form alone creates zero orders.
7. Ask Vertex's assistant for brake-pad stock in English and Arabic with the stock intent and Amman Central/BRK-204 selected. The initial answer is 8 units, or 11 after confirming the draft shipment. Show the source references. Sign in as Atlas to show the non-entitled state.
8. Show manual billing and the app's verified Checkout status. Checkout stays disabled in this demo launcher. Present the retained USD 1.25 Stripe sandbox, signed webhook and duplicate-delivery evidence when showing paid Stripe behavior. The isolated demo does not need another payment. [Stripe sandbox results](stripe-webhooks-api.md#stripe-sandbox-verification)

The local warehouse, billing and procurement workflows work without internet. Ollama can answer locally with the installed model. If the provider is unavailable, show the application's unavailable state and use the retained bilingual results. Use the local synthetic fixture and retained sandbox evidence if Stripe is unreachable. [Phase 04 results](milestone-08-e2e-verification.md)

## Postman Desktop manual checklist

- Import the tracked collections and blank environments. Point requests only at a verified isolated Laravel origin. Use separate cookie jars or sign out between test identities. Keep passwords, cookies and proof values private.
- Run CSRF initialization and login. Confirm pending versus operational account state, own tenant results, one denied warehouse and paid manual billing. Leave mutation opt-in off for read walkthroughs.
- For guarded writes use the documented disposable test proof and explicit mutation opt-in. Keep proof-enabled test runners on a separate test schema from the graduation dataset. Check stock replay, shipment confirmation and accepted-only ledger changes, Intelligence and AI entitlement responses. Use the existing synthetic Stripe Newman runner for webhook fixture replay.
- Record the Desktop version, workflow statuses and observed outcomes separately from Newman. Export collection and environment templates with blank sensitive values. Clear the demo cookie jar when done. [Guarded Newman setup](milestone-07-final-verification.md#reproduce-the-guarded-http-checks)
