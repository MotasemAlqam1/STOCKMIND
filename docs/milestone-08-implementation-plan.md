# Milestone 08 implementation plan

Feature freeze applies to all phases. Keep 153 relevant routes, 46 permissions, existing workflows, six owner UI files and the study guide. Use disposable fixtures and retain valid earlier evidence. Repeat affected checks when configuration or behavior changes. Public deployment, purchases, staging and Git checkpoints each require the applicable owner authorization.

The approved release target is Windows loopback with zero hosting budget. The table reflects the phase scopes authorized through Phase 06.

| Phase | Work and measurable exit criteria |
| --- | --- |
| 01 Final audit and deployment planning | Confirm baseline, clean index, route and permission counts, owner paths, and retained evidence. Deliver these three planning documents with priorities and deployment options. |
| 02 Security and performance | Verify access and provider boundaries, review advisory and logging findings, run focused checks and applicable regressions, and repeat the 100,000-movement benchmark with query counts and timings. Require measured evidence for optimization. Record cold and sustained concurrent measurements as open if unverified. |
| 03 Final UI/UX polish | Complete the Chrome and Edge matrix at 1440, 1024, 768 and 390 px in both languages and themes. Check overflow, console, focus and key workflows, preserving the six owner edits. |
| 04 End-to-end testing and demo data | Build a guarded synthetic dataset with a reconciled ledger and at least 90 eligible demand days where appropriate. Rehearse registration, access, stock, procurement, Intelligence, billing and bilingual AI using isolated HTTP, browser, Newman and test suites. |
| 05 Local deployment and rehearsal | Verify loopback startup, health, scheduler, stop and restart. Restore a backup to a separate schema, confirm recovered data and rehearse core and AI workflows with external browser requests blocked. Keep Stripe optional and retain earlier paid sandbox evidence. |
| 06 Final documentation and release preparation | Validate the 153/46 inventory, documentation links, syntax, lockfiles, advisories, whitespace and secret safety. Consolidate valid SQLite, MariaDB, HTTP, browser and deployment evidence. Prepare the proposed changelog and exact Git scopes. Create checkpoints only after explicit approval. |

## Graduation demo runbook

Prepare a disposable MariaDB schema with existing migrations and synthetic tenants, users, subscription snapshots and plans. Seed an operational Company Admin, a restricted tenant, a warehouse-scoped employee and a Super Admin. Use fictional suppliers, terms, parts and locations, dated fulfilled issues with observed zero days, a sparse-history part, and realistic open supply. Verify the runtime points at the fixture database before any writes. Save a clean reset point and keep the development database untouched.

1. Open the Platform dashboard, show tenant and subscription lifecycle, and demonstrate manual billing or the previously verified sandbox result. Exercise restricted-company routing and a tenant temporary password change using disposable accounts.
2. In Company, show employee capacity and assignment, then warehouse/floor/shelf and supplier/part relationships. Show inventory balances and history. Execute Opening Stock on an eligible pair and a transfer, then compare source, destination and movement totals.
3. Create and approve a purchase order at the stored exact price. Inspect a partial shipment, allocate accepted units across authorized shelves and confirm. Show movements, inventory increase, outstanding supply and remaining units for replacement of rejected items.
4. Compare observed demand, forecast and backtest, stock risk and supplier recommendations. Open a purchase-order handoff, verify terms and require manual submission. Show replenishment settings and a scheduler-generated alert in the Company inbox.
5. Demonstrate backend-confirmed sandbox payment state and a grounded English and Arabic AI exchange with references. Show an unentitled account and a denied warehouse scope. Rehearse manual billing and the local AI/offline flow. Keep retained sandbox evidence available if internet drops. Reset only the verified synthetic fixture between runs.

## Postman Desktop and release package

- Import the tracked collections and blank environments for Auth, Platform, Company, Warehouse, Catalog, Inventory, Purchase Orders, Shipments, Intelligence, Stripe and AI. Check variables, loopback target, mutation defaults, and private handling of cookies and CSRF. Confirm safe read requests, then use the documented proof and explicit opt-in for any selected disposable writes. Use guarded runner procedures for signed Stripe fixtures and provider doubles. Export blank templates only. Record Desktop version, collection, steps, results and limits separately from Newman.
- Ship the README and versioned configuration template updates, demo checklist, restore/rollback runbook, scheduler and provider notes, final evidence matrix and exact checkpoint manifests. Record the ref, environments, passed/retained/not-tested evidence, regressions and unresolved release gates. Preserve the fulfilled-demand limitation, Stripe sandbox scope and 30-day history visibility.
- Proposed checkpoint scopes, in dependency order, are the three planning documents, confirmed security/configuration corrections with their regression coverage, measured performance/monitoring changes with supporting fixtures, approved UI/demo changes with their verification, and deployment/release documentation. Combine dependent changes where needed for a buildable checkpoint. Omit empty scopes, exclude all owner files and ephemeral or private artifacts, verify staged diffs, secret patterns and whitespace, and preserve configured attribution. Phase 06 will derive exact manifests from the actual worktree.

Public hosting, production HTTPS and physical chat deletion remain outside the approved local scope. The owner's separate UI edits and study guide are outside the release checkpoint. [Audit](milestone-08-final-audit.md) · [Deployment plan](milestone-08-deployment-plan.md)
