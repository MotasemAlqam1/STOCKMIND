import api from './api'

const base = '/api/platform'
const list = (path, query, signal) => api.get(base + path, {
  params: new URLSearchParams(query), signal,
}).then(res => res.data)
const get = (path, id, signal, params) => api.get(base + path + '/' + encodeURIComponent(id), { signal, params }).then(res => res.data)

export const dashboard = { get: (query, signal) => list('/dashboard', query, signal).then(result => result.data) }

export const companies = {
  list: (query, signal) => list('/companies', query, signal),
  get: (key, signal) => {
    const [id, page] = key.split('/')
    return get('/companies', id, signal, page ? { administrators_page: page } : undefined)
  },
  transition: (id, action, payload = {}) => api.patch(base + '/companies/' + id + '/' + action, payload),
}

export const users = {
  list: (query, signal) => list('/users', query, signal),
  get: (id, signal) => get('/users', id, signal),
  setActive: (id, active) => api.patch(base + '/users/' + id + '/' + (active ? 'activate' : 'deactivate'), {}),
}

export const plans = {
  list: (query, signal) => list('/plans', query, signal),
  get: (id, signal) => get('/plans', id, signal),
  create: payload => api.post(base + '/plans', payload).then(res => res.data.data),
  update: (id, payload) => api.put(base + '/plans/' + id, payload).then(res => res.data.data),
  setActive: (id, active) => api.patch(base + '/plans/' + id + '/' + (active ? 'activate' : 'deactivate'), {}),
}

export const subscriptions = {
  list: (query, signal) => list('/subscriptions', query, signal),
  get: (id, signal) => get('/subscriptions', id, signal),
  create: payload => api.post(base + '/subscriptions', payload).then(res => res.data.data),
  activate: id => api.post(base + '/subscriptions/' + id + '/activate', { payment_confirmed: true }),
  cancel: id => api.post(base + '/subscriptions/' + id + '/cancel', {}),
  renew: (id, payload) => api.post(base + '/subscriptions/' + id + '/renew', payload).then(res => res.data.data),
}

export const payments = {
  list: (query, signal) => list('/payments', query, signal),
  get: (id, signal) => get('/payments', id, signal),
}

export const notifications = {
  list: (query, signal) => list('/notifications', query, signal),
  count: (_, signal) => api.get(base + '/notifications/unread-count', { signal }).then(res => res.data.data.count),
  read: id => api.patch(base + '/notifications/' + id + '/read', {}),
  readAll: () => api.patch(base + '/notifications/read-all', {}),
}

export const profile = {
  get: (_, signal) => api.get(base + '/profile', { signal }).then(res => res.data.data),
  update: payload => api.patch(base + '/profile', payload).then(res => res.data.data),
  changePassword: payload => api.patch(base + '/profile/password', payload),
}
