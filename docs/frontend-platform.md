# STOCKMIND React platform

## Local startup

Start MySQL with the configured STOCKMIND database and keep both browser and API hostnames on `localhost`. Copy `frontend/.env.example` to `frontend/.env` if the local file is absent. The expected client setting is `VITE_API_URL=http://localhost:8000`.

In `backend`:

```powershell
php artisan serve --host=localhost --port=8000
```

In a separate terminal in `frontend`:

```powershell
npm.cmd run dev -- --host localhost --port 5173 --strictPort
```

Open `http://localhost:5173/login`. Sign in using an authorized Super Admin account. Platform screens are under `/platform`.

## Architecture

- `src/context` holds the session, theme, and locale providers. Authentication comes from `/api/auth/me` on initial load. Theme and language are the only preferences persisted in the browser.
- `src/services/api.js` is the shared Axios client with credentials, XSRF handling, and JSON errors. `authService.js` handles Sanctum, login, logout, and company registration. `platform.js` groups all 32 operations by API module.
- `src/App.jsx` defines public, guest, platform-only, and missing-page routes. `PlatformLayout` supplies the responsive navigation, account menu, and server-backed notification preview.
- `src/hooks` handles request cancellation, read refresh, duplicate submission prevention, rate-limit feedback, and normalized errors. `src/components` contains shared forms, tables, pagination, loading states, accessible dialogs, and mutation feedback.
- `src/index.css` centralizes light and dark tokens over Tailwind. Lucide supplies icons and Recharts renders the dashboard. Arabic strings are in `src/locales/ar.js`. English is the source locale. Locale changes update `lang`, `dir`, date formatting, and currency formatting. Business data and raw API enum values are preserved.

## Pages and API behavior

| Screen | Route and operations |
| --- | --- |
| Login and registration | `/login`, `/register-company`. Initialize CSRF before submitting. Registration displays pending approval and does not create a session. |
| Account status | `/account-status`. Signed-in company users see their company status and can sign out. |
| Dashboard | `/platform/dashboard`. Backend statistics, chart date range, currency-separated collections, and bounded recent records. |
| Companies | `/platform/companies` and `/:id`. Filtered list, administrators, counts, current subscription and payment totals, and valid status transitions. |
| Users | `/platform/users` and `/:id`. Filtered list and company-account activation or deactivation. |
| Plans | `/platform/plans`, `/new`, and `/:id/edit`. Create, edit, toggle availability, and set nullable limits to Unlimited. |
| Subscriptions | `/platform/subscriptions`, `/new`, `/:id`, and `/:id/renew`. Create pending subscriptions, confirm manual activation, cancel, renew eligible expired records, and view payment history. |
| Payments | `/platform/payments` and `/:id`. Read-only filtering and details. |
| Notifications | `/platform/notifications`. Read and type filters, mark one or all as read, and refresh the navbar unread count. |
| Profile | `/platform/profile`. Name and phone updates and rate-limited password changes. |

Lists use server pagination, allowlisted sorting, and URL-backed filters. Company and user searches are debounced. Replaced reads cancel stale Axios requests. Money amounts use the API's decimal strings and currency codes. Charts may convert individual values for plotting, with exact decimal strings retained for financial tooltips. The UI does not sum currencies together.

The dashboard cards read `data.companies`, `data.users`, `data.plans`, `data.subscriptions`, and `data.payments`. The charts map monthly company registrations, both status distributions, plans, and currency-specific monthly net collections from `data.charts`. Recent sections link directly to record details.

Sensitive actions have confirmation dialogs. Manual subscription activation sends only `{payment_confirmed:true}` after the administrator selects the confirmation checkbox. The displayed price comes from the server's subscription record. Validation errors remain beside their fields. A `409` shows the server conflict and refreshes the relevant record. A `419` refreshes CSRF and checks the session. The failed write stays failed until the user reviews it and explicitly submits again.

## Verification and handoff

Run `npm.cmd run lint` and `npm.cmd run build` from `frontend`. Use an isolated Laravel database and disposable accounts for browser mutations. Verify protected direct URLs, invalid and valid login, reload restoration, logout, company-role denial, dashboard data and charts, list filters, page controls, status transitions, plan limits, subscription confirmation and history, unread counts, and password rotation. Check the layout at desktop, tablet, and phone widths in English and Arabic and with both themes.

Phase 08 exercised the full platform workflow in headless Chrome against an isolated MariaDB instance and real Laravel cookie sessions. Desktop, tablet, and 390 px phone widths were checked, including Arabic RTL, English LTR, dark mode, and the mobile drawer. The test also covered chart empty and network error states, a subscription overlap conflict, and password rotation with a disposable account.

The Figma Make integration returned links to source resources, but the source content and a screenshot were unavailable. The implementation therefore uses the supplied STOCKMIND visual baseline. Further tenant dashboards can reuse the session, locale, theme, Axios client, and UI components through a separate role guard and role-specific API services. Platform permissions remain authoritative on the Laravel side. Billing gateways, tenant dashboards, avatar upload, and password reset remain outside Phase 08.
