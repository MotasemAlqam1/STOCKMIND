# STOCKMIND Company Admin Postman Desktop walkthrough

Use the isolated workflow for the academy demonstration. It creates and edits disposable records and stops its own PHP server when finished. For reads on an existing development account, use individually authored GET requests and an authorized session. The Company collection intentionally refuses the normal development URL. Keep all mutation examples on the disposable instance.

## Set up the isolated API

1. From `backend`, use the Phase 03 [MariaDB setup and preflight](milestone-02-phase-03-verification.md#reproduce-in-an-isolated-environment). Start on an empty migrated disposable schema and leave `127.0.0.1:18081` available. Keep the existing XAMPP service and development environment as they are.
2. Run `node scripts/stockmind-company-newman.cjs --desktop`. The runner verifies the engine, schema, port, data directory, and database session configuration, seeds the named fixture set, and starts the API. Leave the terminal open. Import the temporary environment path printed by the runner. It contains only generated fixture values and defaults to `allow_mutations=false`.
3. In Postman Desktop, import `backend/postman/STOCKMIND_Company.postman_collection.json` and select the generated disposable environment. The blank reusable template is `backend/postman/STOCKMIND_Company_Local.postman_environment.json`. To use it instead, copy the generated values into local environment values. Keep the shared template blank and avoid syncing the private environment.
4. Check that the selected environment has `base_url=http://127.0.0.1:18081` and `frontend_url=http://localhost:5173`. In the local value for `allow_mutations` enter `true` only after checking the terminal preflight. Use **No Auth**. Enable the cookie jar and clear any stale cookies for the isolated API before starting. Do not alternate between `localhost` and `127.0.0.1` for the API hostname.
5. The collection supplies `Accept: application/json` and the SPA `Origin` and `Referer`. It captures and URL-decodes the latest `XSRF-TOKEN` response cookie for writes. When building individual requests outside the collection, add `Accept: application/json`, `Origin: {{frontend_url}}` and `Referer: {{frontend_url}}/`. Writes with a JSON body also use `Content-Type: application/json`. For all writes, set `X-XSRF-TOKEN` to the URL-decoded current cookie value. Refresh it after login or password change.

## Manual requests

Every row uses the header and cookie rules above. An empty body means send no body. Examples show representative fields and use placeholders for fixture IDs. All paths in this table append to the selected `{{base_url}}`. Controllers in the Company rows live under `backend/app/Http/Controllers/Api/Company/`, services under `backend/app/Services/Company/`, and Company requests and resources under `backend/app/Http/Requests/Company/` and `backend/app/Http/Resources/Company/`. The route file for those rows is `backend/routes/stockmind-company-api.php`.

| Step | Method and full URL | JSON body | Expected result | Handler, request, and resource |
| --- | --- | --- | --- | --- |
| 1 | `GET {{base_url}}/api/health` | Empty | 200, `{"application":"STOCKMIND","status":"online","database":"connected"}` | `routes/api.php`, `Api/HealthController@index`, direct database connectivity check and JSON response |
| 2 | `GET {{base_url}}/sanctum/csrf-cookie` | Empty | 204, with XSRF and session cookies | Sanctum package route, `CsrfCookieController@show`, Laravel cookie and session middleware |
| 3 | `POST {{base_url}}/login` | `{"email":"{{company_admin_email}}","password":"{{company_admin_password}}"}` | 200, `{"message":"Logged in.","data":{"role":"company_admin","must_change_password":false}}` | `routes/stockmind-auth-web.php`, `Api/AuthController@login`, `AuthService::login`, `LoginRequest` and `UserResource` |
| 4 | `GET {{base_url}}/api/auth/me` | Empty | 200, `{"data":{"role":"company_admin","company_id":1}}` | `routes/stockmind-auth-api.php`, `Api/AuthController@me`, account and session middleware, `UserResource` |
| 5 | `GET {{base_url}}/api/company/account-status` | Empty | 200, `{"data":{"company_status":"active","subscription_state":"active","operations_allowed":true,"reason_code":null}}` | `AccountStatusController@show`, `AccountStatusService::data`, `CompanyQuery` and status JSON |
| 6 | `GET {{base_url}}/api/company/dashboard` | Empty | 200, `{"data":{"employees":{"active":2,"inactive":1},"warehouse_count":3,"part_count":0}}` | `DashboardController@index`, `DashboardService::data`, `CompanyQuery` and aggregate JSON |
| 7 | `GET {{base_url}}/api/company/employees?per_page=10&sort=id&direction=asc` | Empty | 200, `{"data":[{"id":42,"role":"warehouse_manager"}],"links":{},"meta":{"total":3,"per_page":10}}` | `EmployeeController@index`, `EmployeeService::paginate`, `CompanyQuery` and paginated `EmployeeResource` |
| 8 | `POST {{base_url}}/api/company/employees` | `{"name":"Disposable Demo Employee","email":"demo-unique@example.test","role":"warehouse_employee","password":"{{temporary_employee_password}}","password_confirmation":"{{temporary_employee_password}}"}` | 201, `{"data":{"id":43,"role":"warehouse_employee","is_active":true,"must_change_password":true}}` | `EmployeeController@store`, `EmployeeService::create` and `EmployeeCapacity::requireSeat`, `CompanyMutation` and `EmployeeResource` |
| 9 | `GET {{base_url}}/api/company/employees/{{demo_employee_id}}` | Empty | 200 with the created employee | `EmployeeController@show`, `EmployeeService::find`, `UserPolicy::view`, `CompanyQuery` and `EmployeeResource` |
| 10 | `GET {{base_url}}/api/company/plan-usage` | Empty | 200, `{"data":{"employees":{"used":3,"limit_state":"finite","limit":3,"available":0,"over_limit":false}}}` | `SubscriptionController@usage`, `BillingService::currentSubscription` and `PlanUsageService::data`, `CompanyQuery` and usage JSON |
| 11 | `POST {{base_url}}/api/company/employees` | Use step 8 with a new email and `"role":"super_admin"` | 422, `{"message":"The selected role is invalid.","errors":{"role":["The selected role is invalid."]}}` | `EmployeeController@store`, `CompanyMutation` rejects before the service |
| 12 | `GET {{base_url}}/api/company/employees/{{fixture_foreign_employee}}` | Empty | 404, `{"message":"Resource not found.","code":"resource_not_found"}` | `EmployeeController@show`, `EmployeeService::find`, `CompanyQuery`, tenant-scoped lookup |
| 13 | `POST {{base_url}}/logout` | Empty | 200, `{"message":"Logged out."}` | `routes/stockmind-auth-web.php`, `Api/AuthController@logout`, `AuthService::logout` and JSON |
| 14 | `GET {{base_url}}/api/auth/me` | Empty | 401, `{"message":"Unauthenticated."}` | `routes/stockmind-auth-api.php`, `auth:sanctum` rejects before `AuthController@me` |

Save the returned ID from step 8 as a local `demo_employee_id` before step 9. Use a fresh disposable fixture for a repeat demo because step 8 consumes the last employee seat. To show a capacity conflict on the same fixture, send the valid creation body with a second unique email and expect `409 employee_limit_reached`.

For passwords with quotes, braces, backslashes, or whitespace, construct the raw request in **Scripts → Pre-request** with `pm.request.body.update(JSON.stringify(payload))` and read each input from `pm.environment.get(...)`. The supplied collection builds bodies this way. The example bodies are readable templates for the manual sequence.

## Inspect the request and evidence

- In a request's **Headers** view, verify JSON and SPA headers. Use **Cookies** for the isolated host and confirm that login sets a session cookie. Avoid copying authentication cookie values into screenshots or reports.
- Read the response status above the body, inspect **Body → Pretty → JSON**, and use the response **Headers** tab to inspect `Set-Cookie` and `Retry-After` where relevant.
- Inspect **Scripts → Pre-request** and **Post-response** at collection and request level. Collection scripts guard the target and refresh CSRF. Request scripts check the status, validate response fields, and capture workflow identifiers. The full collection is meant to run from its first request and stops if a prerequisite fails.
- After the demonstration, remove the disposable Postman environment and clear the isolated cookies. Press Enter in the runner terminal to stop the owned server and remove the generated environment file and fixture rows. Confirm the cleanup message. The disposable database instance can then be shut down using the verification procedure.

Newman executed the Company collection during Phase 03. Postman Desktop interaction is an owner demonstration step and was not executed in this verification.
