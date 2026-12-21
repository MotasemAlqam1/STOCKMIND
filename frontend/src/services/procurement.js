import api from './api'
import { create, list, read, segment, update } from './operations'

const orders = '/purchase-orders'
const shipments = '/shipments'
const order = id => orders + '/' + segment(id)
const shipment = id => shipments + '/' + segment(id)
const worksheet = (id, step, payload) => api.put('/api/company' + shipment(id) + '/' + step, payload)

function paginated(path, query, signal) {
  const params = new URLSearchParams(query)
  if (!params.has('per_page')) params.set('per_page', '15')
  return list(path, params, signal)
}

export const purchaseOrders = {
  list: (query, signal) => paginated(orders, query, signal),
  get: (id, signal) => read(order(id), signal),
  create: payload => create(orders, payload),
  update: (id, payload) => update(order(id), payload),
  transition: (id, step, payload) => create(order(id) + '/' + step, payload),
}

export const incomingShipments = {
  list: (query, signal) => paginated(shipments, query, signal),
  options: (query, signal) => list(shipments + '/order-options', query, signal),
  get: (id, signal) => read(shipment(id), signal),
  worksheet: (id, signal) => read(shipment(id) + '/worksheet', signal),
  create: payload => create(shipments, payload),
  update: (id, payload) => update(shipment(id), payload),
  inspect: (id, payload) => worksheet(id, 'inspection', payload).then(response => response.data.data),
  allocate: (id, payload) => worksheet(id, 'allocations', payload).then(response => response.data.data),
  confirm: (id, payload) => worksheet(id, 'confirmation', payload).then(response => response.data),
  cancel: (id, payload) => create(shipment(id) + '/cancel', payload),
}
