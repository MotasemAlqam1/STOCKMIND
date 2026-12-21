import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import test from 'node:test'

const require = createRequire(import.meta.url)
const { chromium } = require(process.env.STOCKMIND_QA_PLAYWRIGHT || 'playwright')
const frontend = 'http://127.0.0.1:5186'
const backend = 'http://127.0.0.1:8186'
const company = backend + '/api/company'
const password = process.env.STOCKMIND_QA_PASSWORD
const heading = (page, name) => page.getByRole('heading', { name, exact: true }).first()

async function openWorkspace(t, account) {
  assert.ok(password, 'Set STOCKMIND_QA_PASSWORD to the disposable fixture password')
  const browser = await chromium.launch({ executablePath: process.env.STOCKMIND_QA_CHROME })
  t.after(() => browser.close())
  const context = await browser.newContext({ viewport: { width: 1440, height: 930 } })
  const headers = { Origin: frontend, Accept: 'application/json' }
  const csrf = await context.request.get(backend + '/sanctum/csrf-cookie', { headers })
  assert.equal(csrf.status(), 204)
  const cookies = await context.cookies(backend)
  assert.ok(cookies.some(cookie => cookie.name === 'stockmind_phase06_qa'), 'Expected the isolated QA session cookie')
  const token = cookies.find(cookie => cookie.name === 'XSRF-TOKEN')
  assert.ok(token)
  const login = await context.request.post(backend + '/login', {
    headers: { ...headers, 'X-XSRF-TOKEN': decodeURIComponent(token.value) },
    data: { email: account + '@example.test', password },
  })
  assert.equal(login.status(), 200)
  const page = await context.newPage()
  const errors = []
  page.on('pageerror', error => errors.push(error.message))
  return { context, page, headers, errors }
}

test('a denied read supersedes a pending earlier access snapshot', { timeout: 60_000 }, async t => {
  const { context, page, headers, errors } = await openWorkspace(t, 'other')
  const accessUrl = company + '/workspace-access'
  const original = (await (await context.request.get(accessUrl, { headers })).json()).data
  assert.ok(original.permissions.includes('company.parts.view'))
  const [part] = (await (await context.request.get(company + '/parts?sku=QA-OTHER', { headers })).json()).data
  assert.ok(part)

  const responseHeaders = {
    'access-control-allow-origin': frontend,
    'access-control-allow-credentials': 'true',
    'cache-control': 'private, no-store',
  }
  const revoked = {
    ...original,
    permissions: original.permissions.filter(permission => permission !== 'company.parts.view'),
  }
  const partUrl = company + '/parts/' + part.id
  const pending = Promise.withResolvers()
  const release = Promise.withResolvers()
  let fresh = false
  let freshReads = 0

  await page.goto(frontend + '/company/parts')
  const partLink = page.getByRole('link', { name: part.name, exact: true })
  await partLink.waitFor()
  await page.waitForLoadState('networkidle')

  await context.route(accessUrl, async route => {
    if (fresh) {
      freshReads++
      await route.fulfill({ headers: responseHeaders, json: { data: revoked } })
      return
    }
    pending.resolve()
    await release.promise
    await route.fulfill({ headers: responseHeaders, json: { data: original } }).catch(() => {})
  })
  await context.route(partUrl, route => route.fulfill({
    status: 403,
    headers: responseHeaders,
    json: { message: 'QA access revoked.', code: 'permission_denied' },
  }))

  try {
    await page.waitForTimeout(5_100)
    await page.evaluate(() => window.dispatchEvent(new Event('focus')))
    await pending.promise
    fresh = true
    const read = page.waitForResponse(response => response.url() === accessUrl, { timeout: 10_000 })
    await partLink.click()
    assert.equal((await read).status(), 200)
    await heading(page, 'Access denied').waitFor()
    const navigation = page.getByRole('navigation', { name: 'Company navigation' })
    assert.equal(await navigation.getByRole('link', { name: 'Auto parts', exact: true }).count(), 0)
    release.resolve()
    await page.waitForLoadState('networkidle')
    assert.equal(await heading(page, 'Access denied').isVisible(), true)
    assert.equal(freshReads, 1)
    assert.deepEqual(errors, [])
  } finally {
    release.resolve()
  }
})

test('the sidebar exposes one current destination for nested inventory routes', { timeout: 60_000 }, async t => {
  const { page, errors } = await openWorkspace(t, 'employee')
  const navigation = page.getByRole('navigation', { name: 'Company navigation' })
  for (const [route, title, current] of [
    ['inventory/stock/receipt', 'Stock receipt', 'Stock receipt'],
    ['inventory/movements', 'Movement history', 'Inventory'],
    ['inventory', 'Inventory', 'Inventory'],
  ]) {
    await page.goto(frontend + '/company/' + route)
    await heading(page, title).waitFor()
    assert.deepEqual(await navigation.locator('a[aria-current=page]').allTextContents(), [current])
  }
  assert.deepEqual(errors, [])
})
