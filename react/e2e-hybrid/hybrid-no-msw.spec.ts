// [2026-12-23] RULE-4-F1 (chủ chốt 23/12): bản hybrid trong dist không còn MSW. Bài kiểm này chạy CHÍNH bản dựng đó trong vỏ WP giả:
//  - "kế toán" (gốc API …/ketoan/api/v1/m + Core …/ketoan/api/v1) và "WP" (/wp-json, admin-ajax) là máy chủ HTTP ở đây; handler fake API
//    chạy phía máy chủ (Vite SSR), không có trong trình duyệt;
//  - mọi yêu cầu của máy bán phải đi mạng tới các gốc đó; không đăng ký service worker, không xin mockServiceWorker.js / mock-sw;
//  - nút "+ Tạo khách" gọi GET {gốc kế toán}/pos/customers/check (SĐT mới / đã có / 403) và bán trọn một đơn vẫn chạy.
// Cuối bài in danh sách đường API bản hybrid đã gọi (bằng chứng rà soát "còn gì đi MSW không").
import { expect, test, type Page } from '@playwright/test'
import fs from 'node:fs'
import http from 'node:http'
import path from 'node:path'
import { createServer, type ViteDevServer } from 'vite'
import { SKU, payCash, scan, waitShift } from '../e2e/helpers'

const PORT = Number(process.env.E2E_HYBRID_PORT ?? 5183)
const HOST = '127.0.0.1'
const ORIGIN = `http://${HOST}:${PORT}`
const KETOAN = `${ORIGIN}/ketoan/api/v1/m`
const DIST = path.resolve('dist')
const ASSET_BASE = '/wp-content/plugins/tgs_pos/react/dist/'
const TYPES: Record<string, string> = { '.js': 'application/javascript', '.css': 'text/css', '.json': 'application/json', '.woff2': 'font/woff2', '.svg': 'image/svg+xml', '.png': 'image/png' }
/** Gốc của handler fake API khi nạp qua SSR (không có window → API_BASE '/api/v1', WP REST '/wp-json/', origin http://localhost). */
const MOCK = 'http://localhost'

type Stub = {
  handlers: unknown[]
  getResponse: (handlers: unknown[], request: Request) => Promise<Response | undefined>
  resetDb: () => void
  BRANCH: { code: string; name: string }
}

let vite: ViteDevServer
let stub: Stub
let server: http.Server
const seen: { method: string; path: string; query: string; status: number }[] = []
const overrides = new Map<string, { status: number; body: unknown }>()

function wpTicket(claims: object): string {
  return `${Buffer.from(JSON.stringify(claims)).toString('base64url')}.${Buffer.alloc(32).toString('base64url')}`
}

/** Đường của máy bán (module pos / loyalty / voucher của kế toán) → đường handler fake API. */
function mockPath(p: string): string {
  if (p.startsWith('/ketoan/api/v1/m/')) {
    const r = p.slice('/ketoan/api/v1/m'.length)
    if (r === '/loyalty/program') return '/api/v1/pos/loyalty/program'
    if (r.startsWith('/loyalty/vouchers/')) return '/api/v1/pos' + r
    if (r === '/voucher/customer') return '/api/v1/pos/vouchers/customer'
    const m = /^\/loyalty\/customers\/([^/]+)$/.exec(r)
    return m ? `/api/v1/pos/customers/${m[1]}/loyalty` : '/api/v1' + r
  }
  if (p.startsWith('/ketoan/api/v1/')) return p.slice('/ketoan'.length)
  return p
}

async function readBody(req: http.IncomingMessage): Promise<Buffer> {
  const chunks: Buffer[] = []
  for await (const c of req) chunks.push(c as Buffer)
  return Buffer.concat(chunks)
}

async function callMock(method: string, p: string, search: string, headers: Record<string, string>, body?: Buffer): Promise<Response | undefined> {
  const request = new Request(MOCK + mockPath(p) + search, { method, headers, body: body && body.length && method !== 'GET' && method !== 'HEAD' ? new Uint8Array(body) : undefined })
  return stub.getResponse(stub.handlers, request)
}

function shellHtml(branch: string): string {
  const entry = JSON.parse(fs.readFileSync(path.join(DIST, '.vite/manifest.json'), 'utf8'))['index.html'] as { file: string; css?: string[] }
  const boot = {
    basename: '/pos',
    apiBase: KETOAN,
    ticket: wpTicket({ wp_user_id: 7, name: 'Thu ngân Hybrid', branch_code: branch, branch_name: 'Shop Hybrid', iat: 0, exp: 0 }),
    branchCode: branch,
    mockWorker: '/pos/mock-sw',
    wpRest: '/wp-json/',
    wpNonce: 'nonce',
    ajaxUrl: '/wp-admin/admin-ajax.php',
    posNonce: 'nonce',
  }
  return `<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>POS</title>
${(entry.css ?? []).map((c) => `<link rel="stylesheet" href="${ASSET_BASE}${c}">`).join('')}
<script>window.__POS_BOOT__ = ${JSON.stringify(boot)};</script>
</head><body><div id="root"></div><script type="module" src="${ASSET_BASE}${entry.file}"></script></body></html>`
}

test.beforeAll(async () => {
  // Bản dựng phải là bản hybrid sạch MSW (npm run build:hybrid).
  expect(fs.existsSync(path.join(DIST, 'mockServiceWorker.js')), 'dist/mockServiceWorker.js phải vắng (bản hybrid)').toBe(false)
  vite = await createServer({ root: path.resolve('.'), mode: 'test-hybrid-stub', logLevel: 'error', server: { middlewareMode: true, hmr: false, ws: false }, appType: 'custom', optimizeDeps: { noDiscovery: true, include: [] } })
  stub = (await vite.ssrLoadModule('/e2e-hybrid/stubEntry.ts')) as unknown as Stub
  stub.resetDb()
  const html = shellHtml(stub.BRANCH.code)
  server = http.createServer((req, res) => {
    void (async () => {
      const u = new URL(req.url ?? '/', ORIGIN)
      const p = u.pathname
      const send = (status: number, type: string, body: string | Buffer) => { res.writeHead(status, { 'Content-Type': type }); res.end(body) }
      if (p === '/pos/mock-sw' || p.endsWith('/mockServiceWorker.js')) {
        seen.push({ method: req.method ?? 'GET', path: p, query: u.search, status: 404 })
        return send(404, 'text/plain', 'no mock worker in hybrid')
      }
      if (p.startsWith(ASSET_BASE)) {
        const file = path.join(DIST, decodeURIComponent(p.slice(ASSET_BASE.length)))
        if (file.startsWith(DIST) && fs.existsSync(file) && fs.statSync(file).isFile()) return send(200, TYPES[path.extname(file)] ?? 'application/octet-stream', fs.readFileSync(file))
        return send(404, 'text/plain', '')
      }
      if (p === '/pos' || p.startsWith('/pos/')) return send(200, 'text/html; charset=utf-8', html)
      if (!p.startsWith('/ketoan/') && !p.startsWith('/wp-json/') && p !== '/wp-admin/admin-ajax.php') return send(404, 'text/plain', '')
      const method = req.method ?? 'GET'
      if (method === 'OPTIONS') {
        res.writeHead(204, { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Headers': '*', 'Access-Control-Allow-Methods': '*' })
        return res.end()
      }
      const body = await readBody(req)
      const headers: Record<string, string> = {}
      for (const [k, v] of Object.entries(req.headers)) if (typeof v === 'string') headers[k] = v
      let status = 404
      let out: { type: string; text: string } = { type: 'application/json', text: JSON.stringify({ ok: false, error: { code: 'NOT_FOUND', message: 'stub: chưa có ' + p } }) }
      const forced = overrides.get(method + ' ' + p)
      if (forced) {
        status = forced.status
        out = { type: 'application/json', text: JSON.stringify(forced.body) }
      } else if (p === '/ketoan/api/v1/auth/wp-sso') {
        // Core: vé WP → { token, user }. Phiên lấy từ handler đổi vé của fake API (token hợp lệ cho các handler còn lại).
        const r = await callMock('POST', '/api/v1/pos/auth/exchange', '', { 'content-type': 'application/json' }, body)
        const j = (await r!.json()) as { data: { accessToken: string; user: { id: string; name: string } } }
        status = 200
        out = { type: 'application/json', text: JSON.stringify({ ok: true, data: { token: j.data.accessToken, user: { id: j.data.user.id, email: '', fullName: j.data.user.name, role: 'cashier', permissions: ['pos:sell'] } } }) }
      } else {
        const r = await callMock(method, p, u.search, headers, body)
        if (r) {
          status = r.status
          out = { type: r.headers.get('content-type') ?? 'application/json', text: await r.text() }
        }
      }
      seen.push({ method, path: p, query: u.search, status })
      res.writeHead(status, { 'Content-Type': out.type, 'Access-Control-Allow-Origin': '*' })
      res.end(out.text)
    })().catch((e: unknown) => {
      res.writeHead(500, { 'Content-Type': 'text/plain' })
      res.end(String(e))
    })
  })
  await new Promise<void>((resolve) => server.listen(PORT, HOST, resolve))
})

test.afterAll(async () => {
  if (server) await new Promise<void>((resolve) => server.close(() => resolve()))
  await vite?.close()
})

async function createCustomer(page: Page, phone: string, name: string) {
  await page.keyboard.press('F4')
  await page.getByRole('combobox', { name: 'Tìm khách' }).fill(phone)
  await page.getByRole('button', { name: '+ Tạo khách' }).click()
  await page.getByPlaceholder('Tên khách').fill(name)
  await page.getByRole('button', { name: 'Dùng khách mới' }).click()
}

test('bản hybrid: không MSW, "+ Tạo khách" và bán đơn đi gốc API thật của vỏ', async ({ page }) => {
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))
  const browserRequests: string[] = []
  page.on('request', (r) => browserRequests.push(r.url()))

  await page.goto(ORIGIN + '/pos/')
  await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)

  // 1. Không service worker, không xin tệp MSW.
  expect(await page.evaluate(async () => (await navigator.serviceWorker.getRegistrations()).length)).toBe(0)
  expect(await page.evaluate(() => '__mockApi' in window)).toBe(false)
  expect(browserRequests.filter((u) => /mockServiceWorker|mock-sw/.test(u))).toEqual([])

  // 2. "+ Tạo khách", SĐT mới → GET {kế toán}/pos/customers/check?phone&name&branch.
  await scan(page, SKU.kun)
  await createCustomer(page, '0911 444 555', 'Khách Hybrid')
  const customer = page.getByRole('combobox', { name: 'Tìm khách' })
  await expect(customer).toHaveValue('0911444555')
  await expect(customer).toHaveAttribute('title', /Khách Hybrid/)
  const check = seen.find((s) => s.method === 'GET' && s.path === '/ketoan/api/v1/m/pos/customers/check')
  expect(check, 'lệnh kiểm khách phải tới gốc kế toán của vỏ').toBeTruthy()
  expect(Object.fromEntries(new URLSearchParams(check!.query))).toEqual({ phone: '0911444555', name: 'Khách Hybrid', branch: stub.BRANCH.code })
  expect(check!.status).toBe(200)

  // 3. Bán trọn một đơn: POST {kế toán}/pos/orders.
  await expect(await payCash(page)).toBeVisible()
  expect(seen.some((s) => s.method === 'POST' && s.path === '/ketoan/api/v1/m/pos/orders' && s.status < 300)).toBe(true)
  await page.getByRole('button', { name: /Bán đơn mới/ }).click()

  // 4. 403 của kế toán: không chọn khách, hiện câu máy chủ.
  overrides.set('GET /ketoan/api/v1/m/pos/customers/check', { status: 403, body: { ok: false, error: { code: 'FORBIDDEN', message: 'Thiếu quyền pos:sell' } } })
  await scan(page, SKU.kun)
  await createCustomer(page, '0911666777', 'Khách Cấm')
  await expect(page.getByRole('status').filter({ hasText: 'Thiếu quyền pos:sell' })).toBeVisible()
  await expect(customer).not.toHaveAttribute('title', /Khách Cấm/)
  overrides.clear()

  // 5. Mọi yêu cầu API của máy bán đi mạng tới gốc của vỏ (kế toán / WP) — không có gì trả lời trong trình duyệt.
  const api = browserRequests.map((u) => new URL(u)).filter((u) => !u.pathname.startsWith(ASSET_BASE) && !u.pathname.startsWith('/pos'))
  expect(api.filter((u) => u.origin !== ORIGIN || !(u.pathname.startsWith('/ketoan/') || u.pathname.startsWith('/wp-json/') || u.pathname === '/wp-admin/admin-ajax.php')).map(String)).toEqual([])
  const routes = [...new Set(seen.map((s) => `${s.method} ${s.path.replace(/\/[0-9a-f-]{8,}|\/\d{3,}/gi, '/:id')} → ${s.status}`))].sort()
  console.log('# Bản hybrid đã gọi (' + seen.length + ' yêu cầu, ' + routes.length + ' đường):\n' + routes.join('\n'))
  expect(errors).toEqual([])
})
