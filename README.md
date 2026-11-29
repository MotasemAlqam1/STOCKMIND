# STOCKMIND

### Intelligent Auto Parts Warehouse Management System

STOCKMIND is a multi-tenant B2B SaaS graduation project designed to help auto parts companies manage warehouses, inventory, suppliers, purchasing operations, and stock replenishment.

The system combines traditional warehouse management with data-driven inventory intelligence and an AI-powered assistant.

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

## Planned User Roles

| Role | Responsibility |
|---|---|
| Super Admin | Platform administration |
| Company Admin | Company administration |
| Warehouse Manager | Warehouse operations management |
| Warehouse Employee | Inventory operations |
| Purchasing Officer | Supplier and purchasing operations |

## Architecture

STOCKMIND follows a modular monolith backend architecture with a separate React frontend.

- REST API communication
- Service Layer
- Dependency Injection
- Interface-based AI providers
- Session-based SPA authentication
- CSRF protection
- Planned tenant isolation and role-based access control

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
- Ollama
- Stripe Sandbox account for payment testing

### Backend Setup

From the project root:

```powershell
cd backend

composer install

Copy-Item .env.example .env

php artisan key:generate
```

Create a database named `stockmind_db` and configure the database credentials in `.env`.

Configure Stripe test credentials if payment testing is required.

Start the backend:

```powershell
php artisan serve --host=localhost --port=8000
```

Backend URL:

```text
http://localhost:8000
```

Database migrations for the application schema will be introduced in subsequent development phases.

### Frontend Setup

From the project root:

```powershell
cd frontend

npm.cmd install

Copy-Item .env.example .env

npm.cmd run dev -- --host localhost --port 5173 --strictPort
```

Frontend URL:

```text
http://localhost:5173
```

### Ollama Setup

```powershell
ollama pull qwen3.5:4b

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
php artisan test --filter=AiChatServiceTest
```

### Frontend

```powershell
npm.cmd run lint

npm.cmd run build
```

## Development Roadmap

- [x] Project foundation
- [ ] Authentication and user management
- [ ] Multi-tenancy and permissions
- [ ] Platform administration
- [ ] Subscription and payment management
- [ ] Warehouse management
- [ ] Parts and supplier management
- [ ] Inventory management
- [ ] Purchase order management
- [ ] Shipment receiving
- [ ] Stock movement operations
- [ ] Inventory intelligence
- [ ] AI assistant and notifications
- [ ] Final testing and deployment

## Security

- Environment variables are excluded from version control.
- SPA authentication uses cookies and sessions.
- CSRF protection is configured.
- Stripe integration uses test credentials only.
- Card information is handled by Stripe Checkout.
- Ollama runs locally.
- Tenant authorization and data isolation will be implemented in subsequent phases.

## Documentation

- [System Architecture](docs/architecture.md)
- [Development Log](docs/development-log.md)

## Project Status

Under active development.

Current milestone: Day 01 — Project Foundation.

## Graduation Project

Orange Coding Academy — Cohort 7

Full Stack Web Development
