import { MAX_QUANTITY, reasons } from './stockOptions'

const isId = value => Number.isSafeInteger(value) && value > 0
const uuid = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/

function recoverablePayload(operation, payload) {
  if (!payload || !isId(payload.part_id) || !isId(payload.quantity) || payload.quantity > MAX_QUANTITY) return false
  const fields = ['part_id', 'quantity']
  if (operation === 'transfer') {
    if (!isId(payload.from_shelf_id) || !isId(payload.to_shelf_id) || payload.from_shelf_id === payload.to_shelf_id) return false
    fields.push('from_shelf_id', 'to_shelf_id')
  } else {
    if (!isId(payload.shelf_id)) return false
    fields.push('shelf_id')
  }
  if (operation === 'issue') {
    if (!Object.hasOwn(reasons, payload.issue_reason) || payload.issue_reason === 'other') return false
    fields.push('issue_reason')
  } else if (!['opening', 'transfer'].includes(operation)) {
    return false
  }
  return Object.keys(payload).length === fields.length && fields.every(field => Object.hasOwn(payload, field))
}

export function stockStorageKey(user, operation) {
  return user?.id && user?.company_id ? `stockmind.stock.v1.${user.company_id}.${user.id}.${operation}` : null
}

export function readPendingStock(storageKey, operation) {
  if (!storageKey) return null
  try {
    const saved = JSON.parse(sessionStorage.getItem(storageKey))
    if (typeof saved?.key !== 'string' || !uuid.test(saved.key) || !recoverablePayload(operation, saved.payload)) return null
    const warehouseIds = Array.isArray(saved.warehouseIds) && saved.warehouseIds.every(id => typeof id === 'string' && /^[1-9]\d*$/.test(id))
      ? saved.warehouseIds : []
    return { key: saved.key, payload: Object.freeze(saved.payload), warehouseIds, uncertain: true, retained: true, restored: true }
  } catch {
    return null
  }
}

export function retainPendingStock(storageKey, operation, { key, payload, warehouseIds }) {
  if (!storageKey || !recoverablePayload(operation, payload)) return false
  try {
    sessionStorage.setItem(storageKey, JSON.stringify({ key, payload, warehouseIds }))
    return true
  } catch {
    return false
  }
}

export function clearPendingStock(storageKey, key) {
  if (!storageKey) return
  try {
    if (JSON.parse(sessionStorage.getItem(storageKey))?.key === key) sessionStorage.removeItem(storageKey)
  } catch {
    // A blocked storage API cannot be used to recover commands.
  }
}
