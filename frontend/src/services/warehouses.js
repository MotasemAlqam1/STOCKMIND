import { create, list, read, segment, update } from './operations'

const root = '/warehouses'
const warehouse = id => `${root}/${segment(id)}`
const floorList = id => `${warehouse(id)}/floors`
const floor = (id, floorId) => `${floorList(id)}/${segment(floorId)}`
const shelfList = (id, floorId) => `${floor(id, floorId)}/shelves`
const shelf = (id, floorId, shelfId) => `${shelfList(id, floorId)}/${segment(shelfId)}`

export const warehouses = {
  list: (query, signal) => list(root, query, signal),
  create: payload => create(root, payload),
  get: (id, signal) => read(warehouse(id), signal),
  update: (id, payload) => update(warehouse(id), payload),
  activate: id => update(`${warehouse(id)}/activate`),
  deactivate: id => update(`${warehouse(id)}/deactivate`),
}

export const floors = {
  list: (id, query, signal) => list(floorList(id), query, signal),
  create: (id, payload) => create(floorList(id), payload),
  get: (id, floorId, signal) => read(floor(id, floorId), signal),
  update: (id, floorId, payload) => update(floor(id, floorId), payload),
  activate: (id, floorId) => update(`${floor(id, floorId)}/activate`),
  deactivate: (id, floorId) => update(`${floor(id, floorId)}/deactivate`),
}

export const shelves = {
  list: (id, floorId, query, signal) => list(shelfList(id, floorId), query, signal),
  create: (id, floorId, payload) => create(shelfList(id, floorId), payload),
  get: (id, floorId, shelfId, signal) => read(shelf(id, floorId, shelfId), signal),
  update: (id, floorId, shelfId, payload) => update(shelf(id, floorId, shelfId), payload),
  activate: (id, floorId, shelfId) => update(`${shelf(id, floorId, shelfId)}/activate`),
  deactivate: (id, floorId, shelfId) => update(`${shelf(id, floorId, shelfId)}/deactivate`),
}
