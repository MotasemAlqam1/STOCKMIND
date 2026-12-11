# STOCKMIND

### Intelligent Auto Parts Warehouse Management System

STOCKMIND is a multi-tenant B2B SaaS graduation project designed to help auto parts companies manage warehouses, inventory, suppliers, purchasing operations, and stock replenishment.

The Super Admin and Company Admin workspaces provide platform administration, employee lifecycle and permissions, warehouse assignments, purchased plan usage, and billing history. The Company workspace also manages storage locations, parts, suppliers, inventory, purchase orders, and shipment receiving. Company Admins can use Stripe sandbox Checkout and the purchased local AI assistant. Both workspaces support English LTR, Arabic RTL, and light and dark themes.

## Project Objectives

- Manage multiple warehouses, floors, and shelves.
- Track inventory quantities and stock movements.
- Manage suppliers and purchase orders.
- Reduce the risk of stock shortages.
- Identify fast-moving and slow-moving products.
- Generate intelligent purchasing recommendations.
- Provide an AI assistant for inventory analysis.
- Isolate company data through a multi-tenant architecture.
- Support company subscriptions and online payments.

## Technology Stack

### Backend

- PHP 8.2+
- Laravel 12
- Laravel Sanctum
- Eloquent ORM
- MariaDB / MySQL
- Stripe PHP SDK
- Laravel HTTP Client
- PHPUnit

### Frontend

- React
- Vite
- JavaScript
- Tailwind CSS
- React Router
- Axios
- Lucide React
- Recharts
- ESLint

### Artificial Intelligence

- Ollama
- Qwen 3.5 — 4B
- Provider-based AI architecture

### Development Tools

- Git
- GitHub
- Visual Studio Code
- XAMPP
- Composer
- NPM
- Postman

## User Roles

| Role | Responsibility |
|---|---|
| Super Admin | Platform administration |
| Company Admin | Company administration |
| Warehouse Manager | Warehouse operations management |
| Warehouse Employee | Inventory operations |
| Purchasing Officer | Supplier and purchasing operations |

Employee roles are available for account provisioning, warehouse assignments, and permission management. Their operational dashboards are planned for later milestones.

## Architecture

STOCKMIND follows a modular monolith backend architecture with a separate React frontend.

- REST API communication
- Service Layer
- Dependency Injection
- Interface-based AI providers
- Session-based SPA authentication
- CSRF protection
- Tenant isolation and role-based access control

## Project Structure

```text
STOCKMIND/
├── backend/
├── frontend/
├── docs/
├── .gitignore
└── README.md
```

## Getting Started

### Prerequisites

- PHP 8.2 or compatible version
- Composer
- Node.js and NPM compatible with the installed Vite version
- MySQL or MariaDB
- An already installed local Ollama model is required for AI inference. A Stripe sandbox account is required for hosted test payments. The core workspaces can run without either service.

### Fresh Installation

From the project root:

```powershell
cd backend

composer install

if (!(Test-Path .env)) { Copy-Item .env.example .env }

php artisan key:generate
```

Create an empty MariaDB database and configure its credentials in `.env`. Set the local Super Admin seed email and password, then run `php artisan migrate` and `php artisan db:seed`. An operational Company Admin fixture needs an active company and a qualifying purchased subscription. Use the isolated fixture setup for walkthroughs that write data.

### Existing Development Database

Start MySQL in XAMPP and keep the existing `stockmind_db` and `backend/.env`. Use the [Milestone 02 verification guide](docs/milestone-02-final-verification.md) for disposable test setup and demonstrations.

Start the backend:

```powershell
php artisan serve --host=localhost --port=8000
```

Backend URL:

```text
http://localhost:8000
```

### Frontend Setup

From the project root:

```powershell
cd frontend

npm.cmd ci

if (!(Test-Path .env)) { Copy-Item .env.example .env }

npm.cmd run dev -- --host localhost --port 5173 --strictPort
```

Frontend URL:

```text
http://localhost:5173/login
```

Set `VITE_API_URL=http://localhost:8000` and register the frontend origin with Laravel's CORS and Sanctum configuration. Sign in through the shared login. Super Admins reach `/platform/dashboard`. Eligible Company Admins reach `/company/dashboard` after Laravel confirms operational access. Restricted Company Admins reach `/account-status`. Eligible tenant accounts with temporary passwords go to `/change-password`.

### Ollama Setup

```powershell
ollama list
```

Start Ollama if it is not already running:

```powershell
ollama serve
```

Ollama API URL:

```text
http://127.0.0.1:11434
```

Set `AI_PROVIDER=ollama`, the loopback Ollama URL and `OLLAMA_MODEL=qwen3.5:4b` in private backend configuration. The AI assistant requires the purchased entitlement and current warehouse and feature permissions. [AI configuration and API](docs/ai-assistant-api.md)

### Stripe Sandbox

Set the sandbox server key, matching account ID, trusted frontend return origin and endpoint-specific webhook signing secret in private backend configuration. Configure signed snapshot delivery to `/api/webhooks/stripe` and set `STRIPE_CHECKOUT_ENABLED=true` only in the approved sandbox environment. Manual billing remains available. [Checkout configuration](docs/stripe-checkout-api.md) · [Webhook setup](docs/stripe-webhooks-api.md)

## API Health Check

```http
GET /api/health
```

Expected response:

```json
{
    "application": "STOCKMIND",
    "status": "online",
    "database": "connected"
}
```

## Testing

### Backend

```powershell
$env:APP_ENV = 'testing'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = ':memory:'
$env:DB_URL = 'null'
php artisan test
```

Use the [isolated verification procedure](docs/milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment) for MariaDB. The Postman guides explain disposable fixtures, cookies, CSRF, and explicit mutation opt-in. [Company guide](docs/company-admin-postman-guide.md) · [Warehouse and Catalog guide](docs/warehouse-catalog-postman-guide.md) · [Inventory guide](docs/inventory-postman-guide.md) · [Procurement guide](docs/procurement-postman-guide.md)

For the two Milestone 07 HTTP collections, use the already-installed Newman module and run `node scripts/stockmind-m07-newman.cjs` from `backend` after verifying the disposable schema. The runner supplies synthetic provider responses and enables fixture writes only in memory. [Milestone 07 verification instructions](docs/milestone-07-final-verification.md)

### Frontend

```powershell
npm.cmd run lint

npm.cmd run build
```

## Development Roadmap

- [x] Project foundation
- [x] Authentication and platform user management
- [x] Multi-tenancy and permissions
- [x] Super Admin API and dashboard
- [x] Platform subscriptions and manual payment records
- [x] Company Admin dashboard and tenant account access
- [x] Employee lifecycle, purchased employee limits, permissions, and warehouse assignments
- [x] Company settings, billing history, notifications, and personal profile
- [x] Warehouse, floor, and shelf management
- [x] Categories, parts, suppliers, and supplier-part terms
- [x] Inventory management
- [x] Purchase order management
- [x] Shipment receiving
- [x] Stock movement operations
- [x] Inventory intelligence and replenishment alerts
- [x] Stripe sandbox Checkout and signed webhook fulfillment
- [x] Local read-only AI assistant and private conversation history
- [ ] Final testing and deployment

## Security

- Environment variables are excluded from version control.
- SPA authentication uses cookies and sessions.
- CSRF protection is configured.
- Platform billing records explicitly confirmed manual payments. Company sandbox Checkout fulfillment requires a signed, corroborated Stripe event.
- Tenant password changes use the shared session-based endpoint and revoke previous sessions.
- Ollama runs on loopback. Laravel selects authorized facts and validates structured output.
- Tenant authorization and data isolation are enforced server-side.

## Documentation

- [System Architecture](docs/architecture.md)
- [Development Log](docs/development-log.md)
- [Milestone 01 Verification and Handoff](docs/milestone-01-final-verification.md)
- [Milestone 02 Final Verification](docs/milestone-02-final-verification.md)
- [Company Admin API](docs/company-admin-api.md)
- [Company Admin Frontend](docs/frontend-company.md)
- [Company Admin Postman Walkthrough](docs/company-admin-postman-guide.md)
- [Milestone 03 Final Verification](docs/milestone-03-final-verification.md)
- [Warehouse API](docs/warehouse-api.md)
- [Catalog and Supplier API](docs/catalog-supplier-api.md)
- [Warehouse and Catalog Frontend](docs/frontend-warehouse-catalog.md)
- [Warehouse and Catalog Postman Guide](docs/warehouse-catalog-postman-guide.md)
- [Inventory Opening Stock API](docs/inventory-opening-stock-api.md)
- [Inventory Stock Operations API](docs/inventory-stock-operations-api.md)
- [Inventory Frontend](docs/frontend-inventory.md)
- [Milestone 04 Final Verification and Purchasing Handoff](docs/milestone-04-final-verification.md)
- [Purchase Orders API](docs/purchase-orders-api.md)
- [Shipments API](docs/shipments-api.md)
- [Procurement Frontend](docs/frontend-procurement.md)
- [Procurement Postman Guide](docs/procurement-postman-guide.md)
- [Milestone 05 Final Verification and Inventory Intelligence Handoff](docs/milestone-05-final-verification.md)
- [Demand Analytics API](docs/demand-analytics-api.md)
- [Forecasting and Recommendations API](docs/inventory-forecasting-api.md)
- [Intelligence Postman Walkthrough](docs/intelligence-postman-guide.md)
- [Intelligence Frontend](docs/frontend-intelligence.md)
- [Milestone 06 Final Verification and Stripe & AI Handoff](docs/milestone-06-final-verification.md)
- [Stripe Checkout API](docs/stripe-checkout-api.md)
- [Stripe Webhook API and Sandbox Evidence](docs/stripe-webhooks-api.md)
- [AI Assistant API](docs/ai-assistant-api.md)
- [React Payments and AI Workspace](docs/frontend-payments-ai.md)
- [Milestone 07 Final Verification and Milestone 08 Handoff](docs/milestone-07-final-verification.md)

## Project Status

Milestone 07 adds fixed-term Stripe sandbox Checkout, signed payment fulfillment and a local assistant for authorized inventory and procurement questions. Replenishment alerts still require Laravel scheduling and database-backed cache. Production deployment, load testing and security hardening remain in Milestone 08. [Milestone 07 verification and handoff](docs/milestone-07-final-verification.md)

## Graduation Project

Orange Coding Academy — Cohort 7

Full Stack Web Development
