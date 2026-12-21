import test from 'node:test'
import assert from 'node:assert/strict'
import { canAccessWarehouse, canAskAssistant, canOpenPurchaseOrderForm, canOpenStockForm, canReceiveShipment, canUsePurchaseRecommendation, canViewIntelligence, canOperate, canVisitCompanyArea, companyDestination, hasEntitlement, hasPermissions, purchaseOrderTransitions, validWorkspaceAccess } from '../src/context/workspaceAccess.mjs'

const identity = { id: 1, company_id: 2 }
const base = {
  user_id: '1', company_id: '2', role: 'warehouse_manager', operations_allowed: true,
  must_change_password: false, company_status: 'active', subscription_state: 'active',
  permissions: ['company.dashboard.view', 'company.warehouses.view', 'company.inventory.view', 'company.notifications.view'],
  entitlements: { has_forecasting: false, has_ai_chatbot: true }, warehouses: [{ id: '3', name: 'A', code: 'A' }],
}

test('workspace access validates the current identity and strict response types', () => {
  assert.ok(validWorkspaceAccess(base, identity))
  assert.ok(!validWorkspaceAccess({ ...base, user_id: '9' }, identity))
  assert.ok(!validWorkspaceAccess({ ...base, role: 'super_admin' }, identity))
  assert.ok(!validWorkspaceAccess({ ...base, operations_allowed: 'true' }, identity))
  assert.ok(!validWorkspaceAccess({ ...base, entitlements: {} }, identity))
  assert.ok(!validWorkspaceAccess({ ...base, warehouses: [{ id: 3 }] }, identity))
  assert.ok(!hasPermissions(null, 'company.dashboard.view'))
})

test('effective permissions and strict plan flags are independent of role names', () => {
  const granted = { ...base, permissions: [...base.permissions, 'company.ai.use', 'company.forecasting.view'] }
  assert.equal(canOperate(base, 'company.ai.use'), false)
  assert.equal(canOperate(granted, 'company.ai.use'), true)
  assert.equal(hasEntitlement(granted, 'has_ai_chatbot'), true)
  assert.equal(hasPermissions(granted, 'company.forecasting.view'), true)
  assert.equal(canOperate(granted, 'company.forecasting.view'), false)
  assert.equal(canOperate({ ...granted, entitlements: { has_forecasting: 'true' } }, 'company.forecasting.view'), false)
  assert.equal(canOperate({ ...granted, operations_allowed: false }, 'company.ai.use'), false)
})

const purchasing = {
  ...base, role: 'purchasing_officer', entitlements: { ...base.entitlements, has_forecasting: true },
  permissions: [...base.permissions, 'company.categories.view', 'company.parts.view', 'company.suppliers.view',
    'company.suppliers.manage', 'company.purchase_orders.view', 'company.purchase_orders.create', 'company.shipments.view', 'company.forecasting.view'],
}
const without = (access, key) => ({ ...access, permissions: access.permissions.filter(permission => permission !== key) })

test('Purchasing Officer loads only released operational areas and uses a permitted fallback', () => {
  assert.equal(companyDestination(purchasing), '/company/dashboard')
  for (const area of ['inventory', 'warehouses', 'categories', 'parts', 'suppliers', 'purchase-orders', 'shipments', 'intelligence', 'notifications']) {
    assert.equal(canVisitCompanyArea(purchasing, area), true, area)
  }
  for (const area of ['employees', 'settings', 'subscription', 'payments', 'profile', 'ai']) {
    assert.equal(canVisitCompanyArea(purchasing, area), false, area)
  }
  for (const action of ['opening', 'receipt', 'issue', 'transfer', 'adjustment']) assert.equal(canOpenStockForm(purchasing, action), false)
  assert.equal(canReceiveShipment(purchasing, 'inspection'), false)
  assert.equal(canVisitCompanyArea(without(purchasing, 'company.categories.view'), 'parts'), true)
  assert.equal(canVisitCompanyArea(without(purchasing, 'company.suppliers.view'), 'suppliers'), false)
  assert.equal(companyDestination(without(purchasing, 'company.dashboard.view')), '/company/inventory')
  assert.equal(companyDestination({ ...purchasing, permissions: [] }), '/company/access')
})

test('purchase order entry and transitions respect scope, ownership, state and optional grants', () => {
  const draft = { status: 'draft', created_by: '1' }
  const approved = { ...draft, status: 'approved' }
  const granted = { ...purchasing, permissions: [...purchasing.permissions, 'company.purchase_orders.manage'] }
  assert.equal(canOpenPurchaseOrderForm(purchasing), true)
  assert.equal(canOpenPurchaseOrderForm(purchasing, true), false)
  assert.equal(canOpenPurchaseOrderForm(granted, true), true)
  assert.equal(canOpenPurchaseOrderForm({ ...purchasing, warehouses: [] }), false)
  for (const key of ['company.warehouses.view', 'company.parts.view', 'company.suppliers.view', 'company.purchase_orders.view', 'company.purchase_orders.create']) {
    assert.equal(canOpenPurchaseOrderForm(without(purchasing, key)), false, key)
  }
  assert.deepEqual(purchaseOrderTransitions(purchasing, draft, 1), ['submit'])
  assert.deepEqual(purchaseOrderTransitions(purchasing, draft, 2), [])
  assert.deepEqual(purchaseOrderTransitions(granted, draft, 2), ['cancel'])
  assert.deepEqual(purchaseOrderTransitions(granted, approved, 1), ['mark-ordered', 'cancel'])
  assert.deepEqual(purchaseOrderTransitions(without(granted, 'company.purchase_orders.manage'), approved, 1), [])
  assert.deepEqual(purchaseOrderTransitions(without(purchasing, 'company.purchase_orders.create'), draft, 1), [])
  assert.deepEqual(purchaseOrderTransitions(granted, { ...draft, status: 'received' }, 1), [])
  const pending = { ...draft, status: 'pending_approval' }
  const withApproval = { ...purchasing, permissions: [...purchasing.permissions, 'company.purchase_orders.approve'] }
  assert.deepEqual(purchaseOrderTransitions(withApproval, pending, 1), [])
  assert.deepEqual(purchaseOrderTransitions({ ...withApproval, role: 'company_admin' }, pending, 1), ['approve', 'reject'])
})

test('recommendation handoff and reports enforce distinct permission, scope and entitlement dependencies', () => {
  assert.equal(canViewIntelligence(purchasing, 'forecast'), true)
  assert.equal(canViewIntelligence(purchasing, 'settings'), true)
  assert.equal(canUsePurchaseRecommendation(purchasing, '3'), true)
  assert.equal(canUsePurchaseRecommendation(purchasing, '4'), false)
  assert.equal(canUsePurchaseRecommendation(without(purchasing, 'company.purchase_orders.create'), '3'), false)
  for (const key of ['company.inventory.view', 'company.forecasting.view', 'company.purchase_orders.view', 'company.suppliers.view',
    'company.warehouses.view', 'company.parts.view']) {
    assert.equal(canViewIntelligence(without(purchasing, key), 'recommendations'), false, key)
  }
  assert.equal(canViewIntelligence(purchasing, 'demand'), false)
  const reports = { ...purchasing, entitlements: { ...purchasing.entitlements, has_forecasting: false },
    permissions: [...purchasing.permissions, 'company.reports.view'] }
  assert.equal(canViewIntelligence(reports, 'forecast'), false)
  assert.equal(canViewIntelligence(reports, 'recommendations'), false)
  assert.equal(canUsePurchaseRecommendation(reports, '3'), false)
  assert.equal(canViewIntelligence(reports, 'demand'), true)
  assert.equal(canViewIntelligence(without(reports, 'company.reports.view'), 'demand'), false)
})

test('Warehouse Manager areas require each effective permission and never admit billing or suppliers', () => {
  const access = { ...base, permissions: [...base.permissions, 'company.parts.view', 'company.purchase_orders.view',
    'company.shipments.view', 'company.reports.view', 'company.suppliers.view'] }
  for (const area of ['warehouses', 'inventory', 'parts', 'purchase-orders', 'shipments', 'intelligence']) {
    assert.equal(canVisitCompanyArea(access, area), true, area)
  }
  for (const area of ['categories', 'suppliers', 'payments', 'employees', 'ai']) {
    assert.equal(canVisitCompanyArea(access, area), false, area)
  }
})

test('stock forms and shipment worksheets enforce loader dependencies and assigned scope', () => {
  const access = { ...base, permissions: [...base.permissions, 'company.inventory.transfer', 'company.parts.view',
    'company.shipments.view', 'company.shipments.receive', 'company.purchase_orders.view'] }
  assert.equal(canOpenStockForm(access, 'transfer'), true)
  assert.equal(canOpenStockForm(access, 'opening'), false)
  assert.equal(canOpenStockForm({ ...access, warehouses: [] }, 'transfer'), false)
  assert.equal(canReceiveShipment(access, 'inspection'), true)
  assert.equal(canReceiveShipment(access, 'allocations'), true)
  const revoked = { ...access, permissions: access.permissions.filter(key => key !== 'company.purchase_orders.view') }
  assert.equal(canReceiveShipment(revoked), true)
  assert.equal(canReceiveShipment(revoked, 'inspection'), true)
})

test('analytical panels and assistant topics enforce independent read keys and plan grants', () => {
  const access = { ...base, permissions: [...base.permissions, 'company.parts.view', 'company.reports.view',
    'company.ai.use', 'company.forecasting.view'] }
  assert.equal(canViewIntelligence(access, 'overview'), true)
  assert.equal(canViewIntelligence(access, 'forecast'), false)
  assert.equal(canAskAssistant(access, 'stock_on_hand'), true)
  assert.equal(canAskAssistant(access, 'demand_history'), false)
  const entitled = { ...access, entitlements: { ...access.entitlements, has_forecasting: true } }
  assert.equal(canViewIntelligence(entitled, 'settings'), true)
  assert.equal(canAskAssistant(entitled, 'demand_history'), true)
  assert.equal(canViewIntelligence(entitled, 'recommendations'), false)
  assert.equal(canAskAssistant(entitled, 'purchase_recommendation'), false)
})

test('revocations use an authorized fallback and restrictions deny operational access', () => {
  const revoked = { ...base, permissions: ['company.notifications.view'] }
  assert.equal(companyDestination(revoked), '/company/notifications')
  assert.equal(canVisitCompanyArea(revoked, 'dashboard'), false)
  assert.equal(companyDestination({ ...revoked, permissions: [] }), '/company/access')
  const suspended = { ...base, operations_allowed: false }
  assert.equal(companyDestination(suspended), '/account-status')
  assert.equal(canVisitCompanyArea(suspended, 'notifications'), false)
  assert.equal(canVisitCompanyArea({ ...base, must_change_password: true }, 'dashboard'), false)
  assert.equal(companyDestination({ ...base, must_change_password: true }), '/change-password')
  const admin = { ...suspended, role: 'company_admin', permissions: [...base.permissions, 'company.subscription.view'] }
  assert.equal(canVisitCompanyArea(admin, 'subscription'), true)
  assert.equal(canVisitCompanyArea(admin, 'notifications'), true)
  assert.equal(canVisitCompanyArea(admin, 'dashboard'), false)
})

test('warehouse scopes honor removal, unknown scope, permissions and account status', () => {
  assert.equal(canAccessWarehouse(base, 3), true)
  assert.equal(canAccessWarehouse(base, '4'), false)
  assert.equal(canAccessWarehouse({ ...base, warehouses: [] }, 3), false)
  assert.equal(canAccessWarehouse({ ...base, warehouses: null }, 3), false)
  assert.equal(canAccessWarehouse({ ...base, permissions: [] }, 3), false)
  assert.equal(canAccessWarehouse({ ...base, operations_allowed: false }, 3), false)
})

test('Warehouse Employee routes and stock operations follow effective permissions and assignments', () => {
  const access = {
    ...base, role: 'warehouse_employee',
    permissions: [...base.permissions, 'company.categories.view', 'company.parts.view', 'company.inventory.receive',
      'company.inventory.issue', 'company.shipments.view', 'company.shipments.receive'],
  }
  for (const area of ['dashboard', 'warehouses', 'categories', 'parts', 'inventory', 'shipments', 'notifications']) {
    assert.equal(canVisitCompanyArea(access, area), true, area)
  }
  for (const area of ['purchase-orders', 'suppliers', 'employees', 'settings', 'subscription', 'payments', 'ai', 'intelligence']) {
    assert.equal(canVisitCompanyArea(access, area), false, area)
  }
  for (const action of ['opening', 'transfer', 'adjustment']) assert.equal(canOpenStockForm(access, action), false, action)
  assert.equal(canOpenStockForm(access, 'receipt'), true)
  assert.equal(canOpenStockForm(access, 'issue'), true)
  assert.equal(canReceiveShipment(access, 'inspection'), true)
  assert.equal(canReceiveShipment(access, 'allocations'), true)
  assert.equal(canOperate(access, 'company.shipments.confirm'), false)

  const without = key => ({ ...access, permissions: access.permissions.filter(permission => permission !== key) })
  assert.equal(canVisitCompanyArea(without('company.shipments.receive'), 'shipments'), true)
  assert.equal(canReceiveShipment(without('company.shipments.receive'), 'inspection'), false)
  assert.equal(canReceiveShipment(without('company.shipments.view'), 'inspection'), false)
  const noWarehouseRead = { ...without('company.warehouses.view'), warehouses: null }
  assert.equal(canReceiveShipment(noWarehouseRead, 'inspection'), true)
  assert.equal(canReceiveShipment(noWarehouseRead, 'allocations'), false)
  assert.equal(canOpenStockForm(without('company.inventory.receive'), 'receipt'), false)
  assert.equal(canOpenStockForm({ ...access, warehouses: [] }, 'issue'), false)
  assert.equal(canReceiveShipment({ ...access, warehouses: [] }, 'inspection'), false)
  assert.equal(companyDestination(without('company.dashboard.view')), '/company/inventory')
})

test('Warehouse Employee report grant enables only the existing authorized panels', () => {
  const access = { ...base, role: 'warehouse_employee', permissions: [...base.permissions, 'company.parts.view', 'company.reports.view'] }
  assert.equal(canVisitCompanyArea(access, 'intelligence'), true)
  assert.equal(canViewIntelligence(access, 'overview'), true)
  assert.equal(canViewIntelligence(access, 'demand'), true)
  for (const view of ['forecast', 'settings', 'recommendations']) assert.equal(canViewIntelligence(access, view), false, view)
  assert.equal(canVisitCompanyArea({ ...access, operations_allowed: false }, 'intelligence'), false)
  const revoked = { ...access, permissions: base.permissions }
  assert.equal(canVisitCompanyArea(revoked, 'intelligence'), false)
})
