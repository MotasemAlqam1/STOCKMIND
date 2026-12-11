# STOCKMIND Stripe webhooks and fulfillment

Milestone 07 Phase 03 adds `POST /api/webhooks/stripe`. This is a stateless server-to-server route. The route has no Sanctum session, tenant cookies, or CSRF dependency. Company and Platform session middleware remain in place. The [Checkout API](stripe-checkout-api.md) still owns checkout initiation and status reads. Browser return flags do not update billing or grant workspace access.

## HTTP contract and configuration

Send a Stripe v1 snapshot event as the raw body, up to 256 KiB, with the `Stripe-Signature` header. Laravel verifies the raw bytes and signature timestamp with the installed Stripe SDK before parsing the event. It accepts the configured single Stripe sandbox account. A snapshot event from that account can omit `account`. Live events, other explicit accounts, and organization context are rejected. Current Stripe reads authenticate with the sandbox account and use the pinned API version from Checkout. [Stripe webhook delivery and signatures](https://docs.stripe.com/webhooks)

| HTTP | Meaning |
| --- | --- |
| `204` | Committed fulfillment, terminal unpaid state, acknowledged ignore, safely recorded reconciliation issue, or a terminal event-ID replay. The empty response discloses no billing state. |
| `400` | `stripe_signature_invalid` for signature or timestamp failure. `stripe_event_invalid` for malformed or unsupported envelope scope, live mode or an invalid Checkout object. |
| `413` | `stripe_payload_too_large`. Set an equivalent limit at the proxy to reject large requests before Laravel. |
| `503` | `stripe_unavailable` for missing configuration, provider outage, unconfirmed reported success or an unexpected transaction failure. Retry the event with a fresh Stripe signature. |

Configure `STRIPE_SECRET_KEY` with the owner-provisioned sandbox key, `STRIPE_ACCOUNT_ID` with its matching account, and `STRIPE_WEBHOOK_SECRET` with the signing secret for this specific endpoint or its local CLI forwarder. Keep these outside Git. Register the exact HTTPS endpoint as a snapshot destination, or use local CLI forwarding for an isolated demonstration. Keep clock synchronization. Choose an ingress limit that accommodates Stripe retries. Checkout can stay disabled while webhooks process already-created test attempts. Enable Checkout for test users only after verifying the configured sandbox flow end to end. [Stripe fulfillment guide](https://docs.stripe.com/checkout/fulfillment.md?ui=full-page)

## Event lifecycle

| Type | Behavior |
| --- | --- |
| `checkout.session.completed` | For a signed paid snapshot, retrieve the current Session and its expanded PaymentIntent and confirm paid status before processing. An unpaid completion leaves the reservation pending. |
| `checkout.session.async_payment_succeeded` | Same verification and fulfillment for a signed paid snapshot. A success event whose signed snapshot claims an unpaid state is flagged. The Checkout creation path still enables cards only. |
| `checkout.session.expired` and `checkout.session.async_payment_failed` | Cancel the local pending attempt only when the sandbox read confirms an expired, unpaid Session with no known intent or a canceled sandbox intent that received zero. Otherwise keep the current payment state. |
| Other valid types or unrelated Checkout Sessions | Record an ignored event. |

The signed and retrieved Session must agree with the local Stripe attempt on Session ID, client reference, company, subscription, payment ID, expiration and exact USD minor units. Known Intent identifiers must agree. Positive fulfillment requires an authenticated complete and paid Session plus a succeeded sandbox PaymentIntent for the same gross and received amount and currency. For lost Checkout responses, the verified metadata and local pending attempt allow the webhook to bind its previously missing Session ID. The webhook does not store raw events, signatures, card details, Checkout URLs or provider error bodies.

Provider retrieval happens before the database transaction. The transaction locks the company, relevant subscriptions in ID order, then the affected subscription’s payments in ID order. It claims the unique Stripe event ID with a no-op upsert and reads the resulting receipt under lock. A terminal receipt returns the same acknowledgement. Another event ID for the same paid attempt leaves the committed result intact. Unique Session and Intent constraints also guard against conflicting attempts. A transient error rolls back the receipt, payment, term and notifications together.

Verified money is recorded against the original payment. For an eligible company and pending term, Laravel activates the term in the same commit, stamps the verified success event time on the payment, starts the term at fulfillment, and uses the existing monthly or annual no-overflow calendar. The purchased price and snapshot stay intact. The Company Admin notification uses the existing deduplication key. Prior paid or refunded states cannot be downgraded by delayed or out-of-order deliveries.

## Reconciliation and refunds

An ineligible company or subscription, an overlap, invalid stored terms, or competing manual payment can block activation after the payment itself has been verified. The payment remains recorded as paid and the event receives a safe reconciliation reason. The operator notification contains local record identifiers. Metadata, amount or payment identity contradictions are quarantined without crediting unverified money. A mismatching event is linked to a local payment only where the Session identity was already independently linked or the payment passed the local correlation checks.

Review the event status, local payment and current signed-in sandbox object before taking billing action. Replaying a transient failure can complete the rolled-back transaction. A processed or quarantined receipt is terminal under normal delivery. Distinct replays never reactivate a previously recorded paid attempt. This phase has no automated refunds, dispute handling, alternate activation after a failed business decision, or operator override endpoint.

## Verification and commit scopes

Tests use signed synthetic requests through Laravel and mocked Stripe reads. The guarded `php scripts/stockmind-stripe-webhook-contention.php` runner requires the existing isolated MariaDB Company harness and an empty migrated disposable schema. It runs three independent webhook deliveries against a held company-row lock, including two deliveries of the same event ID and one separate event ID for the same payment. It verifies one paid payment, one activation, one notification and two durable event receipts.

| Check | Result |
| --- | --- |
| Full SQLite regression | 150 tests and 2,821 assertions passed, including 11 webhook tests. |
| Focused disposable MariaDB 10.4.32 | 64 tests and 928 assertions passed across webhook, Checkout, Platform, Company, authentication and authorization. |
| MariaDB contention | Three independent InnoDB waiters were observed on the company row after 551 ms. All returned 204. The database committed one paid payment, one activation, one notification, and two event receipts. One receipt was processed and the other ignored. |
| PHP syntax, routes and whitespace | PHP syntax and whitespace checks passed. The route audit found 150 relevant routes and the existing 46 permissions. |
| Actual Stripe sandbox | See the separate sandbox verification below. |

The owned MariaDB instance was stopped and the development listener on port 3306 remained running. The disposable directory `%TEMP%/stockmind-webhooks-d07fd19d8780` was left in place in accordance with the cleanup constraint.

Keep webhook route registration, signature verification, provider reads, fulfillment, reconciliation notifications and focused tests in one buildable Phase 03 checkpoint. The guarded contention runner and evidence can accompany that scope. Keep Phase 02 checkout dependencies before fulfillment. Exclude runtime configuration, payload exports, logs, database artifacts, UI polish and the owner’s study guide.

## Stripe sandbox verification

On 2026-12-10 the owner-provisioned test key authenticated successfully, and Stripe CLI 1.55.15 resolved to the same sandbox account. The persistent Checkout flag was disabled, and its account and return origin were unset. The verified account, dedicated loopback return origin, CLI listener signing secret and `STRIPE_CHECKOUT_ENABLED=true` were supplied only to the disposable Laravel process. Existing environment files were left in place.

Laravel created a real Stripe-hosted Session for a USD 1.25 monthly fixture. The repeated request reused it. Before payment, loading the browser-return route and supplying a paid query claim left both payment and subscription pending, with zero linked events.

| Sandbox check | Observed result |
| --- | --- |
| Owner test-card payment | Authenticated Stripe reads showed a complete, paid Checkout Session and a succeeded sandbox PaymentIntent for exactly 125 USD cents. |
| Signed delivery | Stripe CLI forwarded the actual `checkout.session.completed` event. Laravel returned `204`. The timestamp on the local paid record matched the Stripe event creation time. |
| Payment and term | One USD 1.25 Stripe payment became `paid`. One subscription became `active` via Stripe, from 2026-12-10 10:41:06 UTC to 2027-01-10 10:41:06 UTC. |
| Purchased terms and access | The price and purchased snapshot were preserved, and operational and inventory access became available. This fixture did not include Forecasting or AI Chatbot. Both stayed disabled in the snapshot and effective authorization. |
| Receipt and notification | One payment event was persisted as `processed` and matched the Stripe event. One activation notification was addressed to the Company Admin. |
| Duplicate delivery | The harness resubmitted the same raw Stripe event and signature. Laravel returned `204` again. The payment, receipt, notification counts and subscription dates remained identical. |
| Isolation and shutdown | All writes were scoped to disposable MariaDB on loopback port 33319. Manual billing remained active. The disposable Laravel server, receiver, Stripe CLI listener and MariaDB instance were stopped. The development listener on port 3306 retained its original process and received no verification writes. The disposable directory `%TEMP%/stockmind-stripe-sandbox-41e26a35a097` remains. |

After correcting the pinned Checkout request fields, the focused Checkout and webhook SQLite suite passed 20 tests and 249 assertions. PHP syntax and whitespace checks passed.
