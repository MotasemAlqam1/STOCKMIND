# STOCKMIND

**Bilingual inventory and purchasing for automotive parts businesses.** A warehouse team needs to know which shelf holds a part, how many units can be issued, and whether an incoming order has actually been accepted. STOCKMIND connects these decisions through one stock ledger and a role-based receiving workflow.

[Arabic walkthrough](docs/graduation-ar.md) · [Architecture](docs/architecture.md) · [Database relationships](docs/database-map.md) · [Release notes](CHANGELOG.md) · [Candidate verification](docs/graduation-review.md)

![STOCKMIND public product overview in English](docs/graduation/landing.png)

## What the team can do

- **Catalog and locations** — Search bilingual parts by name, SKU or OEM reference. Organize categories, private images and warehouse → floor → shelf addresses. Enter another part with the same category or retry a failed image upload independently.
- **Inventory** — Record opening balances, receipts, issues, transfers and adjustments. Preview the effect, review movement history and reconcile each balance by location.
- **Purchasing** — Compare supplier terms, preview line totals in thousandths, submit orders for approval, inspect shipments, allocate accepted quantities and confirm receipts. Laravel rechecks quantities, prices, access and document uniqueness.
- **Intelligence** — Explore fulfilled demand, moving averages, chronological backtesting, reorder proposals and replenishment alerts. Recommendations require a purchasing decision. Missing sales during a stockout are not directly observed.
- **Administration** — Approve companies, manage plans and subscriptions, review payments and notifications, assign staff to warehouses and manage permission overrides.
- **Daily use** — Arabic RTL and English LTR, light and dark themes, responsive forms and scrollable data tables. The industrial design and the 20 non-financial UAT changes are included in the local v1.5.0 candidate.

![Arabic dark mode stock adjustment with explicit direction and required notes](docs/graduation/adjustment-ar.png)

## Architecture

~~~mermaid
flowchart LR
  UI["React 19 SPA · React Router 8"] -->|"Axios · session cookie and CSRF"| API["Laravel 12 · Sanctum 4"]
  API --> AUTH["Account, tenant, role, scope and entitlement checks"]
  AUTH --> SVC["Inventory, procurement and subscription services"]
  SVC -->|"Eloquent and transactions"| DB[("MariaDB or isolated SQLite demo")]
  SVC --> IMG["Private image storage"]
  SVC --> REPORT["Demand analysis and replenishment"]
  SVC -. optional .-> EXT["Stripe test mode or local Ollama"]
~~~

The server derives company scope from the authenticated account. It checks current permissions and warehouse assignments on protected operations. Temporary passwords must be changed. Role ceilings constrain overrides. Purchased plan snapshots determine limits and entitlements. Read the [46-permission registry](backend/config/permissions.php) and [authorization guide](docs/authorization.md).

| Role | Typical workspace |
|---|---|
| Super Admin | Platform approvals, users, plans, manual subscriptions and payment records |
| Company Admin | Own company, employees, assignments, locations, purchasing approvals and reporting |
| Warehouse Manager | Assigned stock operations, inspection review and shipment confirmation |
| Warehouse Employee | Permitted stock actions and restricted receiving worksheets in assigned warehouses |
| Purchasing Officer | Suppliers, costs, purchase requests and authorized order tracking |

~~~mermaid
flowchart LR
  D[Draft] --> P[Pending approval] --> A[Approved] --> O[Ordered]
  P --> R[Rejected]
  O --> S[Record arrival] --> I[Inspect] --> L[Allocate accepted units]
  L --> C[Manager confirms] --> M[Post movements]
  M --> Q{Outstanding units?}
  Q -->|Yes| S
  Q -->|No| F[Received]
~~~

An inspection reserves gross units. Accepted quantities affect the ledger only at confirmation. Transactional writes, locks, request keys and replay checks protect against duplicates. A transfer changes two locations while keeping company stock constant. See [inventory](docs/inventory-stock-operations-api.md), [purchase orders](docs/purchase-orders-api.md) and [shipments](docs/shipments-api.md).

## Run locally

Use PHP compatible with `^8.2`, Composer 2, MariaDB, Node.js and npm. Verified on Windows with PHP 8.2.12, Composer 2.11.1, MariaDB 10.4.32 and Node 24.21.0. The locked Vite 8 toolchain requires Node `^20.19.0 || >=22.12.0`. Enable PDO MySQL, PDO SQLite for tests, Fileinfo and GD with JPEG, PNG and WebP. Composer checks other PHP extensions. React uses Tailwind CSS 4, project CSS and Recharts.

In a fresh checkout, use PowerShell from the repository root.

~~~powershell
Push-Location backend
composer install
composer check-platform-reqs
if (!(Test-Path .env)) {
    Copy-Item .env.example .env
    php artisan key:generate
}
Pop-Location
Push-Location frontend
npm.cmd ci
Pop-Location
~~~

Create an empty dedicated local database. In `backend/.env`, set `APP_ENV=local`, `DB_CONNECTION=mariadb`, the correct `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. Set a private `STOCKMIND_ADMIN_EMAIL` and a unique `STOCKMIND_ADMIN_PASSWORD` of 12–72 bytes. Keep the application key private. Match the loopback hostname everywhere.

~~~dotenv
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://127.0.0.1:5173
SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5173
SESSION_DRIVER=database
SESSION_DOMAIN=null
STRIPE_CHECKOUT_ENABLED=false
~~~

From `backend/`, after confirming the new database target, run `php artisan migrate` and `php artisan db:seed`. The base seed creates the administrator and plan catalog. For optional sample companies on a disposable local database, configure a distinct private `STOCKMIND_DEMO_PASSWORD` and run `php artisan db:seed --class=StockmindDemoSeeder`. The private jury fixture is supplied separately. Never point demo or test commands at an existing business database.

~~~powershell
# Terminal 1 in backend/
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2 in frontend/
$env:VITE_API_URL = 'http://127.0.0.1:8000'
npm.cmd run dev -- --host 127.0.0.1 --port 5173 --strictPort
~~~

Open the [local UI](http://127.0.0.1:5173/) and check [API health](http://127.0.0.1:8000/api/health). Register a company, approve it on the platform, create a subscription and confirm manual activation using synthetic demo records. Set up a location and supplier, then follow the receiving workflow above.

## Verify

Run backend tests from a separate test shell without cached configuration. Use a disposable application key. The test environment uses SQLite in memory.

~~~powershell
# backend/
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = 'null'
$env:APP_KEY = php -r "echo 'base64:'.base64_encode(random_bytes(32));"
$env:SESSION_DRIVER = 'array'
$env:CACHE_STORE = 'array'
$env:MAIL_MAILER = 'array'
php vendor/bin/phpunit --do-not-cache-result

# frontend/
node --test tests/*.test.mjs
npm.cmd run lint
npm.cmd run build
~~~

Use a separate disposable instance for [MariaDB testing](docs/milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment). SQLite cannot establish MariaDB lock behavior.

| Directory | Contents |
|---|---|
| [backend/app](backend/app) | Models, policies, middleware, controllers, resources and services |
| [backend/routes](backend/routes) · [migrations](backend/database/migrations) | HTTP contracts and schema |
| [frontend/src](frontend/src) | Pages, shared controls, locale resources, access state and API clients |
| [backend/tests](backend/tests) · [frontend/tests](frontend/tests) | Regression tests |
| [docs](docs) | Design contracts, verification reports and release history |

## Release scope and limitations

This is an unpublished graduation candidate built on the approved design commit. The platform plan editor returns to the list after saving. Existing manual activation, pricing, currencies and the [Stripe sandbox webhook contract](docs/stripe-webhooks-api.md) are preserved. The proposed customer plan-request and automatic activation extension is deferred. Checkout and the [optional Ollama assistant](docs/ai-assistant-api.md) require separate configuration and acceptance. The jury run relies on local inventory analytics.

The private presentation package contains fictional data and representative images. Those images do not establish vehicle compatibility or OEM authenticity. No private database, login, model file or backup is distributed here. Next steps include presentation-device accessibility checks, a reviewed CI pipeline, and separate hosting, capacity, security and live integration reviews.

Orange Coding Academy · Full Stack Web Development · Graduation project
