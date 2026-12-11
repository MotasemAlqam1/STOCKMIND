# Milestone 07 API plan

Six proposed endpoints bring the relevant total from 147 to 153 after implementation. Permission count stays 46. Paths below include Laravel’s `/api` prefix. All new resource endpoints send `Cache-Control: no-store`.

## Middleware

- **Account billing** runs the API group with Sanctum SPA session and CSRF for browser writes, `auth:sanctum`, `user.active`, `role:company_admin`, `tenant.session`, `tenant`, `password.changed` and the listed permission. Checkout creation also uses `company.active`. Status remains account-level and available to eligible restricted Company Admins. Apply per-actor and per-company checkout throttles (initially 6 attempts/minute each) plus a status throttle (30 reads/minute per actor).
- **AI** runs the stateful API group, `auth:sanctum`, `user.active`, `role:company_admin,warehouse_manager,warehouse_employee,purchasing_officer`, `tenant.session`, `tenant`, `password.changed`, `company.active`, `subscription.active`, `permission:company.ai.use` and existing strict snapshot entitlement. Permission ceilings decide each role’s actual access. Reads also run ownership and current tool checks. Throttle history at 30 reads/minute per actor and messages as documented in the [AI plan](ai-assistant-architecture.md).
- **Webhook** is registered under the API prefix with Sanctum frontend stateful middleware removed for this exact route, no session/cookie auth, and no global CSRF relaxation. Limit ingress to POST and 256 KiB, validate raw signed payload via an endpoint-specific verifier, and tune ingress limits to accommodate Stripe retries. Use fixed clock tolerance (300 seconds initially) with a synchronized clock. No user-facing tenant claims are used.

## Matrix

| Method and path | Guard | Proposed controller / service | Request | Success |
| --- | --- | --- | --- | --- |
| `POST /api/company/subscriptions/{subscription}/checkout` | Account billing, active company, `company.subscription.manage` | Company `SubscriptionCheckoutController::store` / `SubscriptionCheckoutService::start` | Positive numeric owned subscription ID in path, empty JSON body | `201` new Session linked, `200` same Session recovered or reused. `data` has `subscription_id`, `payment_id`, `checkout_url`, `expires_at`. |
| `GET /api/company/subscriptions/{subscription}/checkout` | Account billing, `company.subscription.view` | Company `SubscriptionCheckoutController::show` / `SubscriptionCheckoutService::status` | Positive numeric owned subscription ID in path | `200` with `data` status projection below. Read local state only. |
| `POST /api/webhooks/stripe` | Webhook signature + test/account boundary | `StripeWebhookController::__invoke` / `StripeWebhookService::handle` | Raw Stripe snapshot event and `Stripe-Signature` header | `204` for durably handled, ignored or quarantined verifiable events and terminal replays. |
| `GET /api/company/ai/conversations` | AI + current per-conversation authorization | Company `AiConversationController::index` / `AiConversationService::list` | Optional opaque `cursor`, `per_page` 1–30 default 20 | `200` with `data` of `conversation_key`, `intent`, `updated_at` and `meta.next_cursor`. Cursor orders by latest visible turn ID descending. |
| `GET /api/company/ai/conversations/{conversation}` | AI + owned conversation and current tool authorization | Company `AiConversationController::show` / `AiConversationService::show` | Canonical UUID, optional `cursor` and `per_page` as above | `200` with `data.conversation_key`, `data.intent`, `data.turns` descending by ID and `meta.next_cursor`. |
| `POST /api/company/ai/messages` | AI + per-tool effective authorization and scope | Company `AiMessageController::store` / `AiChatService::ask` | Strict JSON message below | `201` with turn fields, including outcomes `answered`, `insufficient_data` or `facts_only` for a completed turn. |

Register proposed `routes/stockmind-checkout-api.php` and `routes/stockmind-ai-api.php`. Resolve subscriptions and conversations only after tenant guards. Billing amounts and terms follow the [Stripe rules](stripe-integration-plan.md). AI tools and types follow the [intent matrix](ai-assistant-architecture.md).

## Contracts and errors

The Checkout status projection returns `subscription_id`, raw `subscription_status`, `payment_id` (nullable), raw `payment_status` (nullable), `amount` (decimal string), `currency`, `starts_at`, `expires_at` (nullable UTC timestamps) and derived `checkout_state`. Use `none`, `awaiting_payment`, `processing`, `paid`, `closed`, or `needs_review`. A linked pending Session is `awaiting_payment` within its expected window. An unlinked pending attempt is `processing` within the create window. Use `needs_review` for a paid but unactivated term, unresolved attempts past their expected window, or recorded event reconciliation flags. A formerly activated term remains paid after later expiry/cancellation. Status cannot prove an unpaid charge from silence. The existing account status stays authoritative for operational access.

Example AI message. Omit `conversation_key` for a new thread. Repeat the same `intent` and scope for an existing thread.

```json
{"locale":"en","intent":"stock_on_hand","args":{"warehouse_id":4,"part_id":19},"question":"How many are on hand?"}
```

Accepted locale values are `en` and `ar`. A turn includes `id`, `conversation_key`, `intent`, `locale`, `status`, `outcome` (nullable), `question`, `answer` (nullable plain text), `facts`, `references`, `limitations`, and UTC `created_at`. Facts have a canonical `key` and typed `value` (money stays a decimal string). References contain an allowlisted `type`, positive resource IDs and optional UTC observation bounds. React makes internal links from these. Failed and pending historical turns return null answer/outcome and empty facts/references. Store bounded canonical facts needed to preserve completed answers in the same versioned JSON envelope as safe references. Keep app session-bound reads out of shared caches.

| HTTP | Result |
| --- | --- |
| 400 / 413 | Webhook `stripe_signature_invalid` or `stripe_event_invalid` for invalid signature/envelope or live mode. Use `stripe_payload_too_large` at application ingress if the proxy has not already rejected it. |
| 401 / 403 / 404 | Existing inactive-session, role/permission, feature and tenant errors. Cross-tenant or mismatched parent resources and unowned/hidden conversations return generic `resource_not_found`. An unassigned own warehouse never yields facts. |
| 409 | Checkout `checkout_subscription_ineligible`, `subscription_overlap`, `subscription_snapshot_invalid`, `subscription_payment_conflict`, `checkout_already_paid`, `checkout_in_progress`, `checkout_reconciliation_required`. AI `ai_conversation_scope_conflict` for changing a still-owned, visible thread’s selector. |
| 419 / 422 / 429 | Existing CSRF failure, validation and rate-limit contracts. Invalid Checkout terms include `stripe_currency_unsupported` or `stripe_amount_unsupported`. Strict AI field/selector validation uses the existing validation errors map. Retry-after is returned with throttling. |
| 502 / 503 / 504 | Known sanitized provider errors such as `ai_invalid_response`, `ai_unavailable`, `ai_timeout`, `stripe_unavailable`. Keep provider details private. For a webhook, a transient provider/DB failure returns 5xx for delivery retry. |

Preserve standard response sanitization. The existing global Company exception responder masks all 5xx bodies. If machine-readable provider failure codes are implemented, allow only these explicitly constructed safe responses through on the new routes and preserve generic responses for unexpected failures.
