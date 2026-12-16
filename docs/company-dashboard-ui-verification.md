# Company Admin Dashboard UI verification

**Historical verification.** This report records the Company Dashboard checkpoint.

## Changes

The Company Dashboard uses the existing workspace sidebar, simplified header, design tokens, and shared dashboard card styles. The four primary KPIs are active employees, inactive employees, active warehouses, and active parts. They map directly to `employees.active`, `employees.inactive`, `warehouse_count`, and `part_count`. The isolated Vertex demo returned **3, 0, 2, and 5**, respectively, and the rendered values matched in both languages.

The employee role chart uses the existing counts and Recharts, with a color key and a readable data table. The current subscription and recent notifications have separate cards. Existing usage cards retain purchased limits, utilization, availability, and capacity states. The new Refresh button reads the same endpoint and keeps authorized data visible while the request is pending. The Company Dashboard endpoint accepts no date or warehouse filters. The approved UTC controls continue to apply on views with historical filters.

## Verification

- Chrome 158 and Edge 158 each passed 20 layout combinations at 390, 768, 1024, 1440, and 1920 px, in English LTR and Arabic RTL, in light and dark mode. Checks covered one H1, KPI values against Laravel HTTP, chart and role-table rendering, notification count, and page and card overflow. No application console errors or uncaught exceptions were recorded.
- Both browsers tested sign-in, the warehouse link, keyboard dismissal and focus return in the mobile navigation drawer, and redirect to sign-in after clearing the session. A delayed real read exercised initial loading and same-query refreshing. Controlled browser responses exercised empty states, recovery via explicit Retry after HTTP 500, and removal of retained data on HTTP 403.
- Frontend lint, production build, all three frontend date tests, and `git diff --check` passed. The backend, routes, and permissions were outside this change. Prior verification covers the 153 relevant routes and 46 permissions.
- Browser checks used the existing isolated MariaDB demo. Error and empty-state responses were simulated in the browser. Physical devices, Safari, and a full accessibility audit were outside this run.

Before-and-after checks covered English desktop and Arabic mobile layouts, plus the purchased capacity section. Raw captures and result files remain in the private verification record.

## Historical checkpoint scope

`style: refine Company Admin dashboard`

- `DESIGN.md`
- `docs/company-dashboard-ui-verification.md`
- `frontend/src/locales/ar.js`
- `frontend/src/pages/company/Dashboard.jsx`
- `frontend/src/pages/company/dashboard.css`
- `frontend/src/pages/platform/dashboard.css`

This six-path scope is relative to the worktree before this task. Paths shared with earlier local work require those changes as the base or scoped partial staging.
