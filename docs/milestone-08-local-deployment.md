# Milestone 08 local deployment

The approved graduation deployment is Windows loopback only with zero hosting cost. The launcher reuses installed XAMPP MariaDB and PHP, the installed frontend dependencies and local Ollama. The optional Stripe sandbox workflow requires internet. Public hosting and production verification are deferred. [Demo data and role guide](graduation-demo-guide.md)

The workflow below documents the frozen graduation setup. For a separate v1.3.0 candidate rehearsal and a future authorized staging environment, use the candidate guide and hosting checklist. [Candidate rehearsal](v1.3.0-graduation-demo-guide.md) · [Hosting gates](v1.3.0-release-checklist.md#hosting-acceptance--pending)

## Start the local demo

1. Use an initialized, separate MariaDB data directory named `data` under a direct `%TEMP%\stockmind-graduation-<label>` directory. Use a prepared Phase 04 demo schema or restore a verified demo backup into a fresh schema. If a new MariaDB instance is needed, initialize just its system tables using the existing XAMPP `mysql_install_db.exe --datadir=<absolute-demo-data> --port=<port>`. An application backup supplies the application tables. The launcher never runs migrations or seeds the database.
2. Load the private **demo** `APP_KEY`, `DB_USERNAME` and, when applicable, `DB_PASSWORD` into the current PowerShell process from private storage. For restoration use the same demo app key as the source. Use the separate demo and platform passwords for browser sign-in. Keep them out of terminal output, scripts, Git, screenshots and Postman exports.
3. Run from the repository root in Windows PowerShell. The explicit examples use the verified Phase 04 rehearsal directory and a prepared schema. Change them only to another verified demo target.

~~~powershell
$demoRoot = Join-Path $env:TEMP 'stockmind-graduation-m08p04'
$schema = 'stockmind_graduation_demo_abb008040007'
$local = '.\backend\scripts\stockmind-local.ps1'

# For this prepared rehearsal instance only
$private = Get-Content (Join-Path $demoRoot 'private-settings.json') -Raw | ConvertFrom-Json
$env:APP_KEY = $private.app
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''

& $local -Action Start -DemoRoot $demoRoot -Schema $schema
& $local -Action Health -DemoRoot $demoRoot
# Open http://127.0.0.1:18219/login
~~~

| Service | Default |
| --- | --- |
| MariaDB | XAMPP binary, script-owned, `127.0.0.1:13490` and the verified demo data directory |
| Laravel | Script-owned PHP local server, `http://127.0.0.1:18218` |
| React | Script-owned Vite preview of a fresh local production build, `http://127.0.0.1:18219` |
| Ollama | Existing protected loopback listener `127.0.0.1:11434`, with `qwen3.5:4b` already installed |
| Scheduler | One owned worker invokes `php artisan schedule:run` once per UTC minute. The existing Inventory Intelligence job is hourly. |

Use `127.0.0.1` consistently for both browser origins. The launcher sets the exact React origin for CORS and the Sanctum stateful host and port. The session cookie is host-only, HttpOnly, SameSite=Lax and scoped by demo schema. The local HTTP profile uses a readable XSRF cookie. Credentials and app key are inherited only by the process, and the caller's deployment environment is restored on exit. The health check validates the recorded listeners, MariaDB identity, Laravel JSON connectivity, React deep-link fallback, CSRF cookies, allowed CORS origin and scheduler heartbeat. It reports Ollama model readiness separately. [Launcher](../backend/scripts/stockmind-local.ps1) · [Scheduler worker](../backend/scripts/stockmind-local-scheduler.ps1)

Optional `-DbPort`, `-ApiPort`, `-FrontendPort` and `-Xampp` select existing local tools and distinct free ports. Keep the recorded state file. The launcher checks PID, executable and process creation time before stopping its own processes. MariaDB must also match the recorded loopback listener and resolved data directory before graceful shutdown.

## Restart, backup and recovery

Close demo tabs and allow any writes to finish before stopping. The scheduler drains its current tick and the launcher shuts down its MariaDB process gracefully.

~~~powershell
& $local -Action Stop -DemoRoot $demoRoot
& $local -Action Start -DemoRoot $demoRoot -Schema $schema
& $local -Action Health -DemoRoot $demoRoot
~~~

Take the baseline backup before making rehearsal changes. Read the returned backup ID, then choose a **new** schema name for each recovery or reset. The launcher only restores an owned backup with a matching SHA-256 manifest and verifies the resulting ledger and accepted shipment counters. Recovery can run with the isolated DB already up or can start and stop a temporary owned DB process. When bringing a backup to a newly initialized isolated directory, keep the dump and manifest together.

~~~powershell
& $local -Action Backup -DemoRoot $demoRoot
$backupId = '<id printed by Backup>'
$resetSchema = 'stockmind_graduation_demo_' + [guid]::NewGuid().ToString('N').Substring(0,12)

& $local -Action Stop -DemoRoot $demoRoot
& $local -Action Restore -DemoRoot $demoRoot -BackupId $backupId -Schema $resetSchema
& $local -Action Start -DemoRoot $demoRoot -Schema $resetSchema
& $local -Action Health -DemoRoot $demoRoot
~~~

The backup captures a point-in-time logical snapshot with no application database name in the SQL. Reset means switching to a newly restored baseline. Recovery means switching to a newly restored recent backup. Existing schemas, sessions and chats remain intact. Database credentials, app key, synthetic dumps, run logs, PID state and browser profiles stay outside the repository. Store the key separately and restrict access to dumps. The demo SQL backup is plaintext.

## Offline and optional Stripe

- The core demo uses loopback HTTP and its local build. If Ollama is stopped, start the installed app or run `ollama serve` with a loopback binding and check `ollama list`. The launcher reports degraded AI availability while core workflows remain usable. It downloads no models. Use the retained bilingual evidence if the local model cannot run.
- The standard launcher disables Stripe Checkout and clears provider credentials. For a separate authorized sandbox presentation, use the earlier isolated setup with the matching test account, test key, listener signing secret and exact frontend return origin. Stripe CLI 1.55.15 is installed. Its `listen --forward-to http://127.0.0.1:<sandbox-api-port>/api/webhooks/stripe` workflow requires internet and should stay in the operator's dedicated sandbox terminal. Use the retained USD 1.25 sandbox fulfillment and replay evidence for the graduation presentation. [Sandbox configuration and evidence](stripe-webhooks-api.md#stripe-sandbox-verification)

## Postman Desktop and troubleshooting

- Import tracked collections and blank environments. Use the React origin for `Origin` and the verified Laravel loopback URL as the base. Initialize CSRF, sign in, check account status and Warehouse or Inventory reads, and compare Vertex with restricted Nova or non-entitled Atlas. Use separate sessions. Leave mutation opt-in off for this baseline.
- For guarded writes or signed synthetic webhook tests use the separate test schema and repository runner conventions. Keep private cookies, signing material and fixture proofs out of exports. Record Desktop results separately from Newman. [Manual checklist](graduation-demo-guide.md#postman-desktop-manual-checklist)
- If a port is occupied, identify its owning process using `Get-NetTCPConnection` and use free demo ports. Keep the 3306 development service running. For 401/419, confirm both origins use the same loopback spelling, use a fresh browser session after switching schemas and repeat CSRF initialization. Use the private run directory for startup and scheduler diagnostics.
- For cleanup, run `Stop` and verify all owned listeners are gone. Resolve the exact temporary directory and confirm its ownership, matching backup and data paths. Retain referenced backups, private app keys and datasets with chat history. Use only permitted cleanup for known disposable files. Leave any directory whose ownership or safe cleanup is uncertain.

## Verified rehearsal

| Check | Result |
| --- | --- |
| Startup and health | MariaDB 10.4.32, Laravel, React, Sanctum cookies/CORS and installed Ollama 0.40.21 were ready. A duplicate start was refused. |
| Restart and reset | Stopped and restarted the same schema in 13.98 s. Switched to a fresh baseline restore with the same 226 stock movements, 51 units and two confirmed allocation receipts. |
| Backup and recovery | Restoring over an existing schema was refused. The stopped-stack restore verified a new schema in 6.58 s. Starting it took 14.41 s, and Chrome reopened the saved 8-unit AI answer and its reference. Source schemas were preserved. |
| Offline browser and local AI | Chrome 158.0.8127.108 loaded inventory, procurement, forecast and manual billing with non-loopback browser requests blocked. A deliberate external probe was blocked. The app returned a grounded 8-unit Ollama answer with references in 11.10 s. The rehearsal used browser request isolation rather than disabling the host network. |
| Scheduler and shutdown | Multiple scheduler ticks returned success. A forced run of the scheduled Intelligence callback took 65.35 ms and left the inbox at one alert. Shutdown removed the owned listeners while the development MariaDB, existing Vite and Ollama stayed running. |
| Code and regression | Verified 153 relevant routes, 46 permissions, PowerShell syntax and Git whitespace. Reused Phase 04's 158 passing tests on each engine and the earlier real Stripe sandbox evidence. |

Postman Desktop remains a manual checklist. No hosted deployment, broad load test or additional Stripe payment was performed. The local rehearsal is ready for release verification after authorization. [Retained regression and sandbox evidence](milestone-08-e2e-verification.md)
