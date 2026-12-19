# STOCKMIND design specification

Design reference credit goes to SPACES Studio for the supplied administrative-layout reference. The reference informed the Platform Dashboard and Super Admin layout. STOCKMIND uses its own React components, blue and navy identity, bilingual typography, and account, company, and billing workflows.

## Reference mapping

| Reference component | STOCKMIND equivalent |
| --- | --- |
| The 236 px reference sidebar with an account card and grouped navigation | A bordered 232 px platform sidebar, live administrator identity, a blue active marker, and the eight existing links grouped by purpose. The current collapse control and mobile navigation dialog remain available. |
| The 66 px reference breadcrumb and utility header | A 64 px Platform desktop bar with locale and theme controls, notification preview, and account menu. At small widths the mobile menu takes the place of the sidebar. The page title sits in the main content. |
| The reference page lead and period control | The existing dashboard heading, Refresh action, and from/to date range in a compact toolbar. The API still determines its default range. |
| The reference four-column KPI strip and bordered cards | Total companies, pending approvals, company users, and active subscriptions. Their supporting counts and direct links use the same API fields and routes. |
| The reference time series beside a status donut | Company registrations beside company status, then separate summary cards, subscription charts, monthly collections by currency, and recent activity. Recharts renders the existing series. |
| Approval lists, booking table, search, and settings panels | STOCKMIND retains recent companies, pending approvals, recent payments, and upcoming expirations. Use its current profile and notification controls. The booking interface, global search, previous-period deltas, and floating assistant have no equivalent in this platform view. |

## Platform design tokens

| Area | Specification |
| --- | --- |
| Brand and color | STOCKMIND blue `#2563eb` and navy `#101c32`. Reuse `--heading`, `--body`, `--muted`, `--surface`, `--background`, `--primary-ink`, and border tokens. The light workspace pairs white cards and sidebar with a pale canvas. Dark mode uses the existing deep navy surfaces and brighter blue accents. |
| Fonts and weight | Use existing local Inter/Segoe UI stacks for English and IBM Plex Sans Arabic/Segoe UI/Tahoma for Arabic. The reference uses 13 px UI text, a 26 px heading, and 15 px chart-card titles. Here, use 13–14 px utility text and labels, 22–26 px page titles, 16 px card titles, and 28 px tabular KPI values. Body weight is 400, navigation and labels use 500–600, and headings and metrics use 650. Use the existing English and Arabic title leading of 1.13 and 1.26, with copy leading of 1.55 and 1.65. Arabic uses natural letter spacing. |
| Spacing and width | Keep the existing 4 px base scale. The reference dashboard uses 14–16 px grid gaps, 18–20 px card insets, and a 1510 px content cap. Use 16 px gaps and insets, 12 px gaps on phones, and a 1512 px dashboard cap including 16–28 px gutters. |
| Sidebar and header | Use a 232 px sidebar on wide screens, 204 px from 791–1050 px, and a 64 px icon rail when collapsed. Use a 64 px sticky header above 790 px and 56 px below. Use a text label for each navigation group and show the active route with an inline-start blue edge. |
| Cards and controls | Use a 1 px theme border, 12 px radius, and a plain surface for dashboard cards. Use existing primary, secondary, ghost, and danger controls with an 8 px radius. Baseline reference utility controls are 34–38 px. Use 40 px for the dashboard filters, keeping readable labels and focus rings. |
| Tables and forms | The reference uses compact cells, a bounded table viewport, and grouped labeled filters. Super Admin tables use 10 px block cell padding, full text wrapping for names and emails, and internal horizontal scroll where warranted. Currency and limit columns align to the inline end. Keep labels above form fields and errors beside their field. Date ranges use From, To, Apply, and conditional Reset. Wrap controls without changing tab order. |
| Modals and notifications | Retain the native modal, named heading, keyboard dismissal, focus restoration, and existing confirmation actions. Use the reference's separation of header utilities from content. STOCKMIND keeps its unread badge and preview with a link to the inbox. |
| Charts and indicators | Use a roughly 1.7:1 desktop registration/status split, thin dashed grid lines, and a legend with readable labels and counts. Use blue for trend, green for active, amber for pending, red for rejected, violet for suspended or cancelled, and muted for expired. Preserve status text, existing date/currency formatting, empty states, and accessible series tables. Keep chronological axes left to right in Arabic. |
| Responsive and bilingual behavior | Keep four KPIs on wide screens and two on smaller screens. Charts stack at 680 px. The sidebar becomes a keyboard-operable dialog at 790 px. Use logical properties for navigation edges and gutters and isolate mixed-direction names, codes and values. Both themes use the current preference controls and require only local assets. |

## Shared workspace header

The Platform and Company headers contain workspace controls. The locale, theme, notifications with unread count, and account menu align to the inline end. The mobile navigation toggle sits at the inline start. The sidebar highlights the active destination.

Place one H1 and any description in the page content. Detail and edit pages keep their local back link beside the page heading. Shared headers omit breadcrumbs and page titles.

## Super Admin management pages

- Pair search, where supported, with the list's primary filter and a Filters button. The dialog groups secondary filters, date ranges, sorting, and page size. The primary and secondary selections share the existing URL query. Use the native dialog for keyboard dismissal and focus return, and keep the table outside the dialog.
- Use compact bordered cards for details and forms. Use a single content heading, with record actions and local back navigation nearby. Use the existing confirmation dialogs for lifecycle actions, keeping required reasons and acknowledgements inline.
- Company detail promotes the API's employee, warehouse, and part counts to three cards. Subscription status breakdowns and currency-specific totals stay in their existing summaries. Other lists use the API's filtered result count in pagination.
- Retain results during a refresh of the same query within the current Super Admin session. A different query displays its own loading state. Existing field validation, empty states, and authorization handling apply throughout.

The [Super Admin UI verification report](docs/super-admin-ui-verification.md) contains the filter mapping, browser evidence, and checkpoint scope.

## Data and scope

The current platform dashboard response supplies the four counts, their supporting figures, the currency-separated payment summary, the selected-window trends, the current status distributions, and recent records. The date filter applies to registrations and monthly collections. Current totals and status distributions follow their existing API semantics. The prototype presents them without inferring deltas or calculating totals from recent records.

## Filters and feedback

- Historical calendar filters use the application's UTC date. Today, equal bounds, and omitted bounds are valid. The dashboard retains its 24-calendar-month limit. Expiration filters allow future dates. Movement history uses UTC timestamps with an exclusive end.
- Date fields and actions share a stable control row. Narrow containers put the actions beneath the date fields. A wrapping validation region sits below the controls, and each field points to its message with `aria-describedby`. Enable Apply only for a valid draft.
- On the Platform Dashboard, show the range returned with the displayed data. Apply validates the draft and Refresh reads the last successful range. An invalid draft or HTTP 422 leaves the authorized dashboard visible. Account changes and authorization failures clear the retained response.
- Size initial placeholders to the KPI strip and chart row. During refresh, keep the authorized results visible with a status message and prevent duplicate requests. Use static placeholders.
- Keep empty states inside their list or chart. Distinguish empty collections, filtered searches, and empty periods. Preserve the feature-specific states for insufficient demand history, missing setup, and subscription restrictions. Use existing actions such as Clear filters where applicable.
- Field or filter validation belongs alongside the controls. Read failures offer Retry for transient network and server errors or rate limits, with the server's cooldown when supplied. Authentication, authorization, conflicts, and CSRF continue through their existing handlers.

### Date and feedback verification

**Historical evidence.** This section records the scoped date and feedback checkpoint.

Chrome and Edge each passed 20 dashboard layouts on the isolated MariaDB demo at 390, 768, 1024, 1440, and 1920 px in English and Arabic and both themes. Validation left the input and button bounds unchanged and produced no page overflow. The browsers exercised native incomplete date entry, invalid and equal ranges, reset, refresh with an invalid draft, an empty period, a search with no results, and representative Platform and Company reads. Historical API validation returned real HTTP 422 responses. Controlled browser responses exercised the inline 422 fallback, a network error with explicit Retry, and removal of stale dashboard data after 401 and 403 responses.

The focused Laravel suite passed 50 tests with 902 assertions in SQLite. Three frontend date tests, lint, the production build, and whitespace checks passed. The audit counted 153 relevant routes and 46 permissions. Browser screenshots use emulated viewport widths.

Before-and-after captures covered normal, invalid, empty, loading, and refreshing states, including Arabic and mobile layouts. The recoverable network-error capture retained the previously loaded results. Raw captures remain in the private verification record.

### Historical checkpoint scope for date validation and feedback

`fix: enforce UTC historical date ranges`

- `backend/app/Http/Requests/CalendarDateRange.php`
- `backend/app/Http/Requests/Company/CompanyQuery.php`
- `backend/app/Http/Requests/Platform/PlatformQuery.php`
- `backend/tests/Feature/Company/CompanyApiTest.php`
- `backend/tests/Feature/Platform/PlatformApiTest.php`

`fix: stabilize date filters and workspace feedback`

- `DESIGN.md`
- `frontend/src/components/date-range.css`
- `frontend/src/components/DateRangeFilter.jsx`
- `frontend/src/components/ListPage.jsx`
- `frontend/src/components/ui.jsx`
- `frontend/src/hooks/useResource.js`
- `frontend/src/locales/ar.js`
- `frontend/src/pages/company/Billing.jsx`
- `frontend/src/pages/company/inventory/InventoryWorkspace.jsx`
- `frontend/src/pages/company/procurement/PurchasingOrders.jsx`
- `frontend/src/pages/company/procurement/Shipments.jsx`
- `frontend/src/pages/platform/dashboard.css`
- `frontend/src/pages/platform/Dashboard.jsx`
- `frontend/src/pages/platform/Directory.jsx`
- `frontend/src/pages/platform/Payments.jsx`
- `frontend/src/pages/platform/Subscriptions.jsx`
- `frontend/src/utils/dateRange.mjs`
- `frontend/tests/dateRange.test.mjs`

The paths describe this change relative to the pre-task worktree. `DESIGN.md`, `ar.js`, `Dashboard.jsx`, and `dashboard.css` already contained local work. A date-only checkpoint needs the prior design and dashboard changes as its base.

## Prototype verification

**Historical evidence.** This section records the original Platform dashboard prototype verification.

Chrome and Edge each passed 20 viewport, locale, and theme combinations on the isolated graduation demo. The widths were 390, 768, 1024, 1440, and 1920 px in English LTR and Arabic RTL, using both themes. The checked layouts had no horizontal page overflow, clipped dashboard labels, console errors, or warnings. Browser checks also covered sign-in, sign-out, the protected-route redirect, sidebar collapse, the keyboard drawer and focus return, profile and notifications navigation, date filtering and reset, refresh, and the existing Company Dashboard. A focused Chrome check matched all four KPI values against the live API and exercised registration and payment chart tooltips and the 768 px navigation dialog.

At 1440 px in English light mode the top of the main chart moved from y=597 px to y=379 px. At 390 px in Arabic dark mode it moved from y=878 px to y=586 px. Both comparisons used a 900 px-tall browser viewport.

Before-and-after captures covered desktop English light mode, mobile Arabic dark mode, and dashboard chart rendering. Raw captures and browser logs remain in the private verification record.

Lint, the production build, and whitespace checks passed. The focused authentication, authorization, and permission-registry suite passed 24 tests with 242 assertions on in-memory SQLite. The route audit counted 151 API routes, the Sanctum CSRF route, and the health route. The permission registry contains 46 entries.

### Modified files

- `DESIGN.md`
- `frontend/src/layouts/PlatformLayout.jsx`
- `frontend/src/layouts/WorkspaceLayout.jsx`
- `frontend/src/layouts/workspace.css`
- `frontend/src/locales/ar.js`
- `frontend/src/pages/platform/Dashboard.jsx`
- `frontend/src/pages/platform/dashboard.css`

The prototype verification used desktop browsers at the listed viewport widths. Physical devices, Safari, and a full accessibility audit remain outside this evidence. Company Admin remains outside the Super Admin management redesign.

## Company Admin Dashboard

- Use the existing Company workspace shell and the shared dashboard card, KPI, typography, and spacing rules. Use the active and inactive employee counts, active warehouse count, and active part count from the Company Dashboard response as the four primary KPIs.
- Pair the employee distribution chart and accessible role table with the current subscription and recent notifications. Keep the purchased capacity breakdown in its own section using the existing usage cards. Use an explicit Active and Inactive chart key and readable axis values in either theme.
- The Company Dashboard is a current snapshot. Its endpoint does not accept warehouse or date filters. Use the shared UTC controls on views whose API supports a date range.
- Refresh the same snapshot explicitly and preserve authorized results while it loads. Use the existing error component for transient read failures and clear old results on loss of authorization.

See the [Company Dashboard verification report](docs/company-dashboard-ui-verification.md).

## Company management pages

- Apply the management card, form, table, and dialog conventions through the existing Company workspace. The Company Dashboard keeps its dashboard-specific layout.
- Keep the primary filter visible on lists that support one. Group secondary filters, sorting, page size, and the established date range control in the shared filter dialog. Preserve URL state and server pagination. Keep stale results visible only during a refresh of the same authorized query.
- Use the existing four inventory summary aggregates. Keep stock and procurement values and location context visible, including the SKU column on narrow screens. Put horizontal scrolling inside tables and use logical alignment for RTL.
- Give inspection and allocation rows distinct boundaries. Keep chart observations and recommendation calculations available. Use bordered question and source treatments and keep conversation history readable in the existing AI layout.

See the [Company management verification report](docs/company-management-ui-verification.md).

## Bilingual part names and product images

- Keep the primary part name editable alongside an optional Arabic name. Show the Arabic value in Arabic mode when available. Existing names continue to display in either locale.
- Reserve a 34 px thumbnail beside the catalog name. Show a larger image beside the part facts on desktop and above the facts on phones. Both use the existing surface and border tokens with a local placeholder.
- Keep image selection and preview on the part editor. Save the part to establish its identity, then submit the selected image explicitly. Replacement and removal use the existing feedback and confirmation styles.

## Public landing page

- Use the existing blue and navy brand, preference controls, registration links, and shared color tokens. Keep the marketing layout scoped to `.landing` and use the shared font declarations in `frontend/src/design-tokens.css`. The 1248 px content cap and responsive 16–64 px gutters align the hero, feature grid, pricing, and footer.
- Use locally bundled Inter for English and IBM Plex Sans Arabic for Arabic, with the established system stacks as fallbacks. Apply fluid hero and section sizes, 16–18 px section descriptions, 15–16 px supporting copy, 15 px desktop navigation labels, and readable 11–14 px preview labels. Give Arabic headings natural letter spacing and line height. Distribute both SIL Open Font License notices with the built site.
- Pair a concise headline and registration action with a locally bundled Company Dashboard screenshot from synthetic QA fixtures for the selected language and theme. Use real product concepts, localized sample labels, shared UI colors, explicit sample-data captions, and isolated SKU or currency values in the illustrative module previews. Product previews should stay legible across themes, and charts should distinguish fulfilled observations from estimated demand. Sample assistant answers are read-only.
- Use an editorial problem-and-solution layout, an eight-feature grid with varied card spans and visuals, a four-module preview selector, and a five-step registration-to-operation process. Keep interactive controls native and keyboard accessible. Registration and navigation use existing routes and anchors.
- Keep pricing as the USD monthly reference from `PlanSeeder.php`. The platform administrator confirms current plan terms. Include the capacity limits and purchased forecasting and AI entitlements. Retain the distinction between test Stripe Checkout, confirmed manual billing, and verified payment fulfillment.
- Use responsive section padding of 40–64 px, with a tighter 32–48 px scale at the problem/feature boundary. A neutral problem-section background and the established navy showcase define section transitions.
- Keep the sticky navigation at a stable 76 px desktop or 66 px phone height. Add a restrained shadow and stronger border after scrolling. Track the last section whose start crosses the header marker, including Home at the top and Pricing through the closing sections; expose the active item with `aria-current="location"` and an animated underline or mobile highlight. Normal section links scroll to the focused target without adding a fragment or history entry. Explicit fragment links remain valid, and the header height determines the scroll margin.
- Use 320–420 ms one-time entrance and intersection animations that leave content visible, with feature-card delays capped at 90 ms. Use native FAQ disclosures with a 280 ms size transition where supported. Disable animations, transitions and smooth scrolling for reduced-motion preferences. Preserve visible keyboard focus, a native mobile disclosure with Escape focus return, and sticky-navigation anchor offsets. Keep all fonts and product visuals local.

See the [v1.2.0 final release verification](docs/v1.2.0-final-release-verification.md).

## Shared application design

- Use the local Inter and IBM Plex Sans Arabic faces across public pages and workspaces. Keep page titles, table labels, and form controls on the shared type and spacing scale in `frontend/src/design-tokens.css`. The navy rail, indigo actions, and cool neutral surfaces apply to both workspaces. Status labels stay visible alongside their color indicators.
- Lead the public hero with the auto-parts workflow and the company registration action. Show the actual Company Dashboard with synthetic data for each language and theme. The existing feature and module sections provide the detailed walkthrough.
- Group Company navigation by work area and use the same context panel, selected route treatment, account header, and mobile drawer in both workspaces. Metric cards lead to existing views. Keep tabular chart alternatives and currency-specific values available.
- Place search and common filters above the results table, with advanced filters in the existing disclosure or native dialog. Use scoped horizontal scrolling for dense tables. Keep the part name and thumbnail in view while scrolling the Parts List on narrow screens. Show the authorized category name when the API supplies it and the category ID when only the ID is available. Restrict the category-name picker to the Company Admin workspace. The ID filter uses the existing parts query.
- Keep visible focus, Escape and focus restoration in dialogs and record selectors, and reduced-motion support. Distinguish a filtered empty result from an empty collection. Show the existing retry control for recoverable read failures and keep successful writes visible through the shared status notice.
- Display each stored floor name with its signed number formatted for the active locale in inventory and shipment location pickers, movement details, allocations and confirmation reviews. Preserve the selected floor and shelf IDs independently of the display label.
- Provide a focused, localized page-load error message and an explicit reload action at public, company-entry and workspace route boundaries. Keep workspace navigation available after an inner route fails.

- Keep the visible unread badge in the accessible name of the notification disclosure using the current locale, including the capped 99+ badge. The dropdown continues to show the full count and preserves the native keyboard interaction.

See the [v1.2.0 final release verification](docs/v1.2.0-final-release-verification.md) for the focused floor, lazy-route, asset and notification accessibility checks.
