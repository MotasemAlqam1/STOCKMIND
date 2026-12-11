# STOCKMIND

STOCKMIND is a multi-tenant inventory system for auto-parts companies. It connects warehouse operations, purchasing, replenishment and subscription administration in English and Arabic. The proposed **v1.0.0** is prepared for the Orange Coding Academy graduation demonstration on Windows loopback. [Release notes](CHANGELOG.md) · [Final verification](docs/milestone-08-final-verification.md)

## What it does

| Area | Implemented workflows |
| --- | --- |
| Platform administration | Company registration review, accounts, plans, subscriptions, confirmed manual payments, dashboard and notifications |
| Company administration | Employee capacity and role management, permission overrides, warehouse assignments, profile, account status and billing history |
| Warehouses and catalog | Warehouses, floors and shelves, parts and categories, suppliers and supplier-specific costs, lead times and minimum quantities |
| Inventory and purchasing | Opening stock, receipts, issues, transfers, adjustments and immutable movement history. Purchase order approval, partial receiving, rejected quantities and accepted-only shipment posting |
| Inventory Intelligence | Fulfilled-demand history, movement classification, moving-average forecasts, chronological backtesting, replenishment settings, supplier recommendations and scheduled alerts |
| Payments and assistant | USD fixed-term Stripe sandbox Checkout and signed webhook fulfillment. Local English and Arabic chat grounded in authorized inventory, procurement and Intelligence data |

The Super Admin and eligible Company Admin have React workspaces with English LTR, Arabic RTL, and light and dark themes. Warehouse Managers, Warehouse Employees and Purchasing Officers use the operational API within their effective permissions and warehouse assignments. Restricted company accounts have an account-status view, and temporary passwords require a password change before protected operations. [Role and access rules](docs/authorization.md)

## Architecture and stack

- **Backend** uses PHP 8.2+, Laravel 12, Sanctum 4, Eloquent and MariaDB. Controllers validate and dispatch to domain services. Company-scoped policies and transactions protect changes across inventory, procurement and billing. Laravel scheduling runs the hourly Inventory Intelligence alert scan.
- **Frontend** uses React 19, React Router 8, Vite 8, Tailwind CSS 4, Axios and Recharts. The SPA and API use separate first-party loopback origins on the verified Windows setup.
- **Providers** use Stripe PHP SDK 23.1 for sandbox billing and Ollama with the installed `qwen3.5:4b` model for local inference. Core workflows can run with both providers unavailable.
- **Verification** uses PHPUnit, SQLite in memory, disposable MariaDB, Postman collections with Newman runners, and Chrome and Edge. Use the committed Composer and npm lockfiles.

The route inventory comprises **153 relevant endpoints** and **46 permission keys**. [Architecture](docs/architecture.md) · [Permission registry](backend/config/permissions.php)

## Security boundaries

Sanctum sessions use cookie credentials and CSRF protection. Laravel resolves tenant identity from the current account and applies role, warehouse, account status and purchased-entitlement checks server-side. Password changes revoke prior tenant sessions. Keep private environment files, database credentials, Stripe keys and demo passwords outside Git.

Stripe Checkout takes its price and terms from the backend. Only signed, corroborated sandbox events can activate a subscription. The local launcher disables Checkout by default. Ollama listens on loopback. Laravel selects bounded read-only context, validates responses and enforces conversation ownership. AI history reads have a 30-day visibility cutoff. [Authorization](docs/authorization.md) · [Stripe fulfillment](docs/stripe-webhooks-api.md) · [AI contract](docs/ai-assistant-api.md)

## Install for local development

Use Windows with XAMPP for PHP and MariaDB, Composer, and a supported Node.js version of at least 22.22.0 for the locked frontend toolchain. Use a new, empty local MariaDB schema for a fresh installation. Keep the existing configuration and database when working with an established installation.

~~~powershell
# From the repository root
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

For a fresh schema, configure `DB_*` and the private Super Admin seed settings in `backend/.env`, verify the selected schema, then run `php artisan migrate` and `php artisan db:seed` from `backend`. Use matching loopback hostnames in `APP_URL`, `FRONTEND_URL` and `SANCTUM_STATEFUL_DOMAINS`. Set the frontend's `VITE_API_URL` to the Laravel origin.

~~~powershell
# Terminal 1, from backend
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2, from frontend
$env:VITE_API_URL = 'http://127.0.0.1:8000'
npm.cmd run dev -- --host 127.0.0.1 --port 5173 --strictPort
~~~

For those development commands, set `APP_URL=http://127.0.0.1:8000`, `FRONTEND_URL=http://127.0.0.1:5173` and `SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5173` in the private backend configuration. Open `http://127.0.0.1:5173/login`. `GET /api/health` on the Laravel origin reports database connectivity.

## Graduation deployment and demo

Use the guarded PowerShell launcher and an isolated MariaDB demo schema. The default React address is `http://127.0.0.1:18219` and the Laravel address is `http://127.0.0.1:18218`. The launcher verifies the database identity and starts the React production build, Laravel and the scheduler. It can stop its own services, back up the fixture and restore it into a new schema. [Windows startup and recovery](docs/milestone-08-local-deployment.md)

The demo starts with six synthetic companies, ten users, six parts, 226 stock movements and 100 complete demand days where applicable. The walkthrough covers registration and approval, transfers, partial receiving, forecasts, recommendations, alerts and bilingual chat. Use private fixture credentials and keep practice writes on the disposable database. Stripe's hosted sandbox requires internet. Use retained payment evidence and manual billing during an offline demo. [Demo roles and walkthrough](docs/graduation-demo-guide.md) · [End-to-end results](docs/milestone-08-e2e-verification.md)

## Testing

~~~powershell
# Backend, in a separate test shell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = 'null'
php artisan test --compact

# Frontend, in a separate shell from frontend/
npm.cmd run lint
npm.cmd run build
~~~

The final application regression evidence is **158 passing tests on each engine**. Use the disposable-instance procedure for MariaDB. Postman environments are tracked as blank templates, and verified writes require an explicit opt-in. [Isolated MariaDB procedure](docs/milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment) · [Guarded Newman runner](docs/milestone-07-final-verification.md#reproduce-the-guarded-http-checks) · [Postman Desktop checklist](docs/graduation-demo-guide.md#postman-desktop-manual-checklist)

## Reference

- [Company Admin API](docs/company-admin-api.md) · [Warehouse API](docs/warehouse-api.md) · [Catalog and supplier API](docs/catalog-supplier-api.md)
- [Inventory operations](docs/inventory-stock-operations-api.md) · [Purchase orders](docs/purchase-orders-api.md) · [Shipments](docs/shipments-api.md)
- [Demand analytics](docs/demand-analytics-api.md) · [Forecasting and recommendations](docs/inventory-forecasting-api.md) · [Intelligence UI](docs/frontend-intelligence.md)
- [Stripe Checkout](docs/stripe-checkout-api.md) · [Stripe webhooks](docs/stripe-webhooks-api.md) · [Local assistant](docs/ai-assistant-api.md)
- [Security and performance](docs/milestone-08-security-performance-review.md) · [Browser verification](docs/milestone-08-ui-polish.md) · [Release evidence](docs/milestone-08-final-verification.md)

## Release limits

The approved release is local only. Public hosting and production HTTPS remain unverified. Postman Desktop execution is pending. Performance results are from bounded local trials, with cold starts and sustained concurrent workloads unverified. The restricted-network browser rehearsal kept the host network enabled. Forecasts use fulfilled demand history and cannot observe lost demand. Physical deletion of AI chats requires separate approval. [Full release limits](docs/milestone-08-final-verification.md#release-limitations)

## Development attribution

Orange Coding Academy, Cohort 7, Full Stack Web Development graduation project. The repository records development under `MotasemAlqam1`. Git history is the source for individual commit attribution.
