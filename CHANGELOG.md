# Changelog

## Unreleased — v1.5.0 graduation candidate

- Carries forward the approved industrial design and five-role workspaces.
- Adds progressive part entry, private image retry, record filters, stock previews, assignment recovery, clearer password controls and plan-list feedback.
- Adds accurate purchase previews, editable document suggestions, progress indicators and clearer inspection, allocation and confirmation views.
- Leaves existing payment, webhook, subscription, pricing and currency logic intact. The new self-service extension is deferred.
- [Verification and limitations](docs/graduation-review.md) · [Arabic walkthrough](docs/graduation-ar.md)

## v1.3.0 — Employee Workspaces

- Added React workspaces for Warehouse Manager, Warehouse Employee, and Purchasing Officer with permission-aware navigation and warehouse-scoped actions.
- Added the workspace-access snapshot and restricted draft shipment worksheet APIs. Purchase-order permissions remain separate from shipment receiving permissions.
- Opened company notifications to eligible employee recipients under existing ownership and permission rules.
- Added regressions for stale access responses, revocations, and the single current navigation indicator. Verified procurement from recommendation to shipment confirmation and replay locally.
- Retained five roles, 46 permissions, the existing database schema and dependency lockfiles. Hosting and live AI acceptance are pending. [Candidate notes](docs/v1.3.0-release-candidate.md) · [Verification](docs/employee-workspaces-phase-07-report.md)

## v1.2.0 — Final local graduation release

- Refined the bilingual landing page, local dashboard previews, responsive navigation, shared typography, workspace dashboards and operational forms.
- Optimized the Parts List with a permission-scoped category name, bounded requests and preserved filters and private image authorization.
- Unified floor names and signed numbers in location selectors and shipment review, retaining the actual location IDs. Added localized recovery for failed lazy route loads.
- Corrected the shared notification disclosure's accessible name to include the visible unread count, including 99+.
- Updated eleven existing Composer lock entries for Guzzle and Symfony components. Added no package dependency.
- Verified 165 SQLite tests (3,210 assertions), 161 MariaDB tests (2,970 assertions, four SQLite-only skips), seven frontend tests, 873 HTTP requests and 57 contention cases. Genuine Stripe test mode and local Ollama passed, and the isolated database and private images were restored. The focused accessibility correction passed 128 cases and 208 axe scans.
- Kept 156 application routes and 46 permissions. The local graduation release is verified. Staging, production deployment and Stripe Live require separate verification and approval. [Final release verification](docs/v1.2.0-final-release-verification.md)

## v1.1.0 — Graduation source-code release

### Application

- Added an English and Arabic landing page and refined shared navigation, dashboards, account status, management forms, and operational views.
- Added UTC historical date validation and improved loading, filtered-empty, validation, and retry states.
- Added Arabic part names and search, with a nullable migration that preserves existing names. Added authenticated private product image delivery, replacement, and removal. The application inventory is 156 routes and 46 permissions.
- Added guarded showcase fixture preparation and reconciliation. The verified private jury package restored 500 bilingual parts and 441 representative images.
- Updated the development-only Laravel Pint lock entry to 1.30.7. [Dependency advisory](https://github.com/laravel/pint/security/advisories/GHSA-x3fj-vxgr-g763)

### Verification and scope

- Retained regression results include 164 passing SQLite tests, 160 passing MariaDB tests with four SQLite-only skips, five passing frontend tests, and successful ESLint and Vite builds.
- Stripe test mode verified a USD 1.25 Checkout payment, authentic signed webhook fulfillment, signature rejection, and duplicate-delivery protection. QA-001 remains a hosted Link display limitation for a strict card-only menu. [Stripe Link options](https://docs.stripe.com/payments/link/link-payment-integrations)
- The local jury rehearsal verified authenticated image rendering, tenant isolation, and genuine English and Arabic Ollama stock answers. The browser recorded zero external HTTP requests with non-loopback destinations blocked.
- The supported demonstration scope is the prepared Windows loopback setup. Public deployment, live Stripe, a physically disconnected restore on another computer, and scheduler writes in the jury setup remain unverified.

The private package contains fictional accounts, synthetic operational history, representative product images, and attribution. The data, images, model files, and credentials are separate from the source-code release. [Jury demonstration scope](docs/showcase-jury-demo-guide.md)

## v1.0.0 — Proposed local graduation release

### Application

- Platform and Company workspaces for company approvals, billing, employee capacity, permissions and warehouse assignments.
- Warehouse hierarchy, auto-parts catalog and supplier terms, inventory ledger, purchase order approval and partial shipment receiving with accepted-only posting.
- Fulfilled-demand analytics, moving-average forecasts, supplier recommendations, manual purchase order handoff and scheduled replenishment alerts.
- Stripe sandbox Checkout with signed idempotent fulfillment, plus a permission-scoped local Ollama assistant in English and Arabic.

### Release preparation

- Reduced database health failure logs to the exception type and added a regression check. Patched existing Laravel, Guzzle, PSR-7, Carbon and minimatch entries without adding packages.
- Corrected clipped workspace navigation and the truncated demand-window validation message. Verified responsive layouts across Chrome and Edge, both directions and themes.
- Added the isolated graduation dataset, ledger verification and Windows scripts for startup, health, scheduling, shutdown, backup and restore.
- Verified local restart and backup recovery, including restored AI history, and rehearsed core workflows with external browser requests blocked.

The approved deployment is Windows loopback. Stripe sandbox access is optional and requires internet. Release verification and known limitations are recorded in the final report. [Final verification](docs/milestone-08-final-verification.md) · [Local runbook](docs/milestone-08-local-deployment.md)
