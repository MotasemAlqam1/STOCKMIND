export const base = '/company/inventory'
export const operations = {
  opening: 'Opening stock',
  receipt: 'Stock receipt',
  issue: 'Stock issue',
  transfer: 'Stock transfer',
  adjustment: 'Stock adjustment',
}
export const movementTypes = {
  opening_balance: operations.opening, receipt: operations.receipt, issue: operations.issue,
  transfer: operations.transfer, adjustment_in: 'Adjustment in', adjustment_out: 'Adjustment out',
}
export const reasons = { demand: 'Demand', internal_use: 'Internal use', other: 'Other' }
export const MAX_QUANTITY = 4294967295
