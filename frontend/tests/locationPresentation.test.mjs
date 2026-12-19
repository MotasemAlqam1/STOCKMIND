import test from 'node:test'
import assert from 'node:assert/strict'
import { floorLabel, shelfLabel } from '../src/utils/locationPresentation.mjs'

test('identically named floors show distinct negative, zero and positive numbers in both languages', () => {
  for (const language of ['en', 'ar']) {
    const number = new Intl.NumberFormat(language).format
    const name = language === 'ar' ? 'طابق' : 'Floor'
    const floors = [-1, 0, 1].map((floor_number, index) => ({ id: index + 10, name, floor_number }))
    assert.deepEqual(floors.map(floor => floorLabel(floor, number)), floors.map(floor => `${name} (${number(floor.floor_number)})`))
    assert.equal(new Set(floors.map(floor => floorLabel(floor, number))).size, 3)
    assert.deepEqual(floors.map(floor => floor.id), [10, 11, 12])
  }
})

test('location labels show the floor number even when shelf codes and names match', () => {
  const number = new Intl.NumberFormat('en').format
  const shelf = { id: 5, warehouse: { name: 'Warehouse' }, floor: { name: 'Floor', floor_number: 0 }, code: 'A1' }
  assert.equal(shelfLabel(shelf, number), 'Warehouse / Floor (0) / A1')
  assert.equal(shelfLabel({ ...shelf, floor: { ...shelf.floor, floor_number: -1 } }, number), 'Warehouse / Floor (-1) / A1')
  assert.equal(floorLabel({ name: 'Legacy' }, number), 'Legacy')
  assert.equal(shelfLabel(null, number), '—')
})
