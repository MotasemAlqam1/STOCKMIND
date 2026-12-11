# STOCKMIND Milestone 07 — Business rules

Phase 01 planning baseline is `22ecfee`. The local audit found 147 relevant routes and 46 permissions. The plan adds six routes and reuses the permission registry. See the [Milestone 06 handoff](milestone-06-final-verification.md) and [authorization rules](authorization.md).

## Subscription and payment decisions

- Use Stripe sandbox hosted Checkout for one card payment per monthly or annual term. Keep Platform creation, renewal eligibility, and manual activation for manual records. A Company Admin pays an existing eligible pending subscription. The current expiration rules govern when a new term may begin.
- Charge the pending subscription’s frozen price and matching purchased snapshot currency and cycle. Keep existing entitlements and historical price intact. Use an initial USD sandbox allowlist. Free plans, JOD and other currently unsupported checkout cases remain on the existing manual path. A supported currency is never substituted for the purchased currency.
- Browser arrival, cancellation and refresh provide navigation and local status only. A signed, corroborated payment event drives activation. A verified payment that can no longer activate a term is recorded and flagged for financial review. Refunds, disputes, recurring renewals and live Stripe need separate business approval.
- Deduplicate Checkout attempts and payment handling independently. Coordinate company suspension, subscription cancellation, expiry, and manual activation via the existing company-first lock. A term starts at committed activation, uses existing month/year no-overflow arithmetic, and cannot overlap another entitlement window.

## Assistant decisions

- A current authenticated tenant user must have effective `company.ai.use` and strict purchased `has_ai_chatbot`. Every data lookup independently enforces the existing operation’s permissions, tenant, active warehouse and assignment, and strict purchased `has_forecasting` where applicable. Workspace and employee role ceilings stay in place.
- Support a small catalog of read-only inventory, procurement and intelligence questions. Laravel selects operations, limits requests, projects facts and creates references. Ollama formats answers from those facts. Missing or unauthorized information yields a safe limitation or ordinary access error. Forecasts describe observed fulfilled issues, and outstanding supply stays separate from on-hand availability.
- Chats are private to the tenant and author. Current authorization governs conversation retrieval and source links. Model inputs and outputs receive size and schema checks. Avoid card details, credentials, contacts, private notes, raw model traces and full provider payloads. Phase 04 proposes a short chat retention window and explicit deployment configuration.

## Compatibility and decisions

| Existing capability | Design consequence |
| --- | --- |
| `subscriptions` stores status, activation method, price, currency, cycle, entitlement snapshot and dates | Reuse `manual\|stripe` and `pending\|active\|expired\|cancelled`. A provider subscription/customer mapping, recurring invoices, dunning and automatic renewals lack dedicated persistence. |
| `payments` stores `DECIMAL(12,2)`, provider, recorded actor, status, and nullable unique Session and PaymentIntent IDs | Reuse the payment primary key as durable checkout attempt identity. Apply bounds tighter than storage for Stripe. Existing refund fields can describe a recorded refund. Refund and dispute workflows require separate approval. |
| `payment_events.event_id` is unique, with status, optional payment link, processed timestamp and safe error | Deduplicate delivery by event ID and enforce object-level invariants under lock. There is no checkout request envelope or raw event archive. Unknown outcomes can require operator reconciliation. |
| `ai_chats` has composite tenant/user and tenant/warehouse relationships and a conversation index | Store bounded question/answer plus safe reference descriptors in existing fields. There is no separate conversation record, turn idempotency key, normalized citation table, or retention-policy column. |
| Existing Stripe SDK and Ollama HTTP adapter | Reuse installed and locked `stripe/stripe-php` v23.1.0 and Laravel HTTP. No SDK, package, migration, or permission addition is proposed. |

The fixed-term, USD-only sandbox plan leaves no material Phase 02 product decision open. Phase 02 implementation still requires explicit go-ahead. The owner provisions sandbox configuration for live test-mode verification. Adding currencies, recurring billing, automated refunds, live keys, extra assistant capabilities or different retention requires separate approval. See the [Stripe plan](stripe-integration-plan.md), [assistant plan](ai-assistant-architecture.md) and [phase gates](milestone-07-implementation-plan.md).
