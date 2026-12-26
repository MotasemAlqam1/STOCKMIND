import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import test from 'node:test'

const require = createRequire(import.meta.url)
const { chromium } = require(process.env.STOCKMIND_QA_PLAYWRIGHT || 'playwright')

// Run against synthetic platform and company accounts with populated dashboard charts.
for (const [role, area] of [['platform', 'platform'], ['admin', 'company']]) {
  test(area + ' charts fit their cells during and after rapid viewport changes', { timeout: 60000 }, async t => {
    const origin = new URL(process.env.STOCKMIND_QA_FRONTEND)
    assert.equal(origin.hostname, '127.0.0.1')
    const browser = await chromium.launch({ executablePath: process.env.STOCKMIND_QA_CHROME })
    t.after(() => browser.close())
    const page = await browser.newPage({ reducedMotion: 'reduce' })
    await page.addInitScript(() => localStorage.setItem('stockmind.language', 'en'))
    await page.goto(new URL('/login', origin).href)
    await page.locator('[name=email]').fill(role + '@example.test')
    await page.locator('[name=password]').fill(process.env.STOCKMIND_QA_PASSWORD)
    await page.getByRole('button', { name: 'Sign in', exact: true }).click()
    await page.waitForURL(new URL('/' + area + '/dashboard', origin).href)
    const charts = page.locator('.' + area + '-dashboard .recharts-responsive-container')
    await charts.locator('svg').first().waitFor()
    const count = await charts.count()
    assert.ok(count > 0)
    for (const width of [1440, 768, 1366, 791, 790, 1024, 768, 1920, 375, 320]) {
      await page.setViewportSize({ width, height: 900 })
      for (const stage of ['immediate', 'settled']) {
        if (stage === 'settled') await page.waitForTimeout(365)
        const sizes = await charts.evaluateAll(nodes => ({
          overflow: document.documentElement.scrollWidth - innerWidth,
          pairs: nodes.map(node => [node.clientWidth, node.querySelector('svg')?.clientWidth]),
        }))
        assert.equal(sizes.overflow, 0, width + 'px ' + stage)
        assert.equal(sizes.pairs.length, count)
        for (const [cell, svg] of sizes.pairs) {
          assert.ok(svg > 0 && svg <= cell + 1, width + 'px ' + stage + ' chart width ' + svg + '/' + cell)
          if (stage === 'settled') assert.ok(Math.abs(cell - svg) <= 1)
        }
      }
    }
  })
}
