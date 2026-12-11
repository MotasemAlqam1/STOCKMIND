# STOCKMIND AI Assistant API

Milestone 07 Phase 04 adds three Company APIs. They require Sanctum, an active tenant account, current tenant session, changed temporary password, active company and subscription, effective `company.ai.use`, and Boolean `has_ai_chatbot: true` in the purchased snapshot. The existing role defaults and ceilings govern grants. Each query independently checks current warehouse assignment, tenant ownership and the underlying permissions. Chat is private to the author within the tenant.

| Method and path | Contract |
| --- | --- |
| `GET /api/company/ai/conversations` | Recent visible conversations. `data` contains `conversation_key`, `intent` and UTC `updated_at`, newest first. |
| `GET /api/company/ai/conversations/{conversation}` | Visible turns for an owned UUID. `data` contains `conversation_key`, `intent` and `turns`, newest first. Unknown, unowned and currently inaccessible threads return generic 404. |
| `POST /api/company/ai/messages` | Accepts strict JSON and returns `201` with `data` containing the new turn. Omit the UUID to start a conversation. An existing UUID must retain the same topic, warehouse and part or purchase order. |

History accepts optional `per_page` from 1 to 30 (default 20) and an opaque `cursor`. The response provides `meta.next_cursor`. Continue while it is present, even after a partially filled page. The service inspects at most 60 candidate rows per page. Cursor integrity is tied to the user, tenant and list or conversation. The API caches no successful response.

This example uses synthetic warehouse and part IDs.

```json
{"locale":"en","intent":"stock_on_hand","args":{"warehouse_id":4,"part_id":19},"question":"How many are on hand?"}
```

A turn contains `id`, `conversation_key`, `intent`, `locale`, `status`, `outcome`, `question`, plain-text `answer`, `facts`, `references`, `limitations` and UTC `created_at`. Facts are ordered records with `key` and typed `value`. Keep quantity and monetary strings exact, and handle nullable observations. References contain a server-defined `type`, scoped resource IDs and any relevant observation dates. Build internal navigation from these fields. A completed turn has outcome `answered`, `facts_only` or `insufficient_data`. Pending and failed turns have null answer and outcome, with empty facts and references.

| Intent | Typed arguments beyond `warehouse_id` | Required permissions beyond `company.ai.use` and result |
| --- | --- | --- |
| `stock_on_hand` | `part_id` | `company.inventory.view`. Existing inventory summary reports the scoped on-hand quantity. |
| `purchase_order_status` | `purchase_order_id` | `company.purchase_orders.view`. Owned order must be anchored in the selected active warehouse. Returns status and exact ordered, confirmed accepted and outstanding totals. At most 100 lines. |
| `demand_history` | `part_id`, optional `window_days` 7–90, default 30 | `company.inventory.view` and `company.reports.view` plus purchased Forecasting. Returns observed fulfilled issues, eligible and zero-demand day counts and sufficiency. |
| `forecast` | `part_id`, optional `window_days` 7–90 and `horizon_days` 1–30 | `company.inventory.view` and `company.forecasting.view` plus purchased Forecasting. Default to saved window capped at 90 and a 30-day horizon. Returns approved moving average, forecast total, backtest evidence and MAE/WAPE or null reasons. |
| `purchase_recommendation` | `part_id` | `company.inventory.view`, `company.forecasting.view`, `company.purchase_orders.view` and `company.suppliers.view` plus purchased Forecasting. Uses saved policy, separates on hand, outstanding and lead-window supply, and exposes exact MOQ and cost details for up to three eligible ranked suppliers. |

IDs are positive JSON safe integers. Submit locale `en` or `ar`, a nonempty question of up to 500 characters and only the documented fields. The typed selectors determine the scope and intent. The server rejects recognized credential and payment-number formats and strips control characters. Avoid sharing personal or secret details in chat. Laravel sends the sanitized question and a small projection of allowed scalar facts to Ollama. Supplier references, contact information, record names, notes, previous turns and raw ledgers stay out of the prompt. Ollama selects at most six allowed fact keys in a strict JSON response. Laravel validates that selection, formats the displayed answer and sends authoritative quantities and references. Invalid generated content produces `facts_only`. Missing history produces `insufficient_data`. A genuine zero is retained. Demand covers fulfilled issues. Outstanding supply does not add to on-hand stock.

## Failure handling and deployment

Use `AI_PROVIDER=ollama`, `OLLAMA_BASE_URL=http://127.0.0.1:11434` and an already installed `OLLAMA_MODEL=qwen3.5:4b`. Only loopback HTTP endpoints are allowed. Provider redirects and cloud model names are rejected. The approved budgets are at most 2 seconds to connect and 20 seconds total, one inference per message, 4,096 context tokens and at most 256 predicted tokens. The serialized message cap is 3,700 bytes before provider submission. The API limits history to 30 requests per minute per user and submissions to six per user and 30 per tenant per minute. Use Laravel shared cache for rate limits and the one-user/two-tenant in-flight limits. Database locks are released before inference. Laravel rechecks access before submitting facts and again before returning or recording a completion.

Normal Sanctum and tenant errors retain their existing meanings. Input and cursor validation return 422, changed conversation scope returns `409 ai_conversation_scope_conflict`, and in-flight contention returns `429 ai_busy`. Missing model and provider connection failures return `503 ai_unavailable`. Timeout returns `504 ai_timeout`. The failed turn can be recovered through history. After a browser disconnect, refresh history before submitting an explicit retry. Turns do not have an exactly-once key and mutations are limited to chat records.

History reads enforce the 30-day cutoff. Old rows remain in storage. No physical deletion or new scheduler task is enabled. Scope and projected facts are authenticated with Laravel encryption inside existing `access_scope` JSON, and current access is checked before returning any conversation or supplier reference. Keep the app key available for any retained history. Legacy rows without the new scope envelope stay hidden. A stale pending turn is shown as failed. Treat questions and answers as escaped plain text in the UI.

## Verification and commit scopes

The focused suite verifies access, warehouse scope, conversation ownership, retention, strict input, bounded queries, fact-only fallback, expiry and provider errors with mocked responses. The same synthetic fixture matrix can run with `STOCKMIND_AI_REAL=1` and PHPUnit filter `test_all_intents_are_grounded_in_real_reads_and_render_both_languages` against the authorized local Ollama installation and a verified disposable database. It logs intent, locale, latency and token counts without prompt text or record IDs. [Ollama chat API](https://docs.ollama.com/api/chat) · [Ollama structured outputs](https://docs.ollama.com/capabilities/structured-outputs)

The real Ollama 0.40.21 run used the installed `qwen3.5:4b` digest `d8b0f5e9760c…`, disposable MariaDB, and synthetic fixtures. All 10 requests produced validated fact selections and localized answers, with 129 assertions passing.

| Intent | Example checked against Laravel data | English workflow | Arabic workflow |
| --- | --- | --- | --- |
| Stock on hand | 5 units | 15.07 s | 4.72 s |
| Purchase order | 14 ordered, 8 accepted, 6 outstanding | 4.28 s | 5.85 s |
| Demand history | 60 fulfilled units | 3.84 s | 6.80 s |
| Forecast | 10.000 units over five days | 3.58 s | 6.91 s |
| Purchase recommendation | 5 on hand, 6 outstanding, 6 lead-window units, unit cost `19.450` | 6.99 s | 7.29 s |

These are elapsed Laravel test-workflow times, including provider generation, authorization and storage. The median was 6.32 s. Provider-reported generation took 3.38–14.94 s, with 79–212 input tokens and 29–78 output tokens. This is one local run and does not predict production latency. The bilingual verification checks rendered answers and facts against fixtures. It does not establish model accuracy on free-form questions.

| Regression check | Result |
| --- | --- |
| Full SQLite | 157 tests, 3,014 assertions passed. |
| Focused disposable MariaDB 10.4.32 | 55 tests, 930 assertions passed, covering AI, inventory reads, forecasting, demand, procurement and Stripe. |
| PHP syntax, route and permission audit, whitespace | Passed. 153 relevant routes and the existing 46 permissions. |

The disposable listener closed on shutdown. Its process stayed open past the wait deadline, so the verified disposable process was stopped. Its temporary directory remains. The existing development MariaDB and Ollama listeners stayed running.

Keep AI routing, scope enforcement, provider constraints, conversation storage and tests together in a buildable backend checkpoint. The API contract and measured evidence can accompany the checkpoint. Keep earlier Stripe scopes separate and exclude local configuration and database artifacts. React integration can begin after owner approval of Phase 05.
