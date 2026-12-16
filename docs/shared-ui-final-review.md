# Shared UI final review

**Historical verification.** This report records the shared filter focus checkpoint.

## Confirmed issue and fix

On the Company Payments list, Chrome moved keyboard focus to the page body after applying a date range or clearing filters from the open advanced dialog. Both actions removed the focused element during the URL-backed filter update. The shared list now focuses the stable Close control when the dialog is open and the Filters trigger when the action occurs in the page. Closing the dialog still returns focus to its trigger. Filter parameters, server validation, button labels, and request behavior retain their existing contracts.

## Audit scope

| Area | Basis for final review |
| --- | --- |
| Typography, spacing, headings, KPIs | Reviewed shared headings, workspace CSS, and design tokens against the approved palettes, scale, and dashboard and management evidence. |
| Tables, pagination, search, filters | Reviewed shared table and pagination markup, internal scrolling, the primary search/filter toolbar, URL-backed parameters, and filter focus behavior. |
| Date ranges, forms, validation | Reviewed shared fields, errors, UTC historical rules, timestamp bounds, and future expiry behavior. The fresh regression is scoped to the affected payment filter. |
| Buttons, action menus, confirmations, status | Reviewed the shared Button, Badge, and Dialog behavior, confirmation actions, and workspace menus. The prior keyboard, modal, and overflow checks remain applicable. |
| Loading, empty, refreshing, errors | Reviewed the existing resource states and authorization handling. The change touches focus only. |
| RTL, LTR, themes, mobile | Reused prior coverage and freshly checked the affected filter in English light at 1440 px and Arabic dark at 390 px. |

## Verification

- Chrome 158 reproduced the focus loss on the baseline. Chrome 158 and Edge 158 each passed four focused checks across Company Payments and Platform Payments. Applying and clearing retained focus inside the open dialog. Escape restored focus to Filters. Future historical dates remained blocked, with no page overflow or application console errors. Each browser also verified that clearing filters from the Arabic mobile toolbar focuses the Filters trigger.
- Frontend lint, all three frontend date tests, production build, and `git diff --check` passed.
- Retained the broader evidence from [Company management](company-management-ui-verification.md), [Company Dashboard](company-dashboard-ui-verification.md), [Super Admin management](super-admin-ui-verification.md), and the approved [design and date feedback](../DESIGN.md#date-and-feedback-verification). This focused review did not repeat the full viewport matrix, backend tests, physical-device checks, or a full accessibility audit.
- Browser tests used an isolated local demo. At this checkpoint the backend had 153 relevant routes and 46 permissions. Raw captures and result files remain in the private verification record.

## Changed paths

- `frontend/src/components/ListPage.jsx`
- `docs/shared-ui-final-review.md`
- `docs/showcase-data-readiness.md`

The shared list already contains earlier unstaged work. The scope of this review is its focus fix and these two reports. The existing design convention already specifies keyboard-operated dialogs and focus return.
