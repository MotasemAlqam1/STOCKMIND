import test from 'node:test'
import assert from 'node:assert/strict'
import { resultCountLabel } from '../src/utils/resultCount.mjs'
import { arabic } from '../src/locales/ar.js'

function display(total, language) {
  const label = resultCountLabel(total, language)
  const template = language === 'ar' ? arabic[label] : label
  return template.replace('{count}', new Intl.NumberFormat(language).format(total))
}

test('result counts use English singular and plural forms, including zero and large totals', () => {
  for (const [count, expected] of [[0, '0 results'], [1, '1 result'], [2, '2 results'],
    [10, '10 results'], [1000, '1,000 results']]) {
    assert.equal(display(count, 'en'), expected)
  }
})

test('Arabic result counts use zero, singular, dual, few and other forms', () => {
  for (const [count, expected] of [[0, 'لا توجد نتائج'], [1, 'نتيجة واحدة'], [2, 'نتيجتان'],
    [3, '3 نتائج'], [10, '10 نتائج'], [11, '11 نتيجة'], [100, '100 نتيجة'], [103, '103 نتائج']]) {
    const localized = expected.replace(/\d+/g, digits => new Intl.NumberFormat('ar').format(Number(digits)))
    assert.equal(display(count, 'ar'), localized)
  }
})
