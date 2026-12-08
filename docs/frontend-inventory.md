# STOCKMIND React Inventory

The Company Admin operational workspace adds a lazy Inventory module with balance lists and details, scoped totals, movement history and details, and forms for all five stock commands. The module uses the existing Company operational guard, Axios/Sanctum, list and resource hooks, shared controls, locale, and theme. Employee-specific workspaces remain deferred. Laravel remains authoritative for operational eligibility, permissions, assignment, inventory and replay. [Verified backend handoff](react-inventory-handoff.md)

## Connected endpoints and routes

All ten endpoints were exercised from the browser against disposable MariaDB. The API prefix is `/api/company/inventory`.

| Method and suffix | Browser workflow | Observed |
| --- | --- | --- |
| GET `/` | Inventory list through `inventory.list` | 200 and paginated balance |
| GET `/summary` | Inventory totals and location stock preview through `inventory.summary` | 200 and exact totals |
| GET `/{inventory}` | Click a part in the balance list through `inventory.get` | 200 and balance detail |
| GET `/movements` | Movement History through `inventory.movements` | 200 and paginated history |
| GET `/movements/{movement}` | Open a movement or land on the command receipt through `inventory.movement` | 200 and immutable snapshots |
| POST `/opening-stock` | Opening Stock form | 201, then a later opening request at a different unused shelf returned 409 |
| POST `/receipts` | Stock Receipt form | Original 201 committed, explicit retry returned 200 |
| POST `/issues` | Stock Issue form and reason | 419 before explicit retry returned 201. A later issue against the depleted shelf returned 409. |
| POST `/transfers` | Transfer form, two selections, preview and confirmation | 201 and unchanged company total |
| POST `/adjustments` | Stock Adjustment form with direction and reason | 201 and retained zero balance |

`InventoryWorkspace.jsx` renders `/company/inventory`, `/:id`, `/movements` and `/movements/:movement` below that base. The five forms are under `/stock/:operation`. Warehouse, shelf and part views can link to an Inventory list filtered by the current item ID. Balance list filters include the existing zero-inclusive flag, and summary uses the same balance filters without pagination or sort. Movement history accepts part, warehouse, shelf, type and UTC time bounds. Date fields enter whole minutes while existing exact second query values remain supported by the API. IDs and large totals stay exact when displayed.

## Stock command walkthrough

1. The form reuses paginated pickers for active parts and independently selects warehouse, floor and shelf on each applicable side. Changing a parent clears its descendant choices. It validates positive integer quantities, safe numeric IDs, distinct transfer shelves, issue reasons and required notes. The source and destination previews read scoped totals and are informational until Laravel locks and revalidates the balances.
2. Transfer confirmation names both locations, the part and quantity. The form maps workflow fields to the corresponding operation in `services/inventory.js`, including the approved enum values for issue reason and adjustment direction. The service sends decimal JSON integers and an `Idempotency-Key` header through the shared Axios client.
3. A successful 201 or replay 200 navigates to the authoritative movement detail. Balance, summary and history read fresh data on return through their normal routes. The confirmation shows original snapshots and does not apply a historical replay to current balance state.

## UUID and explicit retries

`StockForm` creates one UUID for a logical submission, freezes the request body, and suppresses duplicate clicks through `useAction`. On a transport failure, server error, UUID conflict, 419 or 429, the form retains the same UUID and payload and disables edits. Retry is explicit. The existing Axios interceptor refreshes CSRF after 419 without replaying the write. A known initial validation or business rejection permits a corrected new submission. After an ambiguous failure, a later denial leaves the original command available for reconciliation.

Opening, transfer, and demand or internal-use issue commands qualify for recovery in the same browser tab when their normalized body contains no notes. Before dispatch, `pendingStock.js` stores only the validated UUID and exact command fields. Tenant ID, user ID and operation define the storage key. On return to the same form, the authenticated account can inspect the saved IDs, quantity and applicable reason, then confirm an explicit retry. A successful 201 or 200, or a definitive first rejection, clears the matching saved entry. Restoring a saved entry itself never posts stock.

Receipt, adjustment, other-reason issue, and any command with optional notes use memory only. The form warns users to keep the page open on an uncertain result and to reconcile using Movement History if they leave. The same fallback applies when browser storage is unavailable or the tab session ends. The client never stores free-text notes, credentials or authentication data in the recovery entry. Closing the tab, clearing storage, or moving to another browser prevents this recovery.

In the browser test, Chrome intercepted a real committed 201 Receipt response before delivery to React. The UI displayed the transport error and kept the fields frozen. Sending Retry produced HTTP 200 with the same key and byte-for-byte JSON body, and the subsequent balances showed a single addition. Chrome also removed the disposable XSRF cookie, observed HTTP 419 on Issue and succeeded only after explicit retry.

## Verification

The production preview used verified loopback Laravel with a separate disposable MariaDB 10.4.32 schema. Chrome exercised the ten routes and five writes and checked Company Dashboard, Employees, Warehouse navigation, Platform Dashboard, Companies, Users and logout. For the transfer, 14 units became 4 and 10 on the two shelves. Downward adjustment left a zero row, after which Issue returned insufficient stock. Opening on an unused shelf was rejected after operational history existed.

Chrome 158.0.8127.108 and Edge 158.0.4370.61 each checked Inventory, Movement History, and the Transfer form at 1440, 1024, 768, and 390 px in English LTR and Arabic RTL, with light and dark themes. Each browser made 48 layout checks with visible action bounds, contained page width and correctly associated labels. The first mobile inspection found an untranslated Quantity label, which was corrected and included in the final browser check. The runs reported no uncaught browser exceptions or application console errors. These are focused browser and accessibility checks.

The disposable database ended with two balance rows and five movements. The fixture confirmed that protected rows were preserved before dropping the test schema. All test listeners were shut down and the private fixture was removed.

`npm.cmd run lint`, `npm.cmd run build`, and `git diff --check` passed. Existing backend verification remains valid and was retained. No application backend, schema, dependencies, development data, prior UI polish or owner study guide changed. The new code is in the Inventory data service and lazy workspace, with scoped links and shared picker, error and locale integrations.

Phase 06 also interrupted a committed Opening Stock response. After navigation and reload, the original account recovered the UUID and exact payload. A different tenant saw a fresh form. Cancelling the confirmation sent no write, and confirming returned HTTP 200 and cleared the saved entry. The receipt test verified that its note never entered recovery storage and its in-page retry still worked. [Milestone 04 final verification](milestone-04-final-verification.md)
