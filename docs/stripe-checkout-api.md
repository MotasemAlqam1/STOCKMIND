# STOCKMIND Stripe Checkout API

Milestone 07 Phase 02 adds two Company billing routes. Both use the existing active-user, Company Admin, tenant session, tenant ownership and changed-password checks. Browser writes use Sanctum CSRF protection. POST also requires an active company. The company may have no current subscription, which permits first payment and renewal of an eligible term prepared through the existing Platform flow.

| Endpoint | Permission | Contract |
| --- | --- | --- |
| `POST /api/company/subscriptions/{subscription}/checkout` | `company.subscription.manage` | Send an empty body or `{}`, with no query fields. `201` means the Session was newly linked locally, including recovery after a lost response. `200` reuses an already linked open Session. `data` contains `subscription_id`, `payment_id`, `checkout_url` and the Session expiry `expires_at`. Limit 6 requests per minute per actor and company. |
| `GET /api/company/subscriptions/{subscription}/checkout` | `company.subscription.view` | Returns local status for eligible administrators, including restricted accounts. `data` contains `subscription_id`, `subscription_status`, nullable `payment_id` and `payment_status`, `amount` as a decimal string, `currency`, nullable term `starts_at` and `expires_at`, and `checkout_state`. Limit 30 reads per minute per actor. |

Both success responses are private and uncached. The GET ignores browser return flags and does not call Stripe. Here is a status example for a reserved, linked payment.

```json
{"data":{"subscription_id":42,"subscription_status":"pending","payment_id":16,"payment_status":"pending","amount":"129.95","currency":"USD","starts_at":null,"expires_at":null,"checkout_state":"awaiting_payment"}}
```

## Price and lifecycle

Platform creates the pending term with the purchased price and plan snapshot. Checkout compares the persisted amount and currency with the cycle’s purchased snapshot price and currency. An annual price of `129.95 USD` sends exactly `12995` minor units via Brick Math. The sandbox application bounds are 50 through 99,999,999 cents. The provider account may impose tighter limits. USD-only sandbox Checkout uses one card line and one unit. The existing manual path handles free and other supported manual terms, including JOD. Changing the catalog price leaves the purchased terms intact.

| Trigger | Attempt and status |
| --- | --- |
| No Stripe attempt | GET reports `none`. |
| Eligible POST | Under the company lock, reserve one `pending` payment with actor, subscription, exact amount and currency. Before linking the Session, GET reports `processing`. |
| Verified open Session | Link its unique test-mode ID and return its HTTPS `checkout.stripe.com` URL. GET ordinarily reports `awaiting_payment`. A linked PaymentIntent projects `processing`. No Checkout URL is retained in the database. |
| Provider timeout, transport rejection, temporary authorization loss, or lost link | Keep the reserved row. An explicit retry with no linked ID uses the same provider key and parameters within 85 minutes. An already linked attempt is retrieved by Session ID. |
| Verified Session expired unpaid, with no intent or a canceled intent that received zero | Mark that attempt `cancelled`. One explicit POST can replace it once. A local timeout, missing ID, or card decline alone leaves the attempt reserved. |
| Complete Session, including a provider response indicating payment | Link verified identifiers for later fulfillment, return `checkout_in_progress`, and keep local payment and subscription pending. Signed fulfillment is Phase 03. |
| Unlinked beyond 85 minutes, linked pending beyond two hours, or an event flagged for review | GET reports `needs_review`. A linked attempt can still be checked at Stripe. An unlinked attempt beyond the create window cannot be recreated automatically. |
| Historical state | GET projects `closed` for terminal nonpaid attempts without an event flag. A locally paid and activated term projects `paid`. A recorded paid attempt without an activated term projects `needs_review`. |

The existing company-first protocol locks the company, actor, relevant subscriptions by ID, then the affected payments by ID. A database transaction commits the reservation before any Stripe call. A separate transaction rechecks company, term, actor, stale session, eligibility and payment identity before linking or exposing a URL. POST cannot activate a term or mark a payment paid. Platform cancellation of a pending subscription is blocked while a Stripe payment is pending or paid. Manual activation keeps the existing Stripe-history guard. Company suspension can still revoke access immediately.

The Stripe v1 idempotency key is derived from the immutable attempt identity and creation time within the dedicated sandbox account. Stripe receives stable references and an absolute expiry two hours from reservation. A fresh provider retrieval after create or replay guards against a cached create response. Keep the sandbox account, environment, API version, return origin and request shape fixed while attempts are unresolved. The schema has no persisted provider request envelope. Switching these settings mid-attempt requires reconciliation before enabling Checkout again. After uncertain creation, an authenticated operator can inspect the sandbox by local references. This phase has no operator override or expiry job. Any request exception conservatively preserves the reservation until provider evidence can resolve it.

## Errors

| Status | Meaning |
| --- | --- |
| 401 / 403 / 404 / 419 | Existing authentication, permission, company/password eligibility, generic tenant ownership and CSRF responses. |
| 409 | `checkout_subscription_ineligible`, `subscription_overlap`, `subscription_snapshot_invalid`, `subscription_payment_conflict`, `checkout_already_paid`, `checkout_in_progress` or `checkout_reconciliation_required`. |
| 422 | Nonempty Checkout requests fail validation. Ineligible commercial terms return `stripe_currency_unsupported` or `stripe_amount_unsupported` in `errors.subscription`. |
| 429 | Rate limit with Retry-After. |
| 503 | Sanitized `stripe_unavailable` for disabled/incomplete configuration or Stripe API errors. A failed call may have created a Session. Check status and retry explicitly. |

## Configuration and rollout

Reuse installed `stripe/stripe-php` v23.1.0 with the pinned `2026-11-18.endive` request version. Stripe account identity is checked using the owner-configured test key before Session calls. Set `STRIPE_SECRET_KEY` in private runtime configuration and `STRIPE_ACCOUNT_ID` to the matching sandbox account. Set `STRIPE_CHECKOUT_ORIGIN` to the trusted frontend origin. HTTPS is required except for HTTP on localhost or 127.0.0.1. Success and back-out return to `/company/subscriptions/{id}` with display-only flags. The Checkout adapter uses a 2-second connect and 8-second per-request deadline, with SDK automatic retries disabled.

`STRIPE_CHECKOUT_ENABLED` defaults to false. Keep it disabled for end users until Phase 03 can safely fulfill a payment. No browser SDK, card storage, webhook endpoint, or actual payment is part of Phase 02. For later isolated sandbox verification, use Stripe’s documented test values and review the Session and local payment records without logging Checkout URLs or provider payloads. [Stripe sandbox testing](https://docs.stripe.com/testing)

The sandbox verification confirmed the pinned API uses `ui_mode=hosted_page` and `allowed_payment_method_types` to restrict the eligible payment methods to card. Checkout disables Adaptive Pricing so the USD amount stays exact. Stripe rejected the former request parameters with HTTP 400. A sandbox Session listing confirmed no Session was created for that disposable attempt before verification moved to a fresh fixture. [Checkout Session API](https://docs.stripe.com/api/checkout/sessions/create)

## Verification and commit scopes

The focused tests use mocked Stripe responses with real Laravel session, route and database behavior. The guarded MariaDB contention runner, `php scripts/stockmind-checkout-contention.php`, uses the existing disposable Company harness. It requires an empty migrated `stockmind_phase06_test_*` database on a dedicated loopback MariaDB port, `SESSION_DRIVER=database` and matching `STOCKMIND_TEST_DATADIR`. Two independent workers wait on the company row, then reach the mocked Stripe barrier outside any transaction and return the same committed payment.

| Check | Result |
| --- | --- |
| Full SQLite regression | 139 tests and 2,683 assertions passed. |
| Focused disposable MariaDB 10.4.32 | 30 tests and 598 assertions passed across Checkout, Platform and Company. |
| MariaDB contention | Two independent InnoDB waiters were observed on the company row after 437 ms. The workers returned 200 and 201 and committed one pending payment and one linked mock Session under one Stripe idempotency key. The subscription remained pending. |
| PHP syntax, routes and whitespace | PHP syntax and `git diff --check` passed. Audit found 149 relevant routes and the existing 46 permissions. |
| Stripe sandbox | The authorized test key authenticated to the same account as the Stripe CLI. On disposable MariaDB, real Checkout returned 201 and a retry returned 200 for the same payment and hosted Session. The return route and a paid browser claim left both records pending until the owner completed the test-card payment. Stripe confirmed USD 1.25, and signed webhook fulfillment and duplicate delivery passed. Separate manual billing remained active. See the [sandbox webhook verification](stripe-webhooks-api.md#stripe-sandbox-verification). |

The disposable MariaDB listener was shut down. Its temporary data directory remains because recursive deletion was blocked by the command policy.

Keep configuration, routes, service, controller and Platform cancellation safety in one buildable Checkout commit with the focused tests. The guarded contention runner and evidence can travel with that scope. Keep the Phase 01 architecture documents and the final verification handoff identifiable in Git. Exclude active configuration, disposable artifacts and the owner’s existing changes.
