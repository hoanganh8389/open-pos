// [2027-01-02 Võ Hoàng] G11 — server tại máy trên 127.0.0.1: tập con POS Local API (cùng đường dẫn / khuôn WP) + phục vụ bản React (đóng góp)
/**
 * SERVER TẠI MÁY (§4.5 "Phục vụ đúng hợp đồng POS Local API trên 127.0.0.1; React dùng lại nguyên").
 *
 * Gốc API: `/wp-json/tgs-pos/v1` (đúng đường React gọi khi shop nguồn `local` — api/client.ts WP_POS_BASE) và `/api/v1/m` (gốc module pos).
 * Tập con đủ bán tiền mặt:
 *   GET  /pos/bootstrap · /pos/catalog/snapshot · /pos/catalog/search · /pos/stock · /pos/shifts/current · /pos/promotions · /pos/promo/limits
 *        /pos/customers (rỗng) · /pos/customers/lookup (null)
 *   POST /pos/orders · /pos/sequences/reserve · /pos/shifts/open · /pos/shifts/close
 * Riêng máy: POST /api/v1/auth/wp-sso (phiên tại máy cho React, chưa có PIN), GET /desktop/status, POST /desktop/sync, POST /desktop/print/<id>.
 * Bản React: /pos/* lấy từ react/dist (bản dựng hybrid), trang vào được chèn window.__POS_BOOT__ (sourceMode `local`, gốc API = máy).
 *
 * An toàn: chỉ nghe 127.0.0.1; từ chối Host lạ (chống DNS rebinding) và Origin khác chính máy (trang web khác không gửi lệnh được).
 */
import { existsSync, readFileSync, statSync } from 'node:fs'
import { createServer, type IncomingMessage, type Server, type ServerResponse } from 'node:http'
import type { AddressInfo } from 'node:net'
import { extname, join, normalize, sep } from 'node:path'
import { randomUUID } from 'node:crypto'
import { type Db, isoUtc } from './db'
import { type ApiReq, type ApiRes, bodyObject, fail, ok, sha256 } from './http'
import { allProducts, cashier, catalogVersion, promoDefs, promotionsVersion, searchProducts, shopSettings, stockRows } from './master'
import { createOrder } from './orders'
import type { Printer } from './printer'
import { POOL_LOW, earliestExpiry, unusedCodes } from './sequence'
import { currentShift, restClose, restCurrent, restOpen, shiftRef } from './shift'
import { outboxState, pullMaster, pushOutbox, refillCodes } from './sync'
import type { WpClient } from './wp'

export const API_PREFIXES = ['/wp-json/tgs-pos/v1', '/api/v1/m'] as const

export type AppOptions = {
  db: Db
  /** Thư mục bản dựng React (react/dist). Không có → chỉ API. */
  reactDist?: string
  wp?: WpClient | null
  printer?: Printer | null
  /** Lệch giờ cửa hàng so với UTC (phút), mặc định +07:00. */
  tzOffsetMin?: number
  now?: () => Date
}

export type LocalServer = {
  server: Server
  port: number
  origin: string
  close: () => Promise<void>
  /** Một lượt đồng bộ (kéo dữ liệu chủ nếu cần, đẩy hộp thư đi, xin thêm số). */
  syncOnce: (opts?: { pull?: boolean }) => Promise<Record<string, unknown>>
  state: { online: boolean; lastSync: string | null; lastError: string | null; lastPull?: unknown }
}

const MIME: Record<string, string> = {
  '.html': 'text/html; charset=utf-8', '.js': 'text/javascript; charset=utf-8', '.css': 'text/css; charset=utf-8', '.svg': 'image/svg+xml',
  '.png': 'image/png', '.jpg': 'image/jpeg', '.webp': 'image/webp', '.json': 'application/json; charset=utf-8', '.woff2': 'font/woff2', '.ico': 'image/x-icon',
}

/** Ngày + giờ + thứ theo giờ cửa hàng. */
export function shopClock(now: Date, offsetMin: number): { date: string; time: string; weekday: number } {
  const t = new Date(now.getTime() + offsetMin * 60_000)
  const iso = t.toISOString()
  const wd = t.getUTCDay()
  return { date: iso.slice(0, 10), time: iso.slice(11, 16), weekday: wd === 0 ? 7 : wd }
}

export async function startLocalServer(opts: AppOptions & { port?: number; host?: string }): Promise<LocalServer> {
  const { db } = opts
  const offset = opts.tzOffsetMin ?? 420
  const now = opts.now ?? (() => new Date())
  const state: LocalServer['state'] = { online: false, lastSync: null, lastError: null }
  let origin = ''
  const today = () => shopClock(now(), offset).date

  const sessionToken = `may-${randomUUID()}`

  function idem(route: string, req: ApiReq, run: () => ApiRes): ApiRes {
    const key = String(req.headers['idempotency-key'] ?? '').trim().slice(0, 100)
    if (!key) return run()
    const hash = sha256(req.rawBody)
    const row = db.prepare('SELECT request_hash, status, response FROM idempotency WHERE route = ? AND idem_key = ?').get(route, key) as { request_hash: string; status: number; response: string } | undefined
    if (row) {
      if (row.request_hash !== hash) return fail('IDEMPOTENCY_CONFLICT', 'Khoá gửi lại đã dùng cho yêu cầu khác.', 409)
      return { status: 200, body: JSON.parse(row.response), headers: { 'Idempotent-Replayed': 'true', 'Cache-Control': 'no-store' } }
    }
    const res = run()
    if (res.status >= 200 && res.status < 300) {
      db.prepare('INSERT OR IGNORE INTO idempotency (idem_key, route, request_hash, status, response, created_at) VALUES (?, ?, ?, ?, ?, ?)').run(key, route, hash, res.status, JSON.stringify(res.body), isoUtc(now()))
    }
    return res
  }

  function bootstrap(): ApiRes {
    const s = shopSettings(db)
    const shift = currentShift(db)
    const day = today()
    const u = cashier(db)
    return ok({
      branch: s.branch,
      user: { id: u.id.replace(/^user:/, ''), name: u.name, roles: [] },
      menu: s.menu,
      paymentMethods: s.paymentMethods,
      exportReasons: s.exportReasons,
      saleSources: s.saleSources,
      minTotal: s.minTotal,
      returnPolicy: s.returnPolicy,
      openShift: shift ? shiftRef(shift) : s.requireOpenShift ? null : { id: `ngay-${day}`, openedAt: `${day}T00:00:00+07:00` },
      requireOpenShift: s.requireOpenShift,
      reservedCodes: { sale: unusedCodes(db, now()).slice(0, 1000) },
      coreVersion: '',
      catalogVersion: catalogVersion(db),
      promotionsVersion: promotionsVersion(db),
      warehouses: s.warehouses,
      codeFormat: s.codeFormat,
      manualPromo: s.manualPromo,
      features: s.features,
      receipt: s.receipt,
      sources: { setting: 'desktop', returnPolicy: 'desktop', gift: 'desktop', payment: 'desktop', channel: 'desktop', source: 'desktop-local', catalog: 'desktop' },
    })
  }

  function reserve(req: ApiReq): ApiRes {
    const body = bodyObject(req) ?? {}
    const kind = typeof body.kind === 'string' ? body.kind : 'sale'
    if (kind !== 'sale') return fail('VALIDATION_ERROR', 'Máy tính chưa cấp số phiếu hoàn.', 422, { field: 'kind' })
    const codes = unusedCodes(db, now())
    if (!codes.length) return fail('POS_CODE_POOL_EMPTY', 'Máy chưa có số phiếu WP cấp — nối mạng để máy xin số.', 409)
    // Còn ít số mà đang có mạng → xin thêm ở nền (không chờ).
    if (codes.length < POOL_LOW && opts.wp && state.online) void refillCodes(db, opts.wp, today()).catch(() => undefined)
    return ok({ kind: 'sale', codes: codes.slice(0, 1000), expiresAt: earliestExpiry(db, now()) })
  }

  async function syncOnce(o: { pull?: boolean } = {}): Promise<Record<string, unknown>> {
    const wp = opts.wp
    if (!wp) return { ok: false, error: 'Chưa khai WP' }
    const out: Record<string, unknown> = {}
    try {
      state.online = await wp.ping()
      if (!state.online) {
        state.lastError = 'WP không trả lời'
        out.offline = true
      } else {
        // Kéo dữ liệu chủ khi được yêu cầu hoặc lần kéo trước chưa được (máy mới / WP vừa có lại).
        if (o.pull || (state.lastPull as { ok?: boolean } | undefined)?.ok !== true) state.lastPull = out.pull = await pullMaster(db, wp)
        // Đẩy đơn trước, rồi mới xin số (WP chỉ cấp dải mới khi số chưa dùng của máy ở WP còn ít).
        out.push = await pushOutbox(db, wp, now)
        out.codes = await refillCodes(db, wp, today())
        state.lastError = null
      }
    } catch (e) {
      state.online = false
      state.lastError = String((e as Error).message ?? e)
      out.error = state.lastError
    }
    state.lastSync = isoUtc(now())
    return out
  }

  function route(req: ApiReq): ApiRes | null {
    const { method, path } = req
    if (method === 'GET') {
      switch (path) {
        case '/pos/bootstrap': return bootstrap()
        case '/pos/catalog/snapshot': return ok({ items: allProducts(db), version: catalogVersion(db), cursor: catalogVersion(db) })
        case '/pos/catalog/search': return ok(searchProducts(db, req.query.get('q') ?? ''))
        case '/pos/stock': {
          const skus = (req.query.get('skus') ?? '').split(',').map((s) => s.trim()).filter(Boolean).slice(0, 1000)
          return ok(stockRows(db, skus, req.query.get('scope') === 'gift' ? 'gift' : 'sale'))
        }
        case '/pos/shifts/current': return restCurrent(db)
        case '/pos/promotions': {
          const s = shopSettings(db)
          return ok({ items: promoDefs(db), classes: null, lots: null, availability: {}, limits: [], version: promotionsVersion(db), branch: s.branch.code, today: today(), syncedAt: null })
        }
        case '/pos/promo/limits': return ok({ items: [] })
        case '/pos/customers': return ok([])
        case '/pos/customers/lookup': return ok(null)
        default: return null
      }
    }
    if (method === 'POST') {
      switch (path) {
        case '/pos/orders': return createOrder(db, req, {
          online: () => state.online,
          clock: () => shopClock(now(), offset),
          now,
          afterWrite: (o) => opts.printer?.print(o as unknown as Parameters<Printer['print']>[0]),
        })
        case '/pos/sequences/reserve': return idem('reserve', req, () => reserve(req))
        case '/pos/shifts/open': return idem('shift-open', req, () => restOpen(db, req, today(), now()))
        case '/pos/shifts/close': return idem('shift-close', req, () => restClose(db, req, now()))
        default: return null
      }
    }
    return null
  }

  function bootHtml(): string | null {
    if (!opts.reactDist) return null
    const file = join(opts.reactDist, 'index.html')
    if (!existsSync(file)) return null
    const s = shopSettings(db)
    const u = cashier(db)
    const boot = {
      basename: '/pos',
      apiBase: `${origin}/api/v1/m`,
      ticket: 'may-tinh',
      branchCode: s.branch.code,
      wpRest: `${origin}/wp-json/`,
      wpNonce: 'a1b2c3d4',
      ajaxUrl: `${origin}/wp-admin/admin-ajax.php`,
      sourceMode: 'local',
      storeName: s.branch.name,
      cashierName: u.name,
      strictInbound: true,
      einvoice: false,
    }
    const tag = `<script>window.__POS_BOOT__=${JSON.stringify(boot).replace(/</g, '\\u003c')};</script>`
    return readFileSync(file, 'utf8').replace('<head>', `<head>${tag}`).replace(/(src|href)="\.\//g, '$1="/pos/')
  }

  function serveStatic(urlPath: string, res: ServerResponse): boolean {
    if (!opts.reactDist || !urlPath.startsWith('/pos')) return false
    const rel = decodeURIComponent(urlPath.replace(/^\/pos\/?/, ''))
    const root = normalize(opts.reactDist)
    const file = normalize(join(root, rel))
    if (rel && (file === root || file.startsWith(root + sep)) && existsSync(file) && statSync(file).isFile() && !rel.endsWith('index.html')) {
      res.writeHead(200, { 'Content-Type': MIME[extname(file)] ?? 'application/octet-stream', 'Cache-Control': rel.startsWith('assets/') ? 'max-age=31536000, immutable' : 'no-cache' })
      res.end(readFileSync(file))
      return true
    }
    if (extname(rel) && rel !== 'index.html') return false
    const html = bootHtml()
    if (!html) return false
    res.writeHead(200, { 'Content-Type': MIME['.html']!, 'Cache-Control': 'no-store' })
    res.end(html)
    return true
  }

  const send = (res: ServerResponse, r: ApiRes) => {
    res.writeHead(r.status, { 'Content-Type': 'application/json; charset=utf-8', ...(r.headers ?? {}) })
    res.end(JSON.stringify(r.body))
  }

  async function readBody(req: IncomingMessage): Promise<string> {
    const chunks: Buffer[] = []
    let size = 0
    for await (const c of req) {
      size += (c as Buffer).length
      if (size > 2_000_000) throw new Error('too-large')
      chunks.push(c as Buffer)
    }
    return Buffer.concat(chunks).toString('utf8')
  }

  async function handle(req: IncomingMessage, res: ServerResponse): Promise<void> {
    const host = String(req.headers.host ?? '')
    const port = (server.address() as AddressInfo | null)?.port
    if (host !== `127.0.0.1:${port}` && host !== `localhost:${port}`) return send(res, fail('FORBIDDEN_HOST', 'Host không hợp lệ.', 403))
    const org = req.headers.origin
    if (org && org !== origin && org !== `http://localhost:${port}`) return send(res, fail('FORBIDDEN_ORIGIN', 'Nguồn gọi không phải máy bán.', 403))
    const url = new URL(req.url ?? '/', origin)
    const method = (req.method ?? 'GET').toUpperCase()
    let raw = ''
    if (method === 'POST') {
      try {
        raw = await readBody(req)
      } catch {
        return send(res, fail('VALIDATION_ERROR', 'Thân yêu cầu quá lớn.', 413))
      }
    }
    let body: unknown = null
    try {
      body = raw ? JSON.parse(raw) : null
    } catch {
      body = null
    }
    const headers = Object.fromEntries(Object.entries(req.headers).map(([k, v]) => [k.toLowerCase(), Array.isArray(v) ? v.join(',') : String(v ?? '')]))
    const p = url.pathname

    // Phiên tại máy cho React (vé WP → phiên Core ở bản trình duyệt). Bản thử: một phiên cố định; PIN thu ngân là việc sau.
    if (method === 'POST' && p === '/api/v1/auth/wp-sso') {
      const u = cashier(db)
      return send(res, ok({ token: sessionToken, user: { id: u.id, email: '', fullName: u.name, role: 'cashier', permissions: ['pos:sell'] } }))
    }
    if (method === 'GET' && p === '/api/v1/auth/me') {
      const u = cashier(db)
      return send(res, ok({ id: u.id, email: '', fullName: u.name, role: 'cashier', permissions: ['pos:sell'] }))
    }
    if (method === 'GET' && p === '/wp-admin/admin-ajax.php' && url.searchParams.get('action') === 'rest-nonce') {
      res.writeHead(200, { 'Content-Type': 'text/plain' })
      return void res.end('a1b2c3d4')
    }
    if (p === '/desktop/status' && method === 'GET') {
      return send(res, ok({ ...state, outbox: outboxState(db), codesLeft: unusedCodes(db, now()).length, branch: shopSettings(db).branch.code, catalogVersion: catalogVersion(db) }))
    }
    if (p === '/desktop/sync' && method === 'POST') return send(res, ok(await syncOnce({ pull: !!(body as { pull?: unknown } | null)?.pull })))
    const pm = /^\/desktop\/print\/([0-9a-f-]{8,64})$/i.exec(p)
    if (pm && method === 'POST') {
      const row = db.prepare('SELECT response FROM local_orders WHERE order_id = ?').get(pm[1]!) as { response: string } | undefined
      if (!row) return send(res, fail('NOT_FOUND', 'Không có đơn.', 404))
      if (!opts.printer) return send(res, fail('NO_PRINTER', 'Chưa khai máy in.', 409))
      return send(res, ok({ file: opts.printer.print((JSON.parse(row.response) as { order: Parameters<Printer['print']>[0] }).order) }))
    }

    for (const prefix of API_PREFIXES) {
      if (p === prefix || p.startsWith(`${prefix}/`)) {
        const apiReq: ApiReq = { method, path: p.slice(prefix.length) || '/', query: url.searchParams, headers, body, rawBody: raw }
        const branch = (headers['x-branch'] ?? '').trim()
        if (branch && branch.toUpperCase() !== shopSettings(db).branch.code.toUpperCase()) {
          return send(res, fail('POS-AUTH-FORBIDDEN_BRANCH', 'Mã chi nhánh không phải của cửa hàng đang mở.', 403))
        }
        let r: ApiRes | null
        try {
          r = route(apiReq)
        } catch (e) {
          r = fail('POS_DESKTOP_ERROR', `Lỗi máy: ${String((e as Error).message ?? e).slice(0, 300)}`, 500)
        }
        return send(res, r ?? fail('NOT_AVAILABLE_ON_DESKTOP', 'Chức năng này chưa có ở app máy tính (bản thử).', 404))
      }
    }
    if (method === 'GET' && serveStatic(p, res)) return
    if (method === 'GET' && p === '/') {
      res.writeHead(302, { Location: '/pos/' })
      return void res.end()
    }
    send(res, fail('NOT_FOUND', 'Không có đường này.', 404))
  }

  const server = createServer((req, res) => {
    handle(req, res).catch((e: unknown) => {
      if (!res.headersSent) send(res, fail('POS_DESKTOP_ERROR', String((e as Error).message ?? e).slice(0, 300), 500))
    })
  })
  await new Promise<void>((resolve, reject) => {
    server.once('error', reject)
    server.listen(opts.port ?? 0, opts.host ?? '127.0.0.1', () => resolve())
  })
  const port = (server.address() as AddressInfo).port
  origin = `http://127.0.0.1:${port}`
  return {
    server,
    port,
    origin,
    state,
    syncOnce,
    close: () => new Promise<void>((resolve) => server.close(() => resolve())),
  }
}
