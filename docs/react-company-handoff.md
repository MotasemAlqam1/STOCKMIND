# STOCKMIND React Company Admin handoff

The Phase 04 client should consume the Phase 03 verified backend. The [Company Admin API](company-admin-api.md) defines field limits, server class mappings, and full JSON examples. Use the contracts below with the existing React JavaScript and JSX application.

## Authentication and routing

Use the shared `frontend/src/services/api.js` client with credentials and XSRF support. Retain `AuthProvider` and its `GET /api/auth/me` bootstrap. Sign in through `GET /sanctum/csrf-cookie` and `POST /login`. Refresh the current-user resource following a profile or password update. Clear sensitive form state and cached company data on logout or session loss. Existing tenant sessions need one fresh sign-in after rollout.

| Current user | Destination and guard |
| --- | --- |
| Super Admin | Existing `/platform/dashboard` and Platform guard |
| Company Admin, password change required | `/change-password`. Narrow account status is available. |
| Company Admin, operations allowed | `/company/dashboard` after `GET /api/company/account-status` confirms `operations_allowed:true` |
| Company Admin, operations restricted | `/account-status` with links to approved account pages after the password condition is satisfied |
| Employee, password change required | `/change-password` using the shared endpoint |
| Employee, password change complete | `/account-status`, current-user data and sign-out. Employee operational screens remain deferred. |
| Unauthenticated user | `/login` |

Use the same destination logic after login, on reload, and for direct URLs. For a bookmarked operational page, resolve identity and status before rendering. Access still depends on the server. Treat a status request failure as a retryable error and withhold operational data. Avoid retry loops on a forced password change or expired subscription.

The Company status resource is `{company_status,subscription_state,operations_allowed,reason_code,must_change_password,subscription}` under `data`. Company status includes `pending`, `active`, `rejected` and `suspended`. Subscription state includes `none`, `pending`, `scheduled`, `active`, `expired`, `cancelled`, `invalid` and `overlapping`. `subscription` is null or `{starts_at,expires_at}`. The boolean already incorporates policy. `reason_code` is null or `password_change_required`, `company_inactive`, or `subscription_inactive`.

## Requests and responses

Put Company calls in `src/services/company.js`. Paths below append to `/api/company` except the full shared auth route. GET requests have no body. Writes take JSON objects and no query parameters. Empty actions accept no body or `{}`. One resource or an aggregate uses `{"data": ...}`. Lists use `data`, `links` and `meta`. A 204 response has no JSON.

| Request | Parameters or JSON body | Successful result |
| --- | --- | --- |
| `GET /dashboard` | None | 200 Dashboard |
| `GET /employees` | Employee list filters and pagination below | 200 paginated Employee |
| `POST /employees` | `{name,email,phone?,role,password,password_confirmation}` | 201 Employee |
| `GET /employees/{employee}` | Employee ID | 200 Employee |
| `PATCH /employees/{employee}` | Employee ID, at least one of `{name?,email?,phone?}` | 200 Employee |
| `PATCH /employees/{employee}/role` | Employee ID, `{role}` | 200 Employee |
| `PATCH /employees/{employee}/activate` | Employee ID, empty | 200 Employee |
| `PATCH /employees/{employee}/deactivate` | Employee ID, empty | 200 Employee |
| `PATCH /employees/{employee}/password` | Employee ID, `{password,password_confirmation}` | 204 |
| `GET /roles` | None | 200 array of `{key,default_permissions}` |
| `GET /permissions` | None | 200 Permission Registry array |
| `GET /employees/{employee}/permissions` | Employee ID | 200 Employee Permissions |
| `PUT /employees/{employee}/permissions` | Employee ID, `{overrides:[{permission,effect}]}` | 200 Employee Permissions |
| `DELETE /employees/{employee}/permissions/{permission}` | Employee ID and literal registered permission key; empty | 204 |
| `GET /warehouses/options` | Warehouse options filters and pagination below | 200 paginated Warehouse |
| `GET /employees/{employee}/warehouses` | Employee ID | 200 `{employee_id,warehouses:[Warehouse]}` |
| `PUT /employees/{employee}/warehouses` | Employee ID, `{warehouse_ids:[id,...]}` | 200 `{employee_id,warehouses:[Warehouse]}` |
| `GET /settings` | None | 200 Company Settings |
| `PATCH /settings` | At least one of `{name?,email?,phone?,address?}` | 200 Company Settings |
| `GET /subscription` | None | 200 current Subscription or null |
| `GET /subscriptions` | Subscription filters and pagination below | 200 paginated Subscription |
| `GET /subscriptions/{subscription}` | Subscription ID | 200 Subscription |
| `GET /plan-usage` | None | 200 Usage |
| `GET /payments` | Payment filters and pagination below | 200 paginated Payment |
| `GET /payments/{payment}` | Payment ID | 200 Payment |
| `GET /notifications` | Notification filters and pagination below | 200 paginated Notification |
| `GET /notifications/unread-count` | None | 200 `{count}` |
| `PATCH /notifications/{notification}/read` | Notification ID, empty | 204 |
| `PATCH /notifications/read-all` | Empty | 204 |
| `GET /profile` | None | 200 Profile |
| `PATCH /profile` | At least one of `{name?,phone?}` | 200 Profile |
| `GET /account-status` | None | 200 Account Status |
| `PATCH /api/auth/password` | `{current_password,password,password_confirmation}` | 204 |

Identifiers are positive numeric record IDs. For employee creation and edits, the API normalizes email and checks global uniqueness. Phone and address can be null where supported. Currency, approval, ownership, status, and billing fields are server-controlled. Password strings require at least 12 characters, fit within 72 bytes, and contain no NUL. Send password values without trimming. The new password must differ from the current value. The shared change and employee-reset endpoints rate-limit per actor.

### Lists and response fields

All lists accept `page` (1–1,000,000), `per_page` (1–100, default 15), `sort` and `direction` (`asc` or `desc`). Defaults are `created_at desc` except warehouse options, which use `name asc`. The API breaks ties by ID. Read `meta.current_page`, `meta.last_page`, `meta.per_page` and `meta.total`. The pagination envelope also carries `links.first`, `links.last`, `links.prev` and `links.next`.

| List | Allowed filters | Sort |
| --- | --- | --- |
| Employees | `search` (name, email or phone), `role`, `is_active=0` or `1` | `id,name,email,created_at,is_active` |
| Warehouse options | `search` (name or code) | `name,id` |
| Subscriptions | `status` (stored value), `billing_cycle`, `from`/`to` (expiration date) | `id,created_at,expires_at,status` |
| Payments | `subscription_id`, `provider`, `status`, `currency`, `from`/`to` (creation date) | `id,created_at,paid_at,status` |
| Notifications | `read=0` or `1`, `type` | `id,created_at` |

Search is capped at 100 characters. Dates are inclusive UTC `YYYY-MM-DD`. Subscription cycles are `monthly` and `annual`. Payment providers are `manual` and `stripe`. Payment statuses are `pending`, `paid`, `failed`, `cancelled`, `partially_refunded`, and `refunded`. Use separate currency values and format decimal strings for display.

| Payload | Fields |
| --- | --- |
| Dashboard | `employees:{active,inactive,by_role}`, `warehouse_count`, `part_count`, `current_subscription` (Subscription or null), `usage`, `recent_notifications` (up to five) |
| Employee | `id,name,email,phone,role,is_active,must_change_password,created_at,updated_at` |
| Registry | `key,non_delegable,assignable_to_roles,actor_has_permission,feature,feature_available` |
| Employee Permissions | `employee_id,role,is_active,role_defaults,role_ceiling,overrides,effective_permissions`. Each override is `{permission,effect,currently_applies}`. |
| Warehouse | `id,name,code,is_active` |
| Company Settings | `id,name,email,phone,address,currency` |
| Subscription | `id,plan_id,price,currency,billing_cycle,status,effective_status,activation_method,starts_at,expires_at,cancelled_at,created_at,plan_snapshot` |
| Usage | `subscription_id,employees,warehouses,parts`. Each category contains `used,limit_state,limit,available,over_limit`. |
| Payment | `id,subscription_id,amount,refunded_amount,currency,provider,status,paid_at,created_at` |
| Notification | `id,type,title,message,data,read,read_at,created_at`. Event data is allowlisted. |
| Profile | `id,name,email,phone,avatar,role,company_id,is_active,must_change_password,email_verified_at,company`, where company contains `id,name,status,currency`. |

Subscription snapshot fields are `name,monthly_price,annual_price,currency,warehouse_limit,employee_limit,part_limit,has_forecasting,has_ai_chatbot` when valid. The current purchased snapshot drives usage. Display `finite` with its number and remaining capacity, `unlimited` with null cap and availability, and `unknown` with a review message and null cap/availability. Above-limit existing accounts remain active. Creation and reactivation can return a capacity conflict even if an earlier read showed spare capacity.

Employee roles are `warehouse_manager`, `warehouse_employee` and `purchasing_officer`. Use fixed options from `/roles`. An override effect is `grant` or `revoke`. Submit only changed keys, without duplicates. Reset a single key using DELETE. Respect the registry's role ceiling and non-delegation fields. Show feature availability separately from effective RBAC and disable override mutations for inactive employees. Use the full assignment response to preserve selected warehouses across options pages. Send the complete selected set when saving, use `[]` to clear, and label a retained inactive link separately.

## Pages and code to reuse

| Client route | API integration and reusable pieces |
| --- | --- |
| `/company/dashboard` | Dashboard, account status and navigation. Reuse dashboard cards, responsive layout and existing locale formats. |
| `/company/employees` | Filtered employee list with `ListPage`, `Pagination` and `useResource`. |
| `/company/employees/new`, `/company/employees/:id` | Employee forms and detail, role and availability actions, temporary reset, permission editor and warehouse picker. Reuse form fields, `useAction` and `ConfirmAction`. |
| `/company/settings` | Contact settings with read-only currency and field errors. |
| `/company/subscription`, `/company/subscriptions`, `/company/subscriptions/:id` | Current plan, usage, and subscription history or detail. |
| `/company/payments`, `/company/payments/:id` | Payment list, filters, and detail. Preserve currency and decimal formatting. |
| `/company/notifications` | Owned list and read actions. Refresh unread count and preview after successful read actions. |
| `/company/profile` | Name, phone, and link or form for shared password change. |
| `/account-status` and `/change-password` | Restricted routes, explanation and permitted navigation, shared password completion. |

Build a Company sidebar with the existing theme and locale contexts and shared visual primitives. Preserve English LTR, Arabic RTL, light and dark modes. Reuse `PreferencesControls`, shared empty/loading states, and existing error normalization. Store filters and page in the URL. Cancel stale reads when identity, route, or filters change.

## Error handling

| Status | Client behavior |
| --- | --- |
| 401 | Clear authenticated state, refresh the sign-in flow and request fresh tenant authentication. |
| 403 | Show denial. On `password_change_required` open password change. On `company_inactive` or `subscription_inactive` re-fetch account status and direct the user there. Keep `role_denied` and `permission_denied` distinct from lifecycle. |
| 404 | Show the same missing-resource UI for missing and inaccessible IDs. |
| 409 | Map `employee_limit_reached`, `employee_limit_unavailable`, `employee_inactive` and `warehouse_inactive`. Refresh the affected record and usage, then let the user decide whether to submit again. |
| 419 | Refresh CSRF, verify `/api/auth/me` and require explicit resubmission if the user is still authenticated. |
| 422 | Render Laravel `errors` beside fields, including indexed override and warehouse keys. Preserve allowed non-sensitive inputs. |
| 429 | Honor `Retry-After`, retaining the existing `useAction` behavior. |

Never automatically replay a failed sensitive write. Phase 04 integration and browser verification are separate from this handoff.
