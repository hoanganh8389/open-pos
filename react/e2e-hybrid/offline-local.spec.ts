// [2026-12-26 Võ Hoàng] G9a / T3 — máy bán shop nguồn `local` mất mạng hẳn (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN, T3) (đóng góp)
// Chạy CHÍNH bản hybrid trong dist (không MSW) trong vỏ WP giả, BOOT.sourceMode = local:
//  1. Có mạng: mở máy bán → service worker giữ vỏ đăng ký + tải sẵn tệp; máy xin dải số website (/wp-json/tgs-pos/v1/pos/sequences/reserve).
//  2. Mất mạng hẳn (máy chủ tắt + trình duyệt offline): tải lại trang vẫn mở (vỏ từ service worker), bán tiền mặt, bill in SỐ THẬT của dải.
//  3. Đóng tab, mở lại (vẫn mất mạng): đơn còn trong hàng đợi máy.
//  4. Có mạng lại: máy tự gửi đơn về WP (POST /wp-json/tgs-pos/v1/pos/orders) đúng một đơn, cùng id, kèm offlineCreatedAt; hàng đợi về 0.
// "WP" ở đây là máy chủ HTTP của bài kiểm: đường /wp-json/tgs-pos/v1/pos/* chạy handler fake API (cùng hợp đồng /pos/*), phiên = cookie WP giả.
import { expect, test } from '@playwright/test'
import fs from 'node:fs'
import http from 'node:http'
import type { Socket } from 'node:net'
import path from 'node:path'
import { createServer, type ViteDevServer } from 'vite'
import { SKU, scan, waitShift } from '../e2e/helpers'

const PORT = Number(process.env.E2E_OFFLINE_PORT ?? 5184)
const HOST = '127.0.0.1'
const ORIGIN = `http://${HOST}:${PORT}`
const KETOAN = `${ORIGIN}/ketoan/api/v1/m`
const WP_POS = '/wp-json/tgs-pos/v1'
const DIST = path.resolve('dist')
const ASSET_BASE = '/wp-content/plugins/tgs_pos/react/dist/'
const TYPES: Record<string, string> = { '.js': 'application/javascript', '.css': 'text/css', '.json': 'application/json', '.woff2': 'font/woff2', '.svg': 'image/svg+xml', '.png': 'image/png', '.webp': 'image/webp' }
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
const sockets = new Set<Socket>()
/** Phiên của "cookie WP" (máy chủ giả gắn vào lệnh gọi handler fake API). */
let wpSession = ''
const seen: { method: string; path: string; status: number; body?: string; out?: string }[] = []

function wpTicket(claims: object): string {
  return `${Buffer.from(JSON.stringify(claims)).toString('base64url')}.${Buffer.alloc(32).toString('base64url')}`
}

function mockPath(p: string): string {
  if (p.startsWith(WP_POS + '/pos/')) return '/api/v1' + p.slice(WP_POS.length)
  if (p.startsWith('/ketoan/api/v1/m/')) return '/api/v1' + p.slice('/ketoan/api/v1/m'.length)
  if (p.startsWith('/ketoan/api/v1/')) return p.slice('/ketoan'.length)
  return p
}

function manifest(): Record<string, { file: string; css?: string[]; assets?: string[] }> {
  return JSON.parse(fs.readFileSync(path.join(DIST, '.vite/manifest.json'), 'utf8'))
}

/** = TGS_POS_React_Shell::offline_assets (mọi tệp của bản dựng). */
function offlineAssets(): string[] {
  const out = new Set<string>()
  for (const c of Object.values(manifest())) for (const f of [c.file, ...(c.css ?? []), ...(c.assets ?? [])]) if (/^assets\/[A-Za-z0-9._/-]+$/.test(f)) out.add(ASSET_BASE + f)
  return [...out]
}

function shellHtml(branch: string): string {
  const entry = manifest()['index.html']!
  const boot = {
    basename: '/pos',
    apiBase: KETOAN,
    ticket: wpTicket({ wp_user_id: 7, name: 'Thu ngân Mất mạng', branch_code: branch, branch_name: 'Shop Local', iat: 0, exp: 0 }),
    branchCode: branch,
    mockWorker: '/pos/mock-sw',
    wpRest: '/wp-json/',
    wpNonce: 'nonce',
    ajaxUrl: '/wp-admin/admin-ajax.php',
    posNonce: 'nonce',
    blogId: 2,
    wpUserId: 7,
    sourceMode: 'local',
    offlineWorker: '/pos/offline-sw.js',
    offlineAssets: offlineAssets(),
  }
  return `<!doctype html><html lang="vi"><head><meta charset="utf-8"><title>POS</title>
${(entry.css ?? []).map((c) => `<link rel="stylesheet" href="${ASSET_BASE}${c}">`).join('')}
<script>window.__POS_BOOT__ = ${JSON.stringify(boot)};</script>
</head><body><div id="root"></div><script type="module" src="${ASSET_BASE}${entry.file}"></script></body></html>`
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

function listen(): Promise<void> {
  return new Promise<void>((resolve) => server.listen(PORT, HOST, resolve))
}

/** Mất mạng hẳn tới website: đóng máy chủ, cắt mọi kết nối đang giữ. */
function stop(): Promise<void> {
  for (const s of sockets) s.destroy()
  sockets.clear()
  return new Promise<void>((resolve) => server.close(() => resolve()))
}

test.beforeAll(async () => {
  expect(fs.existsSync(path.join(DIST, 'mockServiceWorker.js')), 'dist/mockServiceWorker.js phải vắng (bản hybrid)').toBe(false)
  expect(fs.existsSync(path.join(DIST, 'pos-offline-sw.js')), 'dist/pos-offline-sw.js phải có (service worker giữ vỏ)').toBe(true)
  vite = await createServer({ root: path.resolve('.'), mode: 'test-hybrid-stub', logLevel: 'error', server: { middlewareMode: true, hmr: false, ws: false }, appType: 'custom', optimizeDeps: { noDiscovery: true, include: [] } })
  stub = (await vite.ssrLoadModule('/e2e-hybrid/stubEntry.ts')) as unknown as Stub
  stub.resetDb()
  const html = shellHtml(stub.BRANCH.code)
  server = http.createServer((req, res) => {
    void (async () => {
      const u = new URL(req.url ?? '/', ORIGIN)
      const p = u.pathname
      const send = (status: number, type: string, body: string | Buffer, extra: Record<string, string> = {}) => { res.writeHead(status, { 'Content-Type': type, ...extra }); res.end(body) }
      if (p === '/pos/offline-sw.js') return send(200, 'application/javascript; charset=utf-8', fs.readFileSync(path.join(DIST, 'pos-offline-sw.js')), { 'Cache-Control': 'no-cache' })
      if (p === '/pos/mock-sw' || p.endsWith('/mockServiceWorker.js')) return send(404, 'text/plain', '')
      if (p.startsWith(ASSET_BASE)) {
        const file = path.join(DIST, decodeURIComponent(p.slice(ASSET_BASE.length)))
        if (file.startsWith(DIST) && fs.existsSync(file) && fs.statSync(file).isFile()) return send(200, TYPES[path.extname(file)] ?? 'application/octet-stream', fs.readFileSync(file))
        return send(404, 'text/plain', '')
      }
      if (p === '/pos' || p.startsWith('/pos/')) return send(200, 'text/html; charset=utf-8', html)
      if (!p.startsWith('/ketoan/') && !p.startsWith('/wp-json/') && p !== '/wp-admin/admin-ajax.php') return send(404, 'text/plain', '')
      const method = req.method ?? 'GET'
      const body = await readBody(req)
      const headers: Record<string, string> = {}
      for (const [k, v] of Object.entries(req.headers)) if (typeof v === 'string') headers[k] = v
      let status = 404
      let out = JSON.stringify({ ok: false, error: { code: 'NOT_FOUND', message: 'stub: chưa có ' + p } })
      if (p === '/ketoan/api/v1/auth/wp-sso') {
        const r = await callMock('POST', '/api/v1/pos/auth/exchange', '', { 'content-type': 'application/json' }, body)
        const j = (await r!.json()) as { data: { accessToken: string; user: { id: string; name: string } } }
        wpSession = j.data.accessToken
        status = 200
        out = JSON.stringify({ ok: true, data: { token: j.data.accessToken, user: { id: j.data.user.id, email: '', fullName: j.data.user.name, role: 'cashier', permissions: ['pos:sell'] } } })
      } else if (p.startsWith(WP_POS + '/pos/')) {
        // "WP": cookie đăng nhập + nonce; máy chủ giả đổi thành phiên của handler fake API. Máy bán không gửi phiên kế toán sang WP.
        if (headers.authorization) {
          status = 400
          out = JSON.stringify({ ok: false, error: { code: 'TEST_LEAK', message: 'máy bán gửi phiên kế toán sang WP' } })
        } else {
          const r = await callMock(method, p, u.search, { ...headers, authorization: `Bearer ${wpSession}` }, body)
          if (r) {
            status = r.status
            out = await r.text()
          }
        }
      } else {
        const r = await callMock(method, p, u.search, headers, body)
        if (r) {
          status = r.status
          out = await r.text()
        }
      }
      seen.push({ method, path: p, status, ...(method === 'POST' ? { body: body.toString('utf8'), out } : {}) })
      res.writeHead(status, { 'Content-Type': 'application/json' })
      res.end(out)
    })().catch((e: unknown) => {
      res.writeHead(500, { 'Content-Type': 'text/plain' })
      res.end(String(e))
    })
  })
  server.on('connection', (s) => {
    sockets.add(s)
    s.on('close', () => sockets.delete(s))
  })
  await listen()
})

test.afterAll(async () => {
  if (server?.listening) await stop()
  await vite?.close()
})

const orderPosts = () => seen.filter((s) => s.method === 'POST' && s.path === WP_POS + '/pos/orders')

test('T3: mất mạng hẳn — bán tiền mặt, bill số thật, đóng / mở lại, có mạng tự gửi WP đúng một lần', async ({ context, page }) => {
  const errors: string[] = []
  page.on('pageerror', (e) => errors.push(e.message))

  // 1. Có mạng: mở máy bán, chờ dải số + service worker + tải sẵn tệp.
  await page.goto(ORIGIN + '/pos/')
  const search = page.getByRole('combobox', { name: 'Tìm sản phẩm' })
  await expect(search).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)
  await expect.poll(() => seen.filter((s) => s.path === WP_POS + '/pos/sequences/reserve' && s.status === 200).length, { timeout: 20_000 }).toBeGreaterThan(0)
  const reserved = JSON.parse(seen.find((s) => s.path === WP_POS + '/pos/sequences/reserve' && s.status === 200)!.out!) as { data: { codes: string[] } }
  const firstCode = reserved.data.codes[0]!
  expect(firstCode).toMatch(/BT\d{5}$/)
  const wanted = offlineAssets().length
  await expect.poll(() => page.evaluate(async () => {
    const reg = await navigator.serviceWorker.getRegistration('/pos/')
    const names = await caches.keys()
    const assets = names.includes('tgs-pos-offline-assets-v1') ? (await (await caches.open('tgs-pos-offline-assets-v1')).keys()).length : 0
    return { sw: reg?.active?.scriptURL ?? '', assets }
  }), { timeout: 30_000 }).toEqual({ sw: ORIGIN + '/pos/offline-sw.js', assets: wanted })
  // Lần tải đầu trang chưa do service worker điều khiển: tải lại một lần (có mạng) để vỏ được lưu.
  await page.reload()
  await expect(search).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)
  await expect.poll(() => page.evaluate(async () => !!(await (await caches.open('tgs-pos-offline-shell-v1')).match(new URL('pos-shell', location.origin + '/pos/').href))), { timeout: 10_000 }).toBe(true)
  // Dải số đã lưu IndexedDB (đọc lại sau tải trang).
  await expect.poll(() => page.evaluate(() => new Promise<number>((resolve) => {
    const open = indexedDB.open('tgs-pos')
    open.onsuccess = () => {
      const db = open.result
      const names = Array.from(db.objectStoreNames)
      if (!names.includes('kv')) return resolve(-1)
      const get = db.transaction('kv').objectStore('kv').getAll()
      get.onsuccess = () => resolve(((get.result as { key: string; value: { codes?: string[] } }[]).find((r) => r.key.startsWith('codePool:local:'))?.value.codes ?? []).length)
      get.onerror = () => resolve(-2)
    }
    open.onerror = () => resolve(-3)
  })), { timeout: 15_000 }).toBeGreaterThan(0)

  // 2. Mất mạng hẳn: máy chủ tắt + trình duyệt offline. Tải lại trang vẫn mở được.
  await stop()
  await context.setOffline(true)
  await page.reload()
  await expect(search).toBeEnabled({ timeout: 30_000 })
  await expect(page.getByTestId('invoice-code')).toBeVisible({ timeout: 30_000 })
  const banner = page.getByTestId('fallback-banner')
  await expect(banner).toContainText('Đang bán mất mạng', { timeout: 30_000 })

  // QR / chuyển khoản bị chặn (chỉ tiền mặt) — kiểm ở unit test; ở đây bán tiền mặt.
  await scan(page, SKU.kun)
  await page.keyboard.press('F7')
  const dialog = page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })
  await expect(dialog).toBeVisible()
  await dialog.getByRole('button', { name: 'Xác nhận (Enter)' }).click()
  const result = page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })
  await expect(result).toBeVisible()
  await expect(result).toContainText(firstCode)
  expect(await result.textContent()).not.toMatch(/\bDP[0-9A-F]{8}\b/)
  await page.getByRole('button', { name: /Bán đơn mới/ }).click()
  await expect(banner).toContainText('1 đơn chờ gửi website')
  expect(orderPosts()).toEqual([])

  // 3. Đóng tab, mở lại (vẫn mất mạng): vỏ từ service worker, đơn còn trong hàng đợi máy.
  await page.close()
  const again = await context.newPage()
  again.on('pageerror', (e) => errors.push(e.message))
  await again.goto(ORIGIN + '/pos/')
  await expect(again.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await expect(again.getByTestId('fallback-banner')).toContainText('1 đơn chờ gửi website', { timeout: 30_000 })

  // 4. Có mạng lại: tự gửi về WP đúng một lần, cùng id + số đã in, kèm offlineCreatedAt; hàng đợi về 0.
  await listen()
  await context.setOffline(false)
  await expect.poll(() => orderPosts().filter((s) => s.status < 300).length, { timeout: 30_000 }).toBe(1)
  const sent = JSON.parse(orderPosts()[0]!.body!) as { id: string; reservedCode?: string; offlineCreatedAt?: string; payment: { mode: string } }
  expect(sent.reservedCode).toBe(firstCode)
  expect(sent.payment.mode).toBe('cash')
  expect(Date.parse(sent.offlineCreatedAt ?? '')).toBeGreaterThan(0)
  await expect(again.getByTestId('fallback-banner')).toBeHidden({ timeout: 30_000 })
  // Hàng đợi máy đã trống (dải tắt chỉ khi không còn đơn) → không còn gì để gửi lại; mọi lần gửi đơn về WP chỉ có một id.
  expect(orderPosts().map((s) => (JSON.parse(s.body!) as { id: string }).id)).toEqual([sent.id])
  const created = JSON.parse(orderPosts()[0]!.out!) as { data: { order: { id: string; code: string } } }
  expect(created.data.order).toMatchObject({ id: sent.id, code: firstCode })
  expect(errors).toEqual([])
})
