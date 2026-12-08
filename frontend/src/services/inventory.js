import api from './api'
import { list, read, segment } from './operations'

const root = '/inventory'
const ledger = root + '/movements'
export const balanceFilters = ['warehouse_id', 'shelf_id', 'part_id', 'include_zero']

function post(path, command) {
  return api.post('/api/company' + root + path, command.payload, {
    headers: { 'Idempotency-Key': command.key },
  }).then(response => ({ movement: response.data.data, replay: response.status === 200 }))
}

export const inventory = {
  list: (query, signal) => list(root, query, signal),
  summary: (query, signal) => api.get('/api/company' + root + '/summary', {
    params: new URLSearchParams(query), signal,
  }).then(response => response.data.data),
  get: (id, signal) => read(root + '/' + segment(id), signal),
  movements: (query, signal) => list(ledger, query, signal),
  movement: (id, signal) => read(ledger + '/' + segment(id), signal),
  opening: command => post('/opening-stock', command),
  receipt: command => post('/receipts', command),
  issue: command => post('/issues', command),
  transfer: command => post('/transfers', command),
  adjustment: command => post('/adjustments', command),
}
