# STOCKMIND

STOCKMIND is a bilingual, multi-tenant inventory system for auto-parts businesses. It brings warehouse operations, purchasing, replenishment, subscriptions, and administration into one application. **v1.2.0 is the frozen graduation baseline.** This worktree contains the local **v1.3.0** Employee Workspaces candidate. The jury application was verified on an isolated Windows loopback setup. [Release notes](CHANGELOG.md) · [Final verification](docs/v1.2.0-final-release-verification.md) · [Jury demonstration](docs/showcase-jury-demo-guide.md)

## Implemented features

| Area | Workflows |
| --- | --- |
| Public and account pages | English and Arabic landing page, reference pricing, registration, sign-in, and restricted account-status views |
| Platform and Company administration | Dashboards, company approvals, employees, permissions, warehouse assignments, plans, subscriptions, manual payment records, and notifications |
| Warehouses and catalog | Warehouses, floors, shelves, categories, bilingual part names and search, supplier terms, and private product images |
| Inventory and procurement | Opening stock, receipts, issues, transfers, adjustments, movement history, purchase orders, inspection, allocation, and shipment confirmation |
| Inventory Intelligence | Fulfilled-demand history, moving-average forecasts, chronological backtesting, supplier purchase recommendations, and replenishment alerts |
| Stripe sandbox and local AI | Fixed-term sandbox Checkout with signed webhook fulfillment, and an English and Arabic Ollama assistant grounded in authorized data |

All five roles use React workspaces with English LTR, Arabic RTL, and light and dark themes. Super Admin uses the platform workspace. Company Admin, Warehouse Manager, Warehouse Employee, and Purchasing Officer use the company workspace within their effective permissions, warehouse scope and plan entitlements. [Role and access rules](docs/authorization.md) · [Five-role acceptance](docs/employee-workspaces-phase-06-acceptance.md)

## Architecture and security

- Laravel 12, Sanctum 4, Eloquent, PHP, and MariaDB provide the API and persistence. Controllers validate requests and delegate to domain services. Transactions protect inventory, procurement, and billing state changes.
- React 19, React Router 8, Vite 8, Tailwind CSS 4, Axios, and Recharts provide the SPA. The verified local setup uses separate first-party loopback origins.
- Sanctum uses cookie sessions and CSRF protection. The API applies role, tenant, warehouse, and subscription checks. Password changes revoke prior tenant sessions.
- The catalog delivers product images through authenticated endpoints from tenant-scoped private storage. Upload handling validates and decodes image content before saving it. The UI retains a placeholder for unavailable images.
- Stripe PHP SDK 23.1 handles the sandbox integration. Ollama runs locally with `qwen3.5:4b`. The assistant uses bounded read-only context, validates responses, and checks conversation ownership.

The verified inventory comprises **158 application routes** (156 under `api/`), **46 permissions** and **five roles**. Keep credentials, private files, and demo data outside Git. [Architecture](docs/architecture.md) · [Permission registry](backend/config/permissions.php) · [Image API](docs/bilingual-parts-images-verification.md) · [AI contract](docs/ai-assistant-api.md)

## Local installation and development

Install PHP 8.2 or a compatible newer version, MariaDB, Composer, and a supported Node.js version compatible with the lockfile. The Windows rehearsal used PHP 8.2.12, MariaDB 10.4.32, Node.js 24.21.0, and Ollama 0.40.22. PHP needs PDO MySQL for MariaDB, PDO SQLite for the in-memory suite, and GD with JPEG, PNG, and WebP support plus Fileinfo for image uploads. Use the committed Composer and npm lockfiles.

From the repository root in PowerShell:

~~~powershell
Push-Location backend
composer install
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
Pop-Location

Push-Location frontend
npm.cmd ci
if (!(Test-Path .env)) { Copy-Item .env.example .env }
Pop-Location
~~~

For a fresh install, configure the `DB_*` and `STOCKMIND_ADMIN_*` settings privately in `backend/.env`. Confirm that the selected database is a new, empty local schema before running `php artisan migrate` and `php artisan db:seed` from `backend`. Preserve the application key and database when using an existing installation.

Use `SESSION_DRIVER=database` with a migrated session table to preserve database-backed session revocation. For the development origins below, set `APP_URL=http://127.0.0.1:8000`, `FRONTEND_URL=http://127.0.0.1:5173`, and `SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5173` in the backend configuration. Use the same loopback hostname for both services.

~~~powershell
# Terminal 1, from backend/
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2, from frontend/
$env:VITE_API_URL = 'http://127.0.0.1:8000'
npm.cmd run dev -- --host 127.0.0.1 --port 5173 --strictPort
~~~

Open [the local frontend](http://127.0.0.1:5173/). Laravel's `GET /api/health` reports database connectivity. To use the optional assistant, run Ollama on loopback, make `qwen3.5:4b` available locally, and configure the backend's `OLLAMA_BASE_URL` and `OLLAMA_MODEL`. The model files are distributed separately from the source. [Local AI setup](docs/ai-assistant-api.md)

## Testing and verified results

~~~powershell
# Backend, from backend/ in a separate test shell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = 'null'
php vendor/bin/phpunit --do-not-cache-result

# Frontend, from frontend/
node --test tests/*.test.mjs
npm.cmd run lint
npm.cmd run build
~~~

The final acceptance regression recorded **165 passing tests on SQLite** with 3,210 assertions, and **161 passing tests on isolated MariaDB** with 2,970 assertions. Four image tests require in-memory SQLite and were skipped on MariaDB. Seven frontend tests, ESLint, Vite build, 873 HTTP requests (1,522 assertions), and 57 guarded contention cases passed. The subsequent focused accessibility correction passed 128 browser cases, 208 focused axe checks and three Laravel regression tests (92 assertions). The retained acceptance results and newly executed verification are documented in the [v1.2.0 release verification](docs/v1.2.0-final-release-verification.md). Use the guarded disposable instance for MariaDB regression and the blank Postman templates for local HTTP checks. [Isolated MariaDB procedure](docs/milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment)

A separate sandbox rehearsal completed a USD 1.25 payment, verified authentic signed webhook fulfillment, and confirmed that replaying the same event created no duplicate payment or activation. An invalid signature was rejected. A browser redirect alone left the payment and subscription pending. **QA-001** records a hosted Stripe display limitation. Bank and Klarna appeared through Link while the retrieved Checkout Session listed card only. [Webhook behavior](docs/stripe-webhooks-api.md) · [Stripe Link options](https://docs.stripe.com/payments/link/link-payment-integrations)

The private jury rehearsal restored 500 bilingual parts and 441 representative images. It verified those images in the browser and compared genuine English and Arabic Ollama answers with authorized inventory data. The browser rehearsal recorded zero external HTTP requests with non-loopback destinations blocked.

The v1.3.0 candidate retained passing isolated results of 171 SQLite tests, 167 MariaDB tests, 19 frontend tests, two targeted Chrome regression tests and 25 MariaDB contention cases. See the candidate report for assertion counts, fresh production build and dependency audit, and accessibility limits. [Phase 07 report](docs/employee-workspaces-phase-07-report.md)

## Demonstration and release limits

Use a separate synthetic rehearsal for the v1.3.0 candidate. Hosting and live AI await separate acceptance. [Candidate demonstration](docs/v1.3.0-graduation-demo-guide.md) · [Release checklist](docs/v1.3.0-release-checklist.md)

Use the owner-provided private jury package for the verified demonstration. It includes fictional companies and accounts, synthetic stock and procurement history, and representative images with attribution. Representative images do not establish OEM identity or vehicle compatibility. The package, backups, encryption key, credentials, source catalog, private images, and model files are separate from this repository. Use a disposable restore for rehearsal writes. [Jury demonstration guide](docs/showcase-jury-demo-guide.md)

The local jury launcher disables Stripe and runs the scheduler in dry-run mode. Hosted Stripe sandbox tests require network access. Production hosting, live Stripe, scheduler writes in the jury environment, and a physically disconnected restore on a second machine remain unverified. Forecasting uses recorded fulfilled demand and has limited visibility into lost demand. Saved AI conversations have a 30-day visibility window.

Before any production deployment, use supported, patched PHP and MariaDB, serve Laravel from `backend/public` over HTTPS, disable debug output, restrict CORS and Sanctum origins, and verify secure session and proxy settings. Provision private storage and secret management, and test backups, restore, scheduler execution, monitoring, and billing separately. This release records local graduation verification. [Laravel deployment](https://laravel.com/docs/12.x/deployment) · [Sanctum SPA authentication](https://laravel.com/docs/12.x/sanctum)

## Reference and attribution

- [Warehouse and catalog API](docs/catalog-supplier-api.md) · [Inventory operations](docs/inventory-stock-operations-api.md) · [Purchase orders](docs/purchase-orders-api.md) · [Shipments](docs/shipments-api.md)
- [Demand analytics](docs/demand-analytics-api.md) · [Forecasting and recommendations](docs/inventory-forecasting-api.md) · [Design specification](DESIGN.md)

Orange Coding Academy, Cohort 7, Full Stack Web Development graduation project. Git history records individual development attribution.
