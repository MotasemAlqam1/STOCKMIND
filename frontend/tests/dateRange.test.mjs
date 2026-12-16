import assert from 'node:assert/strict'
import test from 'node:test'
import { utcToday, validateDateRange } from '../src/utils/dateRange.mjs'

const today = '2026-08-31'
const check = (from, to, options = {}) => validateDateRange([from, to], { today, ...options })

test('UTC today changes at midnight UTC regardless of the browser offset', () => {
  assert.equal(utcToday(new Date('2026-09-01T02:59:59+03:00')), today)
  assert.equal(utcToday(new Date('2026-09-01T03:00:00+03:00')), '2026-09-01')
})

test('historical ranges support optional dates and same-day ranges', () => {
  for (const [from, to] of [['', ''], ['', today], [today, ''], [today, today], ['2024-02-29', '2024-02-29']]) {
    assert.deepEqual(check(from, to), ['', ''])
  }
  assert.match(check('2026-09-01', '')[0], /after today/)
  assert.match(check('', '2026-09-01')[1], /after today/)
  assert.match(check(today, '2026-08-30')[1], /start date/)
  assert.match(check('2026-02-29', '')[0], /valid start/)
  assert.match(check('', '2026-2-1')[1], /valid end/)
  assert.match(check('2024-08-01', '', { maxMonths: 24 })[1], /24 calendar months/)
  assert.deepEqual(check('2024-09-01', today, { maxMonths: 24 }), ['', ''])
})

test('expiration dates and exclusive UTC movement bounds retain their own semantics', () => {
  assert.deepEqual(check('2026-09-01', '2026-10-01', { mode: 'calendar' }), ['', ''])
  const timestamp = { mode: 'timestamp' }
  assert.deepEqual(check(today + 'T23:59:59Z', '2026-09-01T00:00:00Z', timestamp), ['', ''])
  assert.match(check(today + 'T23:59:59Z', today + 'T23:59:59Z', timestamp)[1], /later/)
  assert.match(check('', today + 'T24:00:00Z', timestamp)[1], /valid end/)
})
