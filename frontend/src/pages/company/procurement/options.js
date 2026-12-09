export const orderBase = '/company/purchase-orders'
export const shipmentBase = '/company/shipments'
export const maxQuantity = 4294967295
export const numberFormat = /^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/
export const orderStates = ['draft', 'pending_approval', 'approved', 'ordered', 'partially_received', 'received', 'rejected', 'cancelled']
export const shipmentStates = ['draft', 'confirmed', 'cancelled']
export const validQuantity = (value, min = 1) => /^\d+$/.test(value) && Number(value) >= min && Number(value) <= maxQuantity
export const queryId = (key, id) => new URLSearchParams({ [key]: id }).toString()
