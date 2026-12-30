import { expect, test } from '@playwright/test'
import fs from 'node:fs'
import http from 'node:http'
import path from 'node:path'
import { summarizeLegacyCapture } from '../../tools/trace-legacy-scripts.mjs'
import { SKU, giftRows, openPromo, payCash, rows, scan, waitShift } from '../e2e/helpers'

// Bản build (`npm run build`) chạy trong vỏ WP: server nhỏ ở đây làm đúng việc của
// tgs_pos/includes/class-tgs-pos-react-shell.php — mọi /pos/* trả cùng một trang vỏ có
// window.__POS_BOOT__ (kèm vé SSO), bundle nằm trong thư mục plugin, service worker của
// fake API phục vụ ở /pos/mock-sw.

const PORT = Number(process.env.E2E_WP_PORT ?? 5181)
const HOST = '127.0.0.1'
const ORIGIN = 'http://' + HOST + ':' + PORT
const DIST = path.resolve('dist')
const ASSET_BASE = '/wp-content/plugins/tgs_pos/react/dist/'
const TYPES: Record<string, string> = { '.js': 'application/javascript', '.css': 'text/css', '.json': 'application/json', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' }

/** Vé cùng khuôn PHP ký: base64url(JSON) . base64url(HMAC). Fake không kiểm chữ ký. */
function wpTicket(claims: object): string {
  const b64url = (b: Buffer) => b.toString('base64url')
  return `${b64url(Buffer.from(JSON.stringify(claims)))}.${b64url(Buffer.alloc(32))}`
}

function shellHtml(): string {
  const entry = JSON.parse(fs.readFileSync(path.join(DIST, '.vite/manifest.json'), 'utf8'))['index.html'] as { file: string; css?: string[] }
  const boot = {
    basename: '/pos',
    apiBase: '/api/v1',
    ticket: wpTicket({ wp_user_id: 7, name: 'Thu ngân WP', branch_code: null, branch_name: 'Shop Thử WP', iat: 0, exp: 0 }),
    branchCode: null,
    mockWorker: '/pos/mock-sw',
  }
  return `<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>POS</title>
${(entry.css ?? []).map((c) => `<link rel="stylesheet" href="${ASSET_BASE}${c}">`).join('')}
<script>window.__POS_BOOT__ = ${JSON.stringify(boot)};</script>
</head><body><div id="root"></div><script type="module" src="${ASSET_BASE}${entry.file}"></script></body></html>`
}

let server: http.Server

test.beforeAll(async () => {
  const html = shellHtml()
  server = http.createServer((req, res) => {
    const { pathname } = new URL(req.url ?? '/', 'http://x')
    if (pathname === '/pos/mock-sw') {
      res.writeHead(200, { 'Content-Type': 'application/javascript' })
      return void res.end(fs.readFileSync(path.join(DIST, 'mockServiceWorker.js')))
    }
    if (pathname === '/pos' || pathname.startsWith('/pos/')) {
      res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
      return void res.end(html)
    }
    if (pathname.startsWith(ASSET_BASE)) {
      const file = path.join(DIST, decodeURIComponent(pathname.slice(ASSET_BASE.length)))
      if (file.startsWith(DIST) && fs.existsSync(file)) {
        res.writeHead(200, { 'Content-Type': TYPES[path.extname(file)] ?? 'application/octet-stream' })
        return void res.end(fs.readFileSync(file))
      }
    }
    res.writeHead(404)
    res.end()
  })
  await new Promise<void>((resolve) => server.listen(PORT, HOST, resolve))
})

test.afterAll(() => new Promise<void>((resolve) => server.close(() => resolve())))

test('mở đường cũ /pos/sale trong vỏ WP: chuyển về màn bán /pos, đăng nhập bằng vé, F5, bán trọn một đơn', async ({ page }) => {
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  const search = page.getByRole('combobox', { name: 'Tìm sản phẩm' })

  await page.goto(ORIGIN + '/pos/sale')
  await expect(search).toBeEnabled({ timeout: 30_000 })
  // Màn bán ở trang chính /pos/ (15/11/2026): đường cũ /pos/sale chuyển về.
  await expect(page).toHaveURL(/\/pos\/$/)
  // Người và shop lấy từ vé WP, không phải người dùng mẫu của fake.
  await expect(page.getByText('Thu ngân WP', { exact: true })).toBeVisible()
  await expect(page.getByText('Shop Thử WP', { exact: true })).toBeVisible()

  await page.reload()
  await expect(search).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)

  await scan(page, SKU.biomil800)
  await expect(rows(page)).toHaveCount(1)
  await expect(await payCash(page)).toBeVisible()
  expect(errors).toEqual([])
})

test('shift close and orders open as React routes without loading legacy batch scripts', async ({ page }) => {
  // Legacy batch 22/12: all fourteen are retired (the last twelve went with the PHP Pos Expiring page, now the React
  // route expiring-products). None of them may be requested by the React shell.
  const batch = ['pos-auto-reload', 'pos-column-resizer', 'pos-font-scale', 'pos-mobile-subpage', 'pos-order-detail-modal',
    'pos-order-recon', 'pos-pagination', 'pos-return-modal', 'pos-return-tax-preview', 'pos-shift-close', 'pos-smart-grid',
    'pos-tab-sync', 'pos-table-excel-tools', 'pos-ui-system'].map((name) => name + '.js')
  const requested: string[] = []
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  page.on('request', (request) => requested.push(new URL(request.url()).pathname.split('/').at(-1) ?? ''))

  await page.goto(ORIGIN + '/pos/shift')
  await expect(page.getByText('Két phải có').locator('..')).toBeVisible({ timeout: 30_000 })
  // [2026-12-31 Võ Hoàng] Gộp main→dev: chốt 23/12 mục 6 — két đếm theo mệnh giá (tổng tự tính, không còn ô gõ tổng)
  await expect(page.getByRole('textbox', { name: 'Số tờ 500.000' })).toBeEditable()
  await expect(page.getByRole('textbox', { name: 'Tiền lẻ khác' })).toBeEditable()

  await page.goto(ORIGIN + '/pos/orders')
  await expect(page.getByLabel('Lọc mã đơn')).toBeVisible({ timeout: 30_000 })

  await page.goto(ORIGIN + '/pos/expiring-products')
  await expect(page.getByLabel('Bộ lọc HSD')).toBeVisible({ timeout: 30_000 })

  expect(requested.filter((file) => batch.includes(file))).toEqual([])
  expect(errors).toEqual([])
})

test('narrow WordPress shell selects a gift without requesting unresolved POS scripts', async ({ page }) => {
  const plugin = '/wp-content/plugins/tgs_pos/'
  const entries: { request: { url: string }; response: { status: number } }[] = []
  await page.setViewportSize({ width: 390, height: 844 })
  page.on('response', (response) => {
    const url = new URL(response.url())
    if (url.origin !== ORIGIN || !url.pathname.startsWith(plugin)) return
    entries.push({ request: { url: url.origin + url.pathname }, response: { status: response.status() } })
  })

  await page.goto(ORIGIN + '/pos/sale')
  await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)
  await scan(page, SKU.biomil800)
  await openPromo(page)
  await page.getByRole('region', { name: 'Khuyến mãi' }).getByRole('checkbox', { name: /Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng/ }).check()
  await expect(giftRows(page)).toContainText('100045001Z')

  const report = summarizeLegacyCapture({ log: { entries } }, plugin, ORIGIN)
  expect(report.loadedPluginScripts).toBeGreaterThan(0)
  expect(report.assets.map((asset) => asset.statuses)).toEqual([{}, {}, {}, {}])
  const retiredCheckoutEntryPoints = new Set(['pos-tailwind.js', 'pos-mobile-flow.js', 'pos-payment.js', 'pos-order.js'])
  expect(entries.filter(({ request }) => retiredCheckoutEntryPoints.has(new URL(request.url).pathname.split('/').at(-1) ?? ''))).toEqual([])
})
