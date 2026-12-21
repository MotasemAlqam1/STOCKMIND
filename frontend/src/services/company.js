import api from './api'

const base = '/api/company'
const read = (path, signal) => api.get(base + path, { signal }).then(response => response.data.data)
const list = (path, query, signal) => api.get(base + path, {
  params: new URLSearchParams(query), signal,
}).then(response => response.data)
const patch = (path, payload) => api.patch(base + path, payload).then(response => response.data?.data)
const employeePath = id => '/employees/' + encodeURIComponent(id)

export const accountStatus = { get: (_, signal) => read('/account-status', signal) }
export const workspaceAccess = { get: (_, signal) => read('/workspace-access', signal) }
export const dashboard = { get: (_, signal) => read('/dashboard', signal) }

export const employees = {
  list: (query, signal) => list('/employees', query, signal),
  get: (id, signal) => read(employeePath(id), signal),
  create: payload => api.post(base + '/employees', payload).then(response => response.data.data),
  update: (id, payload) => patch(employeePath(id), payload),
  changeRole: (id, role) => patch(employeePath(id) + '/role', { role }),
  activate: id => patch(employeePath(id) + '/activate', {}),
  deactivate: id => patch(employeePath(id) + '/deactivate', {}),
  resetPassword: (id, payload) => patch(employeePath(id) + '/password', payload),
}

export const roles = { list: (_, signal) => read('/roles', signal) }
export const permissions = {
  list: (_, signal) => read('/permissions', signal),
  get: (id, signal) => read(employeePath(id) + '/permissions', signal),
  save: (id, overrides) => api.put(base + employeePath(id) + '/permissions', { overrides }).then(response => response.data.data),
  reset: (id, permission) => api.delete(base + employeePath(id) + '/permissions/' + encodeURIComponent(permission)),
}

export const warehouses = {
  options: (query, signal) => list('/warehouses/options', query, signal),
  get: (id, signal) => read(employeePath(id) + '/warehouses', signal),
  save: (id, warehouse_ids) => api.put(base + employeePath(id) + '/warehouses', { warehouse_ids }).then(response => response.data.data),
}

export const settings = {
  get: (_, signal) => read('/settings', signal),
  update: payload => patch('/settings', payload),
}

export const subscriptions = {
  current: async (_, signal) => ({ subscription: await read('/subscription', signal) }),
  list: (query, signal) => list('/subscriptions', query, signal),
  get: (id, signal) => read('/subscriptions/' + encodeURIComponent(id), signal),
  usage: (_, signal) => read('/plan-usage', signal),
}

export const payments = {
  list: (query, signal) => list('/payments', query, signal),
  get: (id, signal) => read('/payments/' + encodeURIComponent(id), signal),
}

export const notifications = {
  list: (query, signal) => list('/notifications', query, signal),
  count: (_, signal) => read('/notifications/unread-count', signal).then(data => data.count),
  read: id => patch('/notifications/' + encodeURIComponent(id) + '/read', {}),
  readAll: () => patch('/notifications/read-all', {}),
}

export const profile = {
  get: (_, signal) => read('/profile', signal),
  update: payload => patch('/profile', payload),
}
