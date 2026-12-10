# STOCKMIND React Inventory Intelligence

The Company Admin workspace exposes Inventory Intelligence at `/company/intelligence`. Warehouse, part, view and an optional applied demand window can be deep-linked. Existing account, session, temporary-password and operational routing stay in effect. The current Company subscription provides the purchased forecasting flag. Observed demand remains available on eligible subscriptions without forecasting. The existing employee browser restriction continues to direct employees to account status. Laravel still authorizes each request independently.

| Workflow | Live endpoint under `/api/company/inventory-intelligence/warehouses/{warehouse}` |
| --- | --- |
| Configured Warehouse Overview | GET `/overview` |
| Part Demand History | GET `/parts/{part}/demand` |
| Moving-average Forecast and Backtest | GET `/parts/{part}/forecast` |
| Supplier Comparison and Purchase Recommendations | GET `/parts/{part}/recommendations` |
| Load Replenishment Settings | GET `/parts/{part}/settings` |
| Save Replenishment Settings | PUT `/parts/{part}/settings` |

## Component map

- `IntelligenceWorkspace.jsx` owns selection, tabs, subscription state, bounded pagination and applied demand-window changes. It uses the existing warehouse and part pickers. Resource hooks abort stale reads on scope or tab changes.
- `IntelligenceAnalytics.jsx` renders observed demand, coverage, sufficiency, movement classification, forecast and chronological evaluation. Historical bars use UTC day buckets and keep missing quantities null. The dashed forecast line represents the API's rounded daily moving average. The horizon total comes directly from the API. Both plots have keyboard-accessible tables.
- `IntelligenceRecommendations.jsx` displays each candidate's current terms, minimum order quantity, exact monetary values and reasons. On-hand, overall outstanding and each supplier's lead-window supply are distinct. The manually submitted PO handoff uses navigation state bound to the current user. The order form rechecks the warehouse, supplier and current part terms before prefilling.
- `ReplenishmentSettings.jsx` shows virtual defaults and persisted settings, validates ranges, and replaces the full setting record. Preferred supplier IDs use the API's strict JSON integer contract without a floating-point conversion. Laravel rechecks the selected supplier. The existing Axios 419 handler refreshes CSRF, and another submit requires explicit user action.
- `NotificationInbox.jsx` uses existing Company inbox list, count and read actions. Intelligence entries show translated generic text, a resolved state and a link to the workspace. The Company bell preview also localizes the generic alert. Other notification types keep their existing display.

## Numerical and chart semantics

The observed fixture has 60 fulfilled units over 30 completed UTC days. Its daily rate is `2.000`. A five-day forecast yields `10.000` units. The steady-demand backtest reports zero error. A fully observed zero-demand period displays a zero forecast and unavailable WAPE because its actual denominator is zero. A new part displays insufficient history. MAE is in units and WAPE is a historical error ratio. The chart distinguishes future projection from fulfilled observations. Lost sales and unfulfilled demand are outside the available ledger.

The recommendation fixture has five units on hand and 12 outstanding, including six overdue. The six eligible lead-window units produce an inventory position of 11, which meets the inclusive reorder point of 11. Against target stock 31, the proposal needs 20 units before MOQ. MOQ raises it to 25 at `19.450 JOD` per unit, for `486.250 JOD`. The proposal leaves on-hand and purchasing records unchanged until manually submitted in the authorized purchase-order workflow.

## Browser verification

Chrome 158.0.8127.108 exercised all six Intelligence endpoint contracts against real Laravel HTTP and an isolated MariaDB 10.4.32 fixture. The run verified forecast and historical charts, keyboard access to the observed-demand table, overview and supplier filters, exact proposal figures, manual purchase-order prefill, virtual and saved settings, denied foreign warehouse access and the existing restricted employee route. With forecasting absent from the purchased plan, the feature view showed its unavailable state and the observed-demand view still loaded.

A real 419 left the settings PUT unreplayed. The same form succeeded after the tester explicitly submitted again. A blocked forecast request reported a network error and recovered on explicit read retry. The Company bell preview and inbox showed the generic alert, which could be marked as read and linked back to Intelligence. Database checks confirmed the saved settings and read state, with unchanged ledger, inventory, purchasing, shipment and assignment records.

Chrome and Edge 158.0.4370.61 each passed 96 checks across overview, demand, forecast, recommendations, settings and inbox at 1440, 1024, 768 and 390 px in English LTR, Arabic RTL, light and dark themes. Both recorded zero application console errors, warnings or uncaught exceptions. An earlier Edge pass detected transient horizontal overflow during chart resizing. The chart container now clips that reflow and both browser runs passed. Focused accessibility checks covered labelled controls, keyboard access to the observation table and in-bounds navigation/actions.

A separate Chrome smoke verified HTTP 200 for Inventory, movement history, Purchase Orders, Shipments, Company Employees and Platform Companies, with unchanged fixture state. Frontend lint, the production build and Git whitespace checks passed. Full backend suites and contention results from Phase 04 were reused.

## Checkpoint scopes

Keep the Company navigation, locale entries, Intelligence views, shared API adapter and error messages together. Review the Company inbox annotation and the procurement handoff changes with their dependencies. This documentation can follow as a separate checkpoint. Phase 04 backend reports provide the retained HTTP, arithmetic, contention and performance evidence. [Phase 04 verification](milestone-06-phase-04-verification.md)

The final report records the stale-term revalidation and manual draft submission checks, the latest benchmark and the exact checkpoint manifest. [Milestone 06 final verification](milestone-06-final-verification.md)
