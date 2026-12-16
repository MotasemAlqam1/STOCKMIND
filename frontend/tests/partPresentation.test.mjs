import test from 'node:test'
import assert from 'node:assert/strict'
import { partImageSelectionError, partName } from '../src/utils/partPresentation.mjs'

test('Arabic uses the alternate name and legacy names still render unchanged', () => {
  const part = { name: 'Brake pad', name_ar: 'وسادة فرامل' }
  assert.equal(partName(part, 'ar'), 'وسادة فرامل')
  assert.equal(partName(part, 'en'), 'Brake pad')
  assert.equal(partName({ name: 'قطعة قديمة' }, 'en'), 'قطعة قديمة')
  assert.equal(partName({ name: 'Legacy', name_ar: '  ' }, 'ar'), 'Legacy')
  assert.equal(partName(null, 'ar'), undefined)
})

test('image selections check the format, extension, and 2 MiB limit', () => {
  assert.equal(partImageSelectionError({ name: 'BRK.JPEG', type: 'image/jpeg', size: 2 * 1024 * 1024 }), '')
  assert.equal(partImageSelectionError({ name: 'BRK.webp', type: '', size: 1 }), '')
  assert.match(partImageSelectionError({ name: 'BRK.png', type: 'image/jpeg', size: 1 }), /matching extension/)
  assert.match(partImageSelectionError({ name: 'BRK.svg', type: 'image/svg+xml', size: 1 }), /matching extension/)
  assert.match(partImageSelectionError({ name: 'BRK.png', type: 'image/png', size: 2 * 1024 * 1024 + 1 }), /2 MB/)
})
