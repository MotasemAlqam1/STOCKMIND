import api from './api'
import { list, read, segment } from './operations'

export const intelligencePath = '/company/intelligence'
export const intelligenceAlertType = 'inventory_intelligence'
export const intelligenceId = value => typeof value === 'string' && /^[1-9]\d{0,18}$/.test(value)
  && BigInt(value) <= 9223372036854775807n ? value : ''

const warehouse = id => '/inventory-intelligence/warehouses/' + segment(id)
const pair = (warehouseId, partId) => warehouse(warehouseId) + '/parts/' + segment(partId)
const analysis = (kind, [warehouseId, partId, query], signal) => api.get('/api/company' + pair(warehouseId, partId) + '/' + kind, {
  params: new URLSearchParams(query), signal,
}).then(response => response.data.data)

export const intelligence = {
  overview: ([id, query], signal) => list(warehouse(id) + '/overview', query, signal),
  demand: (args, signal) => analysis('demand', args, signal),
  forecast: (args, signal) => analysis('forecast', args, signal),
  recommendations: (args, signal) => analysis('recommendations', args, signal),
  settings: ([warehouseId, partId], signal) => read(pair(warehouseId, partId) + '/settings', signal),
  replaceSettings: ([warehouseId, partId], payload) => api.put('/api/company' + pair(warehouseId, partId) + '/settings', payload, {
    headers: { 'Content-Type': 'application/json' },
  }).then(response => response.data.data),
}
