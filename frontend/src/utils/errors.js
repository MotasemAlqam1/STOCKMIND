const conflicts = {
  inventory_insufficient_stock: 'The source location has insufficient stock.',
  inventory_quantity_limit_exceeded: 'The destination quantity would exceed the stock limit.',
  inventory_opening_not_allowed: 'Opening stock is unavailable for this part and location.',
  inventory_part_inactive: 'An active part in an active category is required.',
  inventory_idempotency_conflict: 'This request key belongs to a different command. Check movement history.',
  company_transition_invalid: 'The company cannot make this status transition.',
  company_inactive: 'An active company is required.',
  subscription_pending_exists: 'The company already has a pending subscription.',
  subscription_activation_invalid: 'Only an unactivated manual subscription can be activated.',
  subscription_overlap: 'The company already has a current or scheduled active subscription.',
  subscription_snapshot_invalid: 'The subscription pricing snapshot requires review.',
  subscription_payment_conflict: 'Existing payment records require financial review.',
  subscription_cancellation_invalid: 'The subscription cannot be cancelled.',
  subscription_renewal_invalid: 'Only an expired subscription can be renewed.',
  employee_limit_reached: 'The purchased employee limit has been reached.',
  employee_limit_unavailable: 'The purchased employee limit requires review.',
  employee_inactive: 'Activate this employee before attempting this action.',
  warehouse_inactive: 'New assignments require an active warehouse.',
  warehouse_limit_reached: 'The purchased warehouse limit has been reached.',
  warehouse_limit_unavailable: 'The purchased warehouse capacity requires review.',
  part_limit_reached: 'The purchased part limit has been reached.',
  part_limit_unavailable: 'The purchased part capacity requires review.',
  floor_inactive: 'Activate the floor before continuing.',
  category_inactive: 'An active category is required.',
  supplier_inactive: 'An active supplier is required.',
  part_inactive: 'An active part in an active category is required.',
  location_has_active_children: 'Deactivate the active shelves and floors before deactivating this location.',
  location_has_stock: 'Positive stock blocks deactivation of this location.',
  location_has_open_purchase_orders: 'Open purchase orders block deactivation of this warehouse.',
  location_has_draft_shipments: 'Draft shipments or their allocations block deactivation of this location.',
  category_has_active_parts: 'Active parts still reference this category.',
  part_has_stock: 'Positive stock blocks deactivation of this part.',
  part_has_open_purchase_orders: 'Open purchase orders block deactivation of this part.',
  part_has_draft_shipments: 'Draft shipments block deactivation of this part.',
  supplier_has_open_purchase_orders: 'Open purchase orders block deactivation of this supplier.',
  supplier_has_draft_shipments: 'Draft shipments block deactivation of this supplier.',
  warehouse_code_taken: 'This warehouse code is already in use.',
  floor_number_taken: 'This floor number is already in use in the warehouse.',
  shelf_code_taken: 'This shelf code is already in use on the floor.',
  category_name_taken: 'This category name is already in use.',
  part_barcode_taken: 'This barcode is already in use.',
  supplier_code_taken: 'This supplier code is already in use.',
  supplier_part_exists: 'This supplier already has a relationship with the selected part.',
  part_sku_generation_conflict: 'A unique SKU could not be generated. Submit again to try a new SKU.',
}

export function normalizeError(error) {
  if (error?.localMessage) return { message: error.localMessage, fields: {} }
  const status = error?.response?.status
  const body = error?.response?.data
  const inactiveLocation = body?.code === 'warehouse_inactive' && error.config?.url?.startsWith('/api/company/warehouses/')
  const retry = error?.response?.headers?.['retry-after']
  const seconds = /^\d+$/.test(retry ?? '') ? Number(retry) : Math.ceil((Date.parse(retry) - Date.now()) / 1000)
  const messages = {
    401: 'Your session has ended. Sign in again.',
    403: {
      password_change_required: 'Change your temporary password to continue.',
      company_inactive: 'An active company is required.',
      subscription_inactive: 'A valid active subscription is required.',
    }[body?.code] ?? 'You do not have access to this action.',
    404: 'The requested record was not found.',
    409: inactiveLocation ? 'An active warehouse is required.' : conflicts[body?.code] ?? 'The record has changed. Review it before trying again.',
    419: 'The security token expired. Review your session and submit the action again.',
    422: 'Check the highlighted fields.',
    429: 'Too many requests. Try again shortly.',
  }
  return {
    status, code: body?.code, message: messages[status] ?? (status ? 'The server could not complete the request.' : 'The server could not be reached.'),
    fields: status === 422 ? body?.errors ?? {} : {},
    retryAt: status === 429 && seconds > 0 ? Date.now() + seconds * 1000 : null,
  }
}
