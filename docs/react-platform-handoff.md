# STOCKMIND React platform handoff

## Verified starting point

The installed frontend uses React 19.3, React Router 8.5, Axios 1.21, Vite 8.4, Tailwind CSS 4.3 with the Vite plugin, Lucide React 1.84, and Recharts 3.11. ESLint and the production build passed. `BrowserRouter` already wraps the application in `src/main.jsx`. `src/index.css` imports Tailwind, and `src/App.jsx` renders the foundation screen. The services folder contains a shared Axios client, a CSRF initializer, and a health-check service.

Phase 08 still needs the auth context and login/session/logout methods, protected routes, layouts, pages, platform API services, and chart and icon usage. The corresponding packages are already installed.

## Local client and session

- Run Vite at `http://localhost:5173` and set `VITE_API_URL=http://localhost:8000`. Use `localhost` for both browser origins. The backend allows credentialed requests from the Vite origin and includes `localhost:5173` in Sanctum's stateful domains.
- Reuse `src/services/api.js` with `withCredentials: true`, `withXSRFToken: true`, and `Accept: application/json`. Axios sends the decoded `XSRF-TOKEN` cookie in the matching header. Use JSON for write requests.
- On login, await `GET /sanctum/csrf-cookie`, send `POST /login` with `{email,password}`, then retrieve `GET /api/auth/me`. Read the account from `data`. Allow platform routes only when `data.role === 'super_admin'`. A different role can have a valid tenant session.
- On reload, start in an unresolved auth state and call `GET /api/auth/me` before deciding whether to render or redirect. On logout, send `POST /logout` and clear the account and platform query state after success or an already-ended session.
- Keep credentials in the login form only. The browser owns the session cookie. The route guard is a UI boundary and the backend still checks every endpoint.

## Suggested folders

```text
src/
  auth/                  AuthProvider, useAuth, RequireSuperAdmin
  layouts/               SuperAdminLayout
  pages/
    LoginPage
    platform/            Dashboard, Companies, Users, Plans, Subscriptions,
                         Payments, Notifications, Profile
  services/
    api.js
    authService.js
    platform/            dashboard, companies, users, plans, subscriptions,
                         payments, notifications, profile
  components/            shared tables, pagination, form errors, confirmation dialogs
```

Add list and detail views where the module exposes both. Keep routes for login and public states outside the authenticated platform layout.

## API and errors

Use the [Super Admin API contract](super-admin-api.md) for methods, fields, and permissions. Standard responses wrap data in `data`. Company detail adds `details` beside `data`. Subscription detail adds `payments_by_currency`. Lists use `data`, `links`, and `meta`. Preserve filters and sort in URL query state, reset to page one when they change, and drive controls from `meta.current_page`, `meta.last_page`, and `meta.total`.

| Status | UI handling |
| --- | --- |
| `401` | Clear auth and show login. |
| `403` | Show access denied and recheck the current user if account status may have changed. |
| `409` | Show the server's `message` and `code`, then refresh the record before permitting another action. |
| `419` | Reinitialize CSRF and check `/api/auth/me`. If authenticated, refresh resource state and require a new confirmation for sensitive writes. Avoid automatic mutation replay. |
| `422` | Render field messages from `errors`. Clear password fields when returning to an entry form. |
| `429` | Use the browser-accessible `Retry-After` header when available. |

## Dashboard and workflows

- **Dashboard**. Bind cards to `data.companies`, `data.users`, `data.plans`, `data.subscriptions`, and `data.payments`. Plot `charts.company_registrations` with `month` and `count`. Turn status maps into chart rows. Plot `subscriptions_by_plan` using `plan_id`, `name`, and `count`. Group `monthly_collections` by `currency` before charting `gross`, `refunded`, and `net`. Keep decimal strings for display and use numeric series only for chart rendering. Render each currency separately.
- **Subscriptions**. Display both stored and effective status. Offer manual activation only for a pending subscription explicitly marked `manual`. Show its server-provided price and currency, require explicit collection confirmation, and send only `{payment_confirmed:true}`. A null activation method or payment conflict needs review. Refresh subscription and payment views after success. Cancellation does not imply a refund.
- **Notifications**. Read `/notifications/unread-count` for the badge. Read actions return an empty `204`. Refetch the unread count and current list after marking one or all notifications. Render notification content as text.
- **Profile**. Update only name and phone. Password change uses `current_password`, `password`, and `password_confirmation`. After `204`, clear the password form and retrieve the updated profile. The current session survives and its CSRF token rotates. Initialize CSRF again if needed before the next write.

## Phase 08 implementation order

1. Extend the auth service and add the auth provider, login screen, session restoration, and logout.
2. Build the protected platform layout and route tree with loading, denied, and logged-out states.
3. Add shared response handling and list controls, then implement platform service modules and the dashboard.
4. Build company and account screens, followed by plans, subscriptions, and payments.
5. Complete notifications and profile. Verify the full browser workflow against an isolated backend, including login, reload, logout, 419 recovery, and confirmation dialogs.
