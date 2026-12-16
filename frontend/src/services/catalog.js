import api from './api'
import { create, list, read, segment, update } from './operations'

const category = id => `/categories/${segment(id)}`
const part = id => `/parts/${segment(id)}`
const partImage = id => '/api/company' + part(id) + '/image'
const supplier = id => `/suppliers/${segment(id)}`
const termList = id => `${supplier(id)}/parts`
const term = (id, partId) => `${termList(id)}/${segment(partId)}`

export const categories = {
  list: (query, signal) => list('/categories', query, signal),
  create: payload => create('/categories', payload),
  get: (id, signal) => read(category(id), signal),
  update: (id, payload) => update(category(id), payload),
  activate: id => update(`${category(id)}/activate`),
  deactivate: id => update(`${category(id)}/deactivate`),
}

export const parts = {
  list: (query, signal) => list('/parts', query, signal),
  create: payload => create('/parts', payload),
  get: (id, signal) => read(part(id), signal),
  update: (id, payload) => update(part(id), payload),
  imageSource: record => {
    const path = record?.image_url
    if (!path) return null
    const endpoint = partImage(record.id)
    return path.startsWith(endpoint + '?v=') ? api.getUri({ url: path }) : null
  },
  uploadImage: (id, file) => {
    const body = new FormData()
    body.append('image', file)
    return api.post(partImage(id), body).then(response => response.data.data)
  },
  removeImage: id => api.delete(partImage(id)).then(response => response.data.data),
  activate: id => update(`${part(id)}/activate`),
  deactivate: id => update(`${part(id)}/deactivate`),
  suppliers: (id, query, signal) => list(`${part(id)}/suppliers`, query, signal),
}

export const suppliers = {
  list: (query, signal) => list('/suppliers', query, signal),
  create: payload => create('/suppliers', payload),
  get: (id, signal) => read(supplier(id), signal),
  update: (id, payload) => update(supplier(id), payload),
  activate: id => update(`${supplier(id)}/activate`),
  deactivate: id => update(`${supplier(id)}/deactivate`),
}

export const supplierParts = {
  list: (id, query, signal) => list(termList(id), query, signal),
  create: (id, payload) => create(termList(id), payload),
  get: (id, partId, signal) => read(term(id, partId), signal),
  update: (id, partId, payload) => update(term(id, partId), payload),
  activate: (id, partId) => update(`${term(id, partId)}/activate`),
  deactivate: (id, partId) => update(`${term(id, partId)}/deactivate`),
}
