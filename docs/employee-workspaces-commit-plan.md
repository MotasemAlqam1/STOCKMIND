# Employee Workspaces commit plan

Scope is the aggregate change against peeled `v1.2.0` at `2e49d6d74f9e6b6099862a54c07d47f1cd127b5a` in `C:\xampp\htdocs\STOCKMIND-employee-workspaces`, branch `feat/employee-workspaces`. The configured GitHub fetch and push remote is `https://github.com/MotasemAlqam1/STOCKMIND.git`. GitHub branch protections and remote CI have a future verification gate. No staged work is assumed.

## 1. feat(workspaces): enable scoped employee operations and regression coverage

Include all hunks in the 44 files below. Shared authentication, role-specific views for manager, employee and purchasing officer, the restricted worksheet, and the authorization and navigation fixes span the same routing, layouts, translations and services. Keep the frontend route graph, backend guards and regression tests together so this commit is testable on its own. Browser test dependencies and disposable fixture credentials remain external.

```text
backend/app/Http/Controllers/Api/Company/ShipmentController.php
backend/app/Http/Resources/Platform/NotificationResource.php
backend/app/Services/Company/AccountStatusService.php
backend/app/Services/Company/NotificationInboxService.php
backend/app/Services/Company/Procurement/ShipmentReadService.php
backend/routes/stockmind-company-api.php
backend/routes/stockmind-purchasing-api.php
backend/tests/Feature/Company/CompanyApiTest.php
backend/tests/Feature/Company/PurchaseOrderApiTest.php
backend/tests/Feature/Company/ShipmentApiTest.php
frontend/src/context/AuthProvider.jsx
frontend/src/layouts/CompanyLayout.jsx
frontend/src/layouts/WorkspaceLayout.jsx
frontend/src/locales/company.js
frontend/src/pages/auth/AuthPages.jsx
frontend/src/pages/auth/CompanyAccess.jsx
frontend/src/pages/company/CompanyWorkspace.jsx
frontend/src/pages/company/assistant/AssistantWorkspace.jsx
frontend/src/pages/company/intelligence/IntelligenceRecommendations.jsx
frontend/src/pages/company/intelligence/IntelligenceWorkspace.jsx
frontend/src/pages/company/intelligence/ReplenishmentSettings.jsx
frontend/src/pages/company/inventory/InventoryWorkspace.jsx
frontend/src/pages/company/inventory/StockForm.jsx
frontend/src/pages/company/inventory/pendingStock.js
frontend/src/pages/company/operations/CategoryPage.jsx
frontend/src/pages/company/operations/MetadataRecords.jsx
frontend/src/pages/company/operations/PartPages.jsx
frontend/src/pages/company/operations/SupplierPages.jsx
frontend/src/pages/company/operations/SupplierTerms.jsx
frontend/src/pages/company/operations/WarehousePages.jsx
frontend/src/pages/company/procurement/ProcurementWorkspace.jsx
frontend/src/pages/company/procurement/PurchasingOrders.jsx
frontend/src/pages/company/procurement/ShipmentWorksheets.jsx
frontend/src/pages/company/procurement/Shipments.jsx
frontend/src/services/api.js
frontend/src/services/company.js
frontend/src/services/procurement.js
backend/app/Http/Controllers/Api/Company/WorkspaceAccessController.php
backend/app/Http/Resources/Company/ShipmentWorksheetResource.php
backend/app/Services/Company/WorkspaceAccessService.php
frontend/src/context/workspaceAccess.mjs
frontend/src/pages/company/EmployeeDashboard.jsx
frontend/tests/browser/workspace-regressions.browser.mjs
frontend/tests/workspaceAccess.test.mjs
```

## 2. docs(release): prepare v1.3.0 candidate and graduation evidence

Include all hunks in the 42 files below. The PNGs are earlier synthetic QA captures referenced by the phase reports or candidate demo. They are the only proposed binary evidence.

```text
CHANGELOG.md
EMPLOYEE-WORKSPACES-HANDOFF.md
README.md
docs/authorization.md
docs/company-admin-api.md
docs/employee-workspaces-commit-plan.md
docs/employee-workspaces-phase-02-contract.md
docs/employee-workspaces-phase-03-report.md
docs/employee-workspaces-phase-04-report.md
docs/employee-workspaces-phase-05-report.md
docs/employee-workspaces-phase-06-acceptance.md
docs/employee-workspaces-phase-06-report.md
docs/employee-workspaces-phase-07-report.md
docs/milestone-08-local-deployment.md
docs/screenshots/employee-workspaces-phase-03/inventory-transfer.png
docs/screenshots/employee-workspaces-phase-03/navigation-mobile-rtl-dark.png
docs/screenshots/employee-workspaces-phase-03/shipment-confirmation.png
docs/screenshots/employee-workspaces-phase-03/warehouse-floor.png
docs/screenshots/employee-workspaces-phase-03/warehouses-tablet-rtl-dark.png
docs/screenshots/employee-workspaces-phase-04/inspection-desktop.png
docs/screenshots/employee-workspaces-phase-04/sidebar-mobile-rtl-dark.png
docs/screenshots/employee-workspaces-phase-04/warehouses-tablet-rtl-dark.png
docs/screenshots/employee-workspaces-phase-05/purchase-order-prefill.png
docs/screenshots/employee-workspaces-phase-05/recommendation-desktop.png
docs/screenshots/employee-workspaces-phase-05/sidebar-mobile-rtl-dark.png
docs/screenshots/employee-workspaces-phase-05/supplier-tablet-rtl-dark.png
docs/screenshots/employee-workspaces-phase-06/company-admin-1440-light.png
docs/screenshots/employee-workspaces-phase-06/employee-360-rtl-menu.png
docs/screenshots/employee-workspaces-phase-06/employee-390-rtl-dark.png
docs/screenshots/employee-workspaces-phase-06/expired-390-light.png
docs/screenshots/employee-workspaces-phase-06/manager-1024-light.png
docs/screenshots/employee-workspaces-phase-06/platform-1280-light.png
docs/screenshots/employee-workspaces-phase-06/purchase-order-prefill.png
docs/screenshots/employee-workspaces-phase-06/purchasing-768-forecast.png
docs/screenshots/employee-workspaces-phase-06/purchasing-shipment-progress.png
docs/screenshots/employee-workspaces-phase-06/recommendation-desktop.png
docs/shipments-api.md
docs/v1.3.0-graduation-demo-guide.md
docs/v1.3.0-release-candidate.md
docs/v1.3.0-release-checklist.md
docs/v1.3.0-study-delta-ar.md
frontend/README.md
```

## After owner approval

1. Work in the employee worktree. Review `git status --short --branch`, `git diff --name-status HEAD` and the exact content of the new files. Review every capture for private data, and compare the list against the approved scope.
2. For each commit, use `git add -- <explicit approved paths>`. Review `git diff --cached --name-status`, `git diff --cached --stat`, `git diff --cached --check` and the staged patch before committing. Stop for an unexpected staged path or changed scope. Keep unrelated work in its current worktree.
3. Exclude environment files containing secrets, credentials and tokens, QA databases and private storage, runtime and log files, transient builds, dependency folders, unneeded generated artifacts, unrelated owner files, and the existing study archive and jury package. Keep deploy configuration out of these commits.
4. Record the committed SHA, verify the candidate worktree and index are clean, and rerun tests against the committed candidate in isolated QA. Review the [merge and release gates](v1.3.0-release-checklist.md) separately.

This plan is prepared for approval. It authorizes no Git operations.
