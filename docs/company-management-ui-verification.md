# Company management UI verification

**Historical verification.** This report records the Company management checkpoint.

The existing Company workspace uses the approved management UI for list, detail, create, edit, and modal views. It reuses the shared shell, headings, cards, status indicators, fields, native dialogs, date ranges, pagination, and feedback. The Company Dashboard keeps its own styling.

| Area | Changes |
| --- | --- |
| Employees, permissions, and assignments | Role in the list toolbar, status and sorting in the dialog. Readable names and email columns. Shared form and dialog spacing applies to employee details and editors. |
| Warehouses, floors, shelves, parts, categories, suppliers, and supplier parts | Existing active-status filters and secondary controls use the shared toolbar where supported. Metadata dialogs retain parent context. The mobile parts table keeps its dedicated SKU column. |
| Inventory and movements | Warehouse ID on balances and movement type on history. Secondary location and UTC filters remain available. Four existing scoped aggregates share a compact summary. Part and storage labels wrap and quantities align at the inline end. |
| Purchase orders and shipments | Status beside search, secondary controls in the dialog, aligned money and quantity cells, and visual boundaries for repeated inspection and allocation fields. |
| Intelligence and AI | Chart surfaces use the workspace tokens. AI questions, answers, selected history, and source links have distinct treatments. Existing calculation and source content stays in place. |
| Billing, settings, notifications, and profile | Stored subscription status, payment status, and read status appear in the relevant toolbars. Future expiry filters remain valid. Shared cards organize purchased terms and capacity, settings, and profile forms. |

## Browser evidence

Verification used the isolated MariaDB graduation demo. The fresh browser checks opened operational forms and dialogs without submitting inventory, procurement, billing, employee, or chat mutations. The AI history appearance was exercised with a controlled read response. Previous [end-to-end evidence](milestone-08-e2e-verification.md) covers confirmed stock and procurement writes, real Ollama grounding, and previously verified Stripe sandbox behavior. The current work is frontend-only and retains that report's 153 routes and 46 permissions.

- Chrome 158 and Edge 158 each completed 408 render checks across 51 Company URLs. Each covered widths of 390, 768, 1024, 1440, and 1920 px in English LTR and Arabic RTL, using both themes. The extended route set was checked at 1440 px in English light and 390 px in Arabic dark. The checks found one H1 per render, zero page or card overflow, zero application console errors, and zero failed resource views.
- Both browsers passed 44 additional table checks using the final compiled stylesheet, including visible SKU on mobile. The final check also exercised profile composition, notification confirmation, loading feedback, and removal of previously displayed results after a controlled HTTP 403.
- Focused interactions covered server pagination, search and filtered-empty feedback, filter reset, UTC payment validation, future subscription expiry, dialog dismissal and focus return, restricted employee routing, and internal table scrolling in Arabic. The workflow check covered stock selector and quantity validation, a draft shipment's inspection and allocation views, real forecast rendering and recommendation details, and AI history and sources using a controlled response.
- Frontend lint, the production build, all three existing frontend tests, and `git diff --check` passed.

Before-and-after checks covered the employee list, Arabic mobile inventory and AI workspaces, and the desktop purchase order editor. Raw captures and result files remain in the private verification record.

Supplementary screenshots show the stock transfer form, live forecast, allocation worksheet, and controlled AI conversation with a source link. Physical devices and Safari were outside this run.

## Historical checkpoint scope

`style: refine Company management workspace`

- `DESIGN.md`
- `docs/company-management-ui-verification.md`
- `frontend/src/layouts/company-management.css`
- `frontend/src/layouts/PlatformLayout.jsx`
- `frontend/src/layouts/WorkspaceLayout.jsx`
- `frontend/src/pages/company/AccountPages.jsx`
- `frontend/src/pages/company/Billing.jsx`
- `frontend/src/pages/company/CompanyWorkspace.jsx`
- `frontend/src/pages/company/EmployeeList.jsx`
- `frontend/src/pages/company/assistant/AssistantWorkspace.jsx`
- `frontend/src/pages/company/inventory/InventoryWorkspace.jsx`
- `frontend/src/pages/company/operations/OperationsUI.jsx`
- `frontend/src/pages/company/procurement/PurchasingOrders.jsx`
- `frontend/src/pages/company/procurement/Shipments.jsx`

This scope is relative to the pre-task worktree. `DESIGN.md`, the shared workspace and Platform layouts, billing, inventory, purchase orders, and shipments contain earlier local edits. A standalone checkpoint needs that earlier work as its base or scoped partial staging.
