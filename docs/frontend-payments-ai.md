# STOCKMIND React payments and AI assistant

Phase 05 adds Stripe Checkout to the existing Company subscription details page and a lazy-loaded AI Assistant section to the operational Company Workspace. The existing Company Admin, account-status, temporary-password and Platform routing still governs browser access. The backend independently authorizes every request.

## Integration map

| Workflow | Frontend and API |
| --- | --- |
| Start or resume Stripe Checkout | `SubscriptionCheckout.jsx` calls `POST /api/company/subscriptions/{subscription}/checkout` only on an explicit click. |
| Read verified payment state | The same component calls `GET /api/company/subscriptions/{subscription}/checkout`, including on a Checkout return. It refreshes the standard Company status and subscription resources when Laravel reports a verified payment. |
| Browse chats | `AssistantWorkspace.jsx` calls `GET /api/company/ai/conversations` and follows opaque cursors. |
| Open a conversation | The assistant route calls `GET /api/company/ai/conversations/{conversation}`, renders authorized turns and can refresh or paginate history. |
| Send a question | The assistant composer calls `POST /api/company/ai/messages` with a supported intent, typed warehouse and record IDs, locale and question. Follow-ups reuse the authorized scope. |

The shared `paymentsAi.js` adapter uses the existing Axios and Sanctum instance. Workspace navigation and the assistant lazy route are in `CompanyLayout.jsx` and `CompanyWorkspace.jsx`. Arabic strings are isolated in `locales/paymentsAi.js` and loaded by existing preferences. The assistant stylesheet uses the existing tokens and logical directions. No browser Stripe SDK or new dependency is required.

## Checkout behavior

The current and historical subscription views and manual payment records remain available. Subscription details show purchased terms and a separate Stripe sandbox status card. Pending, paid, failed and other payment statuses are taken from Laravel. A terminal closed Checkout is labelled closed or expired because the status contract does not distinguish the two. Dates come from the subscription response. Checkout initiation is offered for supported pending USD terms on an eligible active company. A disabled integration or an incomplete sandbox configuration produces a recoverable error and leaves manual billing available.

The browser accepts only HTTPS `checkout.stripe.com` hosted test Session paths. Duplicate clicks are suppressed. An error triggers a local status read. The next explicit attempt uses the backend’s durable retry behavior. On return, the page runs a bounded sequence of status reads for unresolved payments. Checkout return flags supply navigation context only. A return or caller-supplied paid flag grants no access. Once verified, the user can follow the existing payment-record link and workspace access reflects the refreshed backend status.

## Assistant behavior

The purchased AI entitlement controls the available state. Forecasting topics additionally require the purchased forecasting flag. The UI offers Stock on hand, Purchase order status, Demand history, Forecast and Purchase recommendations with approved suggestions and the existing scoped warehouse and record pickers. Demand and forecast can use optional validated windows. Follow-up messages use the scope of a backend reference. A failed-only thread without an available scope can be viewed and refreshed.

Answers and questions render as plain React text. Selected facts keep exact numeric and monetary strings. Only recognized reference types with positive safe IDs can produce internal links. The loading state accounts for measured backend inference time. Session handling and HTTP 419 token refresh reuse the existing interceptor. A timed-out or ambiguous request requires a conversation check before the next explicit send. The UI provides the server’s 30-day visibility window and has no deletion or operational mutation controls.

## Browser verification

The browser harness used a production React build served on loopback with real Laravel HTTP, isolated MariaDB 10.4.32 and the installed local Ollama model. The Chrome workflow exercised all five endpoints. It submitted English and Arabic questions, obtained the exact fixture balance of 17 units twice, opened owned history and verified the internal source link target. A separate Company Admin received 404 for the conversation. An AI-free subscription showed the unavailable state. A delayed request was interrupted by switching conversations, and the old history did not appear in the new view. Removing the CSRF token caused an actual 419. The interceptor refreshed the token, and one explicit resubmission succeeded without an automatic replay.

Chrome observed a real unpaid sandbox Checkout creation and reuse. The browser initiated navigation to the verified Stripe endpoint. The fixture Session was expired after the test without payment. A simulated return and paid claim still showed the authenticated pending state. A separate disposable fixture showed Laravel’s paid state and refreshed account status. The earlier [real sandbox payment and signed webhook evidence](stripe-webhooks-api.md#stripe-sandbox-verification) remains the verification of actual Stripe settlement and fulfillment.

Chrome 158.0.8127.108 and Edge 158.0.4370.61 passed 32 layout checks each for paid billing and conversation history at 1440, 1024, 768 and 390 px in English LTR, Arabic RTL, light and dark themes. The harness checked document overflow and rendered workspace state. Both recorded zero application console errors, warnings and uncaught exceptions. Inventory, Purchase Orders, Company Employees, Platform Companies and login redirection after browser session loss passed representative Chrome regression checks.

Both browsers passed 16 additional checks for pending Checkout with both actions present, bringing the matrix to 48 checks each. A separate Chrome run verified actual HTTP 503 for disabled Stripe and an unavailable Ollama model, and HTTP 504 for an unreachable Ollama instance. Recovery refreshed reads without another mutation. Lint, production build and `git diff --check` passed. The route audit found 153 relevant routes and 46 permissions.

## Configuration and checkpoint scopes

Use `VITE_API_URL` for Laravel with the matching Sanctum and CORS frontend origin. Stripe uses the backend sandbox settings and frontend Checkout return origin already described in the [Checkout API](stripe-checkout-api.md). Ollama and the installed model remain server-side with the configuration in the [AI Assistant API](ai-assistant-api.md). Keep active keys, hosted URLs, test browser profiles and database artifacts out of Git.

Suggested frontend checkpoints are Company Stripe Checkout and status recovery, and Company AI workspace with its navigation and localization. Keep shared service and preference changes with their first dependent scope or combine the frontend additions if the split would break a checkpoint. Verification documentation can accompany the final frontend checkpoint.
