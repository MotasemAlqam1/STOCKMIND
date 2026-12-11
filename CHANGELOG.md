# Changelog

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
