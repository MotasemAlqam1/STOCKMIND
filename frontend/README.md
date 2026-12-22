# STOCKMIND frontend

This React/Vite frontend provides public pages, the Super Admin platform, and the Company Admin and employee workspaces. Use Node.js 22.22.0 or later on the 22.x line, or Node.js 24.x. The minimum comes from the locked React Router dependency, and Node.js 24.21.0 is the version verified by the production build and frontend tests. Set the frontend API origin using the example environment and configure the matching stateful origin on the Laravel side. [Local setup](../README.md#local-installation-and-development) · [Frontend access contract](../docs/employee-workspaces-phase-02-contract.md#frontend-integration)

From `frontend/` after setup:

```powershell
npm.cmd ci
node --test tests/*.test.mjs
npm.cmd run lint
npm.cmd run build
```

Use `npm.cmd run dev` during development. The targeted Chrome tests also require an isolated running QA API and synthetic accounts. See the test file for its `STOCKMIND_QA_*` inputs and the [acceptance report](../docs/employee-workspaces-phase-06-report.md). Build with the intended `VITE_API_URL` and use the [staging checklist](../docs/v1.3.0-release-checklist.md) before release.
