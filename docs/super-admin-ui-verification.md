# Super Admin management UI verification

**Historical verification.** This report records the Super Admin management checkpoint.

The management screens extend the approved Platform Dashboard with compact list controls, bordered records and forms, and the existing keyboard-operable confirmation dialogs. The account header and navigation remain the shared platform shell.

## Pages and data

| Page and existing views | Primary filter | Advanced filters and data |
| --- | --- | --- |
| Companies list and detail | Company status | Plan ID, subscription status, registration dates. Detail uses the API's employee, warehouse, and part counts for its three cards and retains subscription history, administrators, and payment totals. |
| Users list and detail | Role | Company ID and account status. |
| Plans list, create, and edit | Active status | Currency. |
| Subscriptions list, detail, create, and renew | Stored status | Company ID, plan ID, billing cycle, activation method, and expiry dates. Purchased terms, effective status, and payment totals remain visible. |
| Payments list and detail | Payment status | Company ID, subscription ID, provider, currency, and creation dates. Payment and refund amounts remain currency-formatted. |
| Notifications | Read status | Notification type. Keeps individual and bulk read actions. |
| Profile | — | Personal information, account status, and password form. |

Search appears where the API already supports it. Advanced dialogs retain the existing sort, direction, and page-size parameters. List footers use server pagination metadata. Historical dates use UTC, while expiry filters allow future values.

## Verification

- Chrome and Edge each passed 300 layout checks across 15 routes at 390, 768, 1024, 1440, and 1920 px in English LTR and Arabic RTL, in both themes. Each browser passed 141 additional checks after the final table and toolbar refinements. The checks found no page overflow, clipped containers, or console errors. Mobile Users also passed a keyboard scroll check within its table, and its names and emails retained readable column widths.
- Verified server pagination and sorting, debounced search with a simultaneous status change, secondary filters, filtered empty states, reset, UTC range validation, future expiry filters, and dialog dismissal and focus return. The page-size control showed the existing size supplied in the URL.
- Opened and dismissed company approval, rejection, suspension, and reactivation dialogs, along with user deactivation, plan deactivation, subscription cancellation, and notification bulk-read confirmation. Verified the rejection reason requirement, create and renewal controls, profile fields, and password visibility. Compared the three company stats with the live API. These browser checks sent no Platform mutation requests. The Company Employees smoke check retained its inline filters and filtered-empty state.
- Frontend lint, all three date tests, the production build, and `git diff --check` passed. Prior route, permission, and write-workflow evidence applies to the unchanged backend, including 153 relevant routes and 46 permissions. Physical devices and Safari were outside this run.

Before-and-after checks covered Companies, advanced filters, Arabic mobile Users, plan forms, and the rejection dialog. Raw captures and logs remain in the private verification record.

## Historical checkpoint scope

`style: refine Super Admin management pages`

- `DESIGN.md`
- `docs/super-admin-ui-verification.md`
- `frontend/src/App.jsx`
- `frontend/src/components/ListPage.jsx`
- `frontend/src/components/NotificationInbox.jsx`
- `frontend/src/components/ui.jsx`
- `frontend/src/layouts/PlatformLayout.jsx`
- `frontend/src/layouts/platform-management.css`
- `frontend/src/locales/ar.js`
- `frontend/src/pages/platform/Directory.jsx`
- `frontend/src/pages/platform/Notifications.jsx`
- `frontend/src/pages/platform/Payments.jsx`
- `frontend/src/pages/platform/Plans.jsx`
- `frontend/src/pages/platform/Profile.jsx`
- `frontend/src/pages/platform/Subscriptions.jsx`

This scope is relative to the pre-task worktree. Several paths contain approved changes from the earlier Landing Page, dashboard, shared header, and date validation work. A management-only checkpoint needs that work as its base or needs scoped partial staging. Profile uses the existing lazy-loading pattern to keep the guarded local production build below Vite's initial-chunk warning threshold.
