# Database design

Companies scope users, warehouse structures, catalog records and procurement. A warehouse owns floors and each floor owns shelves. Inventory is the balance for a company, part and shelf. Stock movements hold the directional quantities and before and after snapshots. The ledger is the independent basis for reconciliation.

Supplier offers link suppliers to parts. Order lines freeze a unit price. A shipment item points to an order line, allocations point to receiving shelves and confirmed allocations link to ledger postings. Pending allocations do not affect balances. Subscriptions retain purchased plan terms and payments reference the company and subscription. Authorization also depends on application policies and tenant scope.

## Foreign keys in the migrated database

Generated from the SQLite schema after running the 30 [Laravel migrations](../backend/database/migrations). Composite references share one row. Model relationships live in [app/Models](../backend/app/Models).

| Child | Columns | Parent | Referenced columns | Delete rule |
|---|---|---|---|---|
| ai_chats | company_id, warehouse_id | warehouses | company_id, id | RESTRICT |
| ai_chats | company_id, user_id | users | company_id, id | RESTRICT |
| ai_chats | company_id | companies | id | RESTRICT |
| categories | company_id | companies | id | RESTRICT |
| companies | approved_by | users | id | RESTRICT |
| inventory | company_id, shelf_id | shelves | company_id, id | RESTRICT |
| inventory | company_id, part_id | parts | company_id, id | RESTRICT |
| inventory | company_id | companies | id | RESTRICT |
| notifications | company_id, user_id | users | company_id, id | RESTRICT |
| notifications | user_id | users | id | RESTRICT |
| notifications | company_id | companies | id | RESTRICT |
| parts | company_id, category_id | categories | company_id, id | RESTRICT |
| parts | company_id | companies | id | RESTRICT |
| payment_events | payment_id | payments | id | RESTRICT |
| payments | recorded_by | users | id | RESTRICT |
| payments | company_id, subscription_id | subscriptions | company_id, id | RESTRICT |
| payments | company_id | companies | id | RESTRICT |
| purchase_order_items | company_id, part_id | parts | company_id, id | RESTRICT |
| purchase_order_items | company_id, purchase_order_id | purchase_orders | company_id, id | RESTRICT |
| purchase_order_items | company_id | companies | id | RESTRICT |
| purchase_orders | company_id, approved_by | users | company_id, id | RESTRICT |
| purchase_orders | company_id, created_by | users | company_id, id | RESTRICT |
| purchase_orders | company_id, warehouse_id | warehouses | company_id, id | RESTRICT |
| purchase_orders | company_id, supplier_id | suppliers | company_id, id | RESTRICT |
| purchase_orders | company_id | companies | id | RESTRICT |
| replenishment_settings | company_id, preferred_supplier_id | suppliers | company_id, id | RESTRICT |
| replenishment_settings | company_id, part_id | parts | company_id, id | RESTRICT |
| replenishment_settings | company_id, warehouse_id | warehouses | company_id, id | RESTRICT |
| replenishment_settings | company_id | companies | id | RESTRICT |
| shelves | company_id, warehouse_floor_id | warehouse_floors | company_id, id | RESTRICT |
| shelves | company_id | companies | id | RESTRICT |
| shipment_allocations | company_id, shelf_id | shelves | company_id, id | RESTRICT |
| shipment_allocations | company_id, shipment_item_id | shipment_items | company_id, id | RESTRICT |
| shipment_allocations | company_id | companies | id | RESTRICT |
| shipment_items | company_id, purchase_order_item_id | purchase_order_items | company_id, id | RESTRICT |
| shipment_items | company_id, shipment_id | shipments | company_id, id | RESTRICT |
| shipment_items | company_id | companies | id | RESTRICT |
| shipments | company_id, confirmed_by | users | company_id, id | RESTRICT |
| shipments | company_id, received_by | users | company_id, id | RESTRICT |
| shipments | company_id, purchase_order_id | purchase_orders | company_id, id | RESTRICT |
| shipments | company_id | companies | id | RESTRICT |
| stock_movements | company_id, reversed_movement_id | stock_movements | company_id, id | RESTRICT |
| stock_movements | company_id, shipment_allocation_id | shipment_allocations | company_id, id | RESTRICT |
| stock_movements | company_id, performed_by | users | company_id, id | RESTRICT |
| stock_movements | company_id, to_shelf_id | shelves | company_id, id | RESTRICT |
| stock_movements | company_id, from_shelf_id | shelves | company_id, id | RESTRICT |
| stock_movements | company_id, part_id | parts | company_id, id | RESTRICT |
| stock_movements | company_id | companies | id | RESTRICT |
| subscriptions | activated_by | users | id | RESTRICT |
| subscriptions | plan_id | plans | id | RESTRICT |
| subscriptions | company_id | companies | id | RESTRICT |
| supplier_parts | company_id, part_id | parts | company_id, id | RESTRICT |
| supplier_parts | company_id, supplier_id | suppliers | company_id, id | RESTRICT |
| supplier_parts | company_id | companies | id | RESTRICT |
| suppliers | company_id | companies | id | RESTRICT |
| user_permissions | company_id, assigned_by | users | company_id, id | RESTRICT |
| user_permissions | company_id, user_id | users | company_id, id | RESTRICT |
| user_permissions | company_id | companies | id | RESTRICT |
| users | company_id | companies | id | RESTRICT |
| warehouse_floors | company_id, warehouse_id | warehouses | company_id, id | RESTRICT |
| warehouse_floors | company_id | companies | id | RESTRICT |
| warehouse_users | company_id, assigned_by | users | company_id, id | RESTRICT |
| warehouse_users | company_id, warehouse_id | warehouses | company_id, id | RESTRICT |
| warehouse_users | company_id, user_id | users | company_id, id | RESTRICT |
| warehouse_users | company_id | companies | id | RESTRICT |
| warehouses | company_id | companies | id | RESTRICT |
