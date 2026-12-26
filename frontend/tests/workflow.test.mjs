import test from 'node:test'
import assert from 'node:assert/strict'
import { acceptedUnits, orderPreview, documentNumber, shipmentStage } from '../src/utils/workflow.mjs'

test('supplier order preview keeps integer thousandths and preserves historical currency', () => {
  const line = { part: 1, quantity: '60', cost: '12.50', currency: 'JOD', minimum: 5 }
  assert.equal(orderPreview([line]).total, '750.000')
  assert.equal(orderPreview([{ ...line, cost: '19.475', quantity: '4294967295' }]).total, '83644488070.125')
  assert.equal(orderPreview([{ ...line, currency: undefined }], 'JOD').total, '750.000')
  for (const change of [{ quantity: '4' }, { cost: null }, { cost: '0' }, { currency: 'USD' }, { quantity: '1e2' }]) {
    assert.equal(orderPreview([line, { ...line, ...change }]).total, null)
  }
})
test('inspection rejects invalid or over-reserved amounts without inventing zero', () => {
  assert.equal(acceptedUnits('20', '2', 60), 18)
  assert.equal(acceptedUnits('2', '2', 60), 0)
  for (const gross of ['', '-1', '0', '2.5', '61', '1']) assert.equal(acceptedUnits(gross, '2', 60), null)
})
test('shipment progress derives from stored lines, allocation and terminal state', () => {
  const draft = { status: 'draft', items: [] }
  assert.equal(shipmentStage(draft), 0)
  draft.items.push({ accepted_quantity: 18, allocated_quantity: 4 })
  assert.equal(shipmentStage(draft), 1)
  draft.items[0].allocated_quantity = 18
  assert.equal(shipmentStage(draft), 2)
  assert.equal(shipmentStage({ ...draft, status: 'confirmed' }), 3)
  assert.equal(shipmentStage({ ...draft, status: 'cancelled' }), -1)
})
test('document suggestions use the supplied year and independent randomness', async () => {
  const suggestions = await Promise.all(Array.from({ length: 32 }, async () => documentNumber('PO', new Date(2031, 0, 1))))
  assert.ok(suggestions.every(x => /^PO-2031-\d{4,10}$/.test(x)))
  assert.ok(new Set(suggestions).size > 1)
  assert.match(documentNumber('SHP'), new RegExp('^SHP-' + new Date().getFullYear()))
})
