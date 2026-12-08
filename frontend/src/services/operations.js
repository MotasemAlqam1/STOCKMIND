import api from './api'

const base = '/api/company'

export const segment = value => encodeURIComponent(value)

export function list(path, query, signal) {
  return api.get(base + path, { params: new URLSearchParams(query), signal }).then(response => response.data)
}

export function read(path, signal) {
  return api.get(base + path, { signal }).then(response => response.data.data)
}

export function create(path, payload) {
  return api.post(base + path, payload).then(response => response.data.data)
}

export function update(path, payload = {}) {
  return api.patch(base + path, payload).then(response => response.data.data)
}
