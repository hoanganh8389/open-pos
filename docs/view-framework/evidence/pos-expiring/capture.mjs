// Characterize the legacy "Theo dõi sản phẩm" page: real template HTML (PHP CLI) + real legacy JS, AJAX answered with a fixture.
import { readFileSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
const [,, plugin, outDir] = process.argv
const require = createRequire(plugin + '/react/package.json')
const { chromium } = require('playwright')
const XLSX = require('xlsx')
const payload = JSON.parse(readFileSync(plugin + '/react/src/mocks/fixtures/expiring-products.json', 'utf8'))
const html = readFileSync(outDir + '/old-page.html', 'utf8')
const browser = await chromium.launch({ channel: 'msedge' })
const result = { requests: [], views: {} }
for (const width of [1366, 768, 390]) {
  const page = await browser.newPage({ viewport: { width, height: width === 390 ? 844 : width === 768 ? 1024 : 768 }, acceptDownloads: true })
  await page.route('**/*', async (route) => {
    const url = route.request().url()
    if (url === 'http://legacy.test/pos-expiring/') return route.fulfill({ contentType: 'text/html; charset=utf-8', body: html })
    if (url.startsWith('http://legacy.test/wp-admin/admin-ajax.php')) {
      const body = route.request().postData() ?? ''
      result.requests.push(body)
      const params = new URLSearchParams(body)
      let data = payload
      if (params.get('hsd_filter') === 'has_hsd') {
        const products = payload.products.map(p => ({ ...p, expiry_entries: p.expiry_entries.filter(e => e.days_remaining !== null) })).filter(p => p.expiry_entries.length)
        data = { ...payload, hsd_filter: 'has_hsd', products }
      }
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ success: true, data }) })
    }
    if (url.startsWith('http://legacy.test/wp-includes/js/jquery/jquery.min.js')) return route.fulfill({ contentType: 'text/javascript', body: readFileSync('D:/Local/thegioisua/app/public/wp-includes/js/jquery/jquery.min.js') })
    if (url.startsWith('http://legacy.test/plugin/')) {
      const rel = decodeURIComponent(new URL(url).pathname.replace('/plugin/', ''))
      try { return route.fulfill({ body: readFileSync(plugin + '/' + rel), contentType: rel.endsWith('.css') ? 'text/css' : 'text/javascript' }) } catch { return route.fulfill({ status: 404, body: '' }) }
    }
    if (url.includes('xlsx-js-style')) return route.fulfill({ contentType: 'text/javascript', body: readFileSync(plugin + '/react/node_modules/xlsx/dist/xlsx.full.min.js') })
    if (url.includes('flatpickr')) return route.fulfill({ contentType: url.endsWith('.css') ? 'text/css' : 'text/javascript', body: '' })
    return route.abort()
  })
  page.on('pageerror', (e) => (result.views[width] ??= {}, (result.views[width].errors ??= []).push(String(e))))
  await page.goto('http://legacy.test/pos-expiring/')
  await page.waitForSelector('#tgs-unified-body tr td:nth-child(2)')
  await page.waitForTimeout(800)
  await page.screenshot({ path: `${outDir}/old-${width}.png`, fullPage: true })
  const view = result.views[width] ??= {}
  view.rows = await page.$$eval('#tgs-unified-body tr', trs => trs.map(tr => [...tr.cells].map(td => td.textContent.replace(/\s+/g, ' ').trim())))
  view.headers = await page.$$eval('#tgs-expiring-table thead tr:first-child th', ths => ths.map(th => th.textContent.replace(/\s+/g, ' ').trim()))
  view.footer = await page.$$eval('#tgs-expiring-table tfoot tr', trs => trs.map(tr => [...tr.cells].map(td => td.textContent.replace(/\s+/g, ' ').trim())))
  view.meta = await page.$eval('#tgs-unified-meta', n => n.textContent.replace(/\s+/g, ' ').trim())
  view.summary = await page.$eval('#tgs-pagination-summary', n => n.textContent.replace(/\s+/g, ' ').trim())
  view.chips = await page.$$eval('.tgs-strategic-chip', bs => bs.map(b => b.textContent.replace(/\s+/g, ' ').trim()))
  view.badgeClasses = await page.$$eval('#tgs-unified-body .tgs-days-badge', bs => bs.map(b => b.className))
  if (width === 1366) {
    // Excel of the unfiltered table
    const [dl] = await Promise.all([page.waitForEvent('download'), page.click('.pos-excel-export-btn')])
    const file = `${outDir}/old-export.xlsx`
    await dl.saveAs(file)
    view.exportName = dl.suggestedFilename()
    const wb = XLSX.readFile(file)
    view.exportSheet = wb.SheetNames[0]
    view.exportRows = XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]], { header: 1, raw: true, defval: '' })
    // Column filters
    const filtered = {}
    for (const [id, value] of [['#tgs-filter-sku', '2000'], ['#tgs-filter-product', 'bột'], ['#tgs-filter-product', 'bot'], ['#tgs-filter-price', '45.000'], ['#tgs-filter-quantity', '7,5'], ['#tgs-filter-maxqty', '30'], ['#tgs-filter-expiry', '19/12'], ['#tgs-filter-expiry', 'còn 0 ngày'], ['#tgs-filter-expiry', 'không hsd'], ['#tgs-filter-expiry', 'còn -3']]) {
      await page.click(id); await page.waitForTimeout(100)
      await page.keyboard.press('Control+A'); await page.keyboard.type(value)
      await page.waitForTimeout(400)
      filtered[id + '=' + value] = await page.$$eval('#tgs-unified-body tr', trs => trs.map(tr => tr.cells[1]?.textContent.trim() ?? tr.textContent.trim()))
      await page.click(id); await page.keyboard.press('Control+A'); await page.keyboard.press('Backspace')
      await page.keyboard.press('Escape'); await page.waitForTimeout(400)
    }
    view.filtered = filtered
    // Strategic chip toggle
    await page.click('.tgs-strategic-chip >> nth=0')
    await page.waitForTimeout(300)
    view.chipFiltered = await page.$$eval('#tgs-unified-body tr', trs => trs.map(tr => tr.cells[1]?.textContent.trim()))
    view.chipMeta = await page.$eval('#tgs-unified-meta', n => n.textContent.replace(/\s+/g, ' ').trim())
    await page.click('#tgs-reset-filters')
    await page.waitForTimeout(300)
    view.afterReset = await page.$$eval('#tgs-unified-body tr', trs => trs.length)
    // Detail modal
    const details = {}
    for (const sku of ['100021001', '160219002', '200005', '200004']) {
      const idx = await page.$$eval('#tgs-unified-body tr', (trs, s) => trs.findIndex(tr => tr.cells[1]?.textContent.trim() === s), sku)
      await page.click(`#tgs-unified-body tr:nth-child(${idx + 1}) .tgs-open-detail`)
      await page.waitForTimeout(200)
      details[sku] = {
        type: await page.$eval('#tgs-detail-modal-type', n => n.textContent.trim()),
        title: await page.$eval('#tgs-detail-modal-title', n => n.textContent.trim()),
        summary: await page.$eval('#tgs-detail-modal-summary', n => n.textContent.replace(/\s+/g, ' ').trim()),
        list: await page.$$eval('#tgs-detail-modal-list > div', ds => ds.map(d => d.textContent.replace(/\s+/g, ' ').trim())),
      }
      if (sku === '100021001') await page.screenshot({ path: `${outDir}/old-modal.png` })
      await page.keyboard.press('Escape')
      await page.waitForTimeout(150)
      details[sku].closedByEsc = await page.$eval('#tgs-detail-modal', n => !n.classList.contains('active'))
    }
    view.details = details
    // Header sort (smart grid) on Giá
    await page.click('#tgs-expiring-table thead tr:first-child th:nth-child(4)', { position: { x: 10, y: 10 } })
    await page.waitForTimeout(300)
    view.sortedByPriceAsc = await page.$$eval('#tgs-unified-body tr', trs => trs.map(tr => tr.cells[1]?.textContent.trim()))
    await page.click('#tgs-expiring-table thead tr:first-child th:nth-child(7)', { position: { x: 10, y: 10 } })
    await page.waitForTimeout(300)
    view.sortedByHsdAsc = await page.$$eval('#tgs-unified-body tr', trs => trs.map(tr => tr.cells[1]?.textContent.trim()))
    // HSD select → second request
    await page.selectOption('#tgs-hsd-filter', 'has_hsd')
    await page.waitForTimeout(600)
    view.hasHsdRows = await page.$$eval('#tgs-unified-body tr', trs => trs.map(tr => tr.cells[1]?.textContent.trim()))
  }
  await page.close()
}
await browser.close()
writeFileSync(outDir + '/legacy-capture.json', JSON.stringify(result, null, 2))
console.log(JSON.stringify(result, null, 1).slice(0, 6000))
