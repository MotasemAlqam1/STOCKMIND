export const tenantRoles = ['company_admin', 'warehouse_manager', 'warehouse_employee', 'purchasing_officer']

const featureForPermission = {
  'company.forecasting.view': 'has_forecasting',
  'company.ai.use': 'has_ai_chatbot',
}

// Release eligibility is separate from the effective permissions supplied by Laravel.
const areas = {
  dashboard: { permissions: ['company.dashboard.view'], employeeReady: true, operational: true },
  access: { permissions: [], employeeReady: true, operational: true },
  inventory: { managerReady: true, warehouseEmployeeReady: true, purchasingReady: true, permissions: ['company.inventory.view'], operational: true },
  warehouses: { managerReady: true, warehouseEmployeeReady: true, purchasingReady: true, permissions: ['company.warehouses.view'], operational: true },
  parts: { managerReady: true, warehouseEmployeeReady: true, purchasingReady: true, permissions: ['company.parts.view'], operational: true },
  categories: { managerReady: true, warehouseEmployeeReady: true, purchasingReady: true, permissions: ['company.categories.view'], operational: true },
  'purchase-orders': { managerReady: true, purchasingReady: true, permissions: ['company.purchase_orders.view'], operational: true },
  shipments: { managerReady: true, warehouseEmployeeReady: true, purchasingReady: true, permissions: ['company.shipments.view'], operational: true },
  suppliers: { purchasingReady: true, permissions: ['company.suppliers.view'], operational: true },
  intelligence: { managerReady: true, warehouseEmployeeReady: true, purchasingReady: true, permissions: ['company.inventory.view'], operational: true },
  ai: { managerReady: true, permissions: ['company.ai.use'], operational: true },
  employees: { permissions: ['company.employees.view'], operational: true },
  settings: { permissions: ['company.settings.manage'], operational: true },
  subscription: { permissions: ['company.subscription.view'] },
  payments: { permissions: ['company.subscription.view'] },
  notifications: { permissions: ['company.notifications.view'], employeeReady: true },
  profile: { permissions: [] },
}

export function hasPermissions(access, ...permissions) {
  return Array.isArray(access?.permissions) && permissions.every(permission => access.permissions.includes(permission))
}

export function hasEntitlement(access, feature) {
  return access?.operations_allowed === true && access.entitlements?.[feature] === true
}

export function canOperate(access, ...permissions) {
  return access?.operations_allowed === true && access.must_change_password === false
    && hasPermissions(access, ...permissions)
    && permissions.every(permission => !featureForPermission[permission] || hasEntitlement(access, featureForPermission[permission]))
}

export function canAccessWarehouse(access, id) {
  return canOperate(access, 'company.warehouses.view')
    && Array.isArray(access.warehouses) && access.warehouses.some(warehouse => warehouse.id === String(id))
}

export function canVisitCompanyArea(access, area) {
  if (!Object.hasOwn(areas, area) || !tenantRoles.includes(access?.role) || access.must_change_password !== false) return false
  const rule = areas[area]
  const administrator = access.role === 'company_admin'
  const manager = access.role === 'warehouse_manager' && rule.managerReady === true
  const warehouseEmployee = access.role === 'warehouse_employee' && rule.warehouseEmployeeReady === true
  const purchasing = access.role === 'purchasing_officer' && rule.purchasingReady === true
  if ((manager || warehouseEmployee || purchasing) && area === 'intelligence') {
    return ['overview', 'demand', 'forecast', 'recommendations', 'settings'].some(view => canViewIntelligence(access, view))
  }
  if (manager && area === 'ai') return canOperate(access, 'company.ai.use')
  return (administrator || rule.employeeReady === true || manager || warehouseEmployee || purchasing)
    && (!(rule.operational || !administrator) || access.operations_allowed === true)
    && hasPermissions(access, ...rule.permissions)
}

const stockPermissions = {
  opening: 'company.inventory.adjust',
  receipt: 'company.inventory.receive',
  issue: 'company.inventory.issue',
  transfer: 'company.inventory.transfer',
  adjustment: 'company.inventory.adjust',
}

export function canOpenStockForm(access, operation) {
  return Object.hasOwn(stockPermissions, operation) && canOperate(access, 'company.inventory.view',
    'company.warehouses.view', 'company.parts.view', stockPermissions[operation])
    && (access.role === 'company_admin' || Boolean(access.warehouses?.length))
}

export function canReceiveShipment(access, step) {
  return canOperate(access, 'company.shipments.view', 'company.shipments.receive')
    && access.warehouses?.length !== 0
    && (step !== 'allocations' || canOperate(access, 'company.warehouses.view'))
}

export function canOpenPurchaseOrderForm(access, editing = false) {
  return canVisitCompanyArea(access, 'purchase-orders')
    && canOperate(access, 'company.warehouses.view', 'company.suppliers.view', 'company.parts.view',
      editing ? 'company.purchase_orders.manage' : 'company.purchase_orders.create')
    && (access.role === 'company_admin' || Boolean(access.warehouses?.length))
}

export function purchaseOrderTransitions(access, order, userId) {
  if (!canOperate(access, 'company.purchase_orders.view') || !order
    || !['company_admin', 'purchasing_officer'].includes(access.role)) return []
  const actions = {
    draft: ['submit', 'cancel'], pending_approval: ['approve', 'reject', 'cancel'],
    approved: ['mark-ordered', 'cancel'], ordered: ['cancel'], partially_received: ['cancel'],
  }
  return (Object.hasOwn(actions, order.status) ? actions[order.status] : []).filter(action => {
    const administrator = access.role === 'company_admin'
    if (action === 'submit') {
      return (administrator || order.created_by === String(userId)) && canOperate(access, 'company.purchase_orders.create')
    }
    if (action === 'approve' || action === 'reject') {
      return administrator && canOperate(access, 'company.purchase_orders.approve')
    }
    return canOperate(access, 'company.purchase_orders.manage')
  })
}

export function canUsePurchaseRecommendation(access, warehouse) {
  return canViewIntelligence(access, 'recommendations') && canOpenPurchaseOrderForm(access) && canAccessWarehouse(access, warehouse)
}

export function canViewIntelligence(access, view) {
  if (!canOperate(access, 'company.inventory.view', 'company.warehouses.view')) return false
  switch (view) {
    case 'overview': return canOperate(access, 'company.reports.view')
    case 'demand': return canOperate(access, 'company.parts.view', 'company.reports.view')
    case 'forecast':
    case 'settings': return canOperate(access, 'company.parts.view', 'company.forecasting.view')
    case 'recommendations': return canOperate(access, 'company.parts.view', 'company.forecasting.view',
      'company.suppliers.view', 'company.purchase_orders.view')
    default: return false
  }
}

const assistantPermissions = {
  stock_on_hand: ['company.inventory.view', 'company.parts.view'],
  purchase_order_status: ['company.purchase_orders.view'],
  demand_history: ['company.inventory.view', 'company.parts.view', 'company.reports.view'],
  forecast: ['company.inventory.view', 'company.parts.view', 'company.forecasting.view'],
  purchase_recommendation: ['company.inventory.view', 'company.parts.view', 'company.forecasting.view',
    'company.purchase_orders.view', 'company.suppliers.view'],
}

export function canAskAssistant(access, intent) {
  return Object.hasOwn(assistantPermissions, intent)
    && canOperate(access, 'company.ai.use', 'company.warehouses.view', ...assistantPermissions[intent])
    && (['stock_on_hand', 'purchase_order_status'].includes(intent) || hasEntitlement(access, 'has_forecasting'))
}

export function companyDestination(access) {
  if (access?.must_change_password === true) return '/change-password'
  if (!access || !access.operations_allowed) return '/account-status'
  for (const area of ['dashboard', 'inventory', 'warehouses', 'parts', 'categories', 'purchase-orders', 'shipments', 'suppliers', 'intelligence', 'ai', 'notifications']) {
    if (canVisitCompanyArea(access, area)) return '/company/' + area
  }
  return '/company/access'
}

export function validWorkspaceAccess(access, user) {
  return access && access.user_id === String(user.id) && access.company_id === String(user.company_id)
    && tenantRoles.includes(access.role) && typeof access.operations_allowed === 'boolean'
    && typeof access.must_change_password === 'boolean'
    && typeof access.company_status === 'string' && typeof access.subscription_state === 'string'
    && Array.isArray(access.permissions) && access.permissions.every(permission => typeof permission === 'string')
    && typeof access.entitlements?.has_forecasting === 'boolean' && typeof access.entitlements?.has_ai_chatbot === 'boolean'
    && (access.warehouses === null || Array.isArray(access.warehouses)
      && access.warehouses.every(row => typeof row?.id === 'string' && typeof row.name === 'string' && typeof row.code === 'string'))
}
