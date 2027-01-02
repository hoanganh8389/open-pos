// [2027-01-02 Võ Hoàng] G11 — server tại máy trên 127.0.0.1: tập con POS Local API (cùng đường dẫn / khuôn WP) + phục vụ bản React (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — ghép máy bằng mã một lần (token thiết bị), máy bị thu hồi chặn bán mới, PIN khoá máy, chọn bảng mã in (đóng góp)
/**
 * SERVER TẠI MÁY (§4.5 "Phục vụ đúng hợp đồng POS Local API trên 127.0.0.1; React dùng lại nguyên").
 *
 * Gốc API: `/wp-json/tgs-pos/v1` (đúng đường React gọi khi shop nguồn `local` — api/client.ts WP_POS_BASE) và `/api/v1/m` (gốc module pos).
 * Tập con đủ bán tiền mặt:
 *   GET  /pos/bootstrap · /pos/catalog/snapshot · /pos/catalog/search · /pos/stock · /pos/shifts/current · /pos/promotions · /pos/promo/limits
 *        /pos/customers (rỗng) · /pos/customers/lookup (null)
 *   POST /pos/orders · /pos/sequences/reserve · /pos/shifts/open · /pos/shifts/close
 * Riêng máy: POST /api/v1/auth/wp-sso (phiên tại máy cho React), GET /desktop/status, POST /desktop/sync, POST /desktop/print/<id>,
 *   POST /desktop/pair (ghép máy), /desktop/unlock · /desktop/lock · /desktop/pin (PIN), /desktop/printer · /desktop/print-test (in),
 *   trang /desktop/ui/{pair,unlock,settings} (ui.ts). GET / đưa về trang đúng: chưa ghép → ghép; khoá → mở khoá; còn lại → /pos/.
 * Máy bị thu hồi (WP 401 POS_DEVICE_REVOKED): ngừng gọi WP, ghi đơn / xin số trả 409 POS_DEVICE_REVOKED, hộp thư đi giữ nguyên.
 * Máy có PIN và đang khoá: API bán trả 423 POS_LOCKED, trang /pos/ chuyển về trang mở khoá.
 * Bản React: /pos/* lấy từ react/dist (bản dựng hybrid), trang vào được chèn window.__POS_BOOT__ (sourceMode `local`, gốc API = máy).
 *
 * An toàn: chỉ nghe 127.0.0.1; từ chối Host lạ (chống DNS rebinding) và Origin khác chính máy (trang web khác không gửi lệnh được).
 */
import { existsSync, readFileSync, statSync } from 'node:fs'
import { createServer, type IncomingMessage, type Server, type ServerResponse } from 'node:http'
import type { AddressInfo } from 'node:net'
import { extname, join, normalize, sep } from 'node:path'
import { randomUUID } from 'node:crypto'
import { type Db, getSetting, isoUtc, setSetting } from './db'
import { type ApiReq, type ApiRes, bodyObject, fail, ok, sha256 } from './http'
import { allProducts, cashier, catalogVersion, promoDefs, promotionsVersion, searchProducts, shopSettings, stockRows } from './master'
import { loadLink, markRevoked, pairAndSave } from './device'
import { createOrder } from './orders'
import { checkPin, clearPin, hasPin, LOCK_MS, setPin, validPin } from './pin'
import { PRINT_ENCODINGS, type Printer, type PrintEncoding, type PrintOptions } from './printer'
import { plainBox, type SecretBox } from './secrets'
import { POOL_LOW, earliestExpiry, unusedCodes } from './sequence'
import { currentShift, restClose, restCurrent, restOpen, shiftRef } from './shift'
import { outboxState, pullMaster, pushOutbox, refillCodes } from './sync'
import type { WpClient } from './wp'
import { pairPage, settingsPage, unlockPage } from './ui'

export const API_PREFIXES = ['/wp-json/tgs-pos/v1', '/api/v1/m'] as const

export type AppOptions = {
  db: Db
  /** Thư mục bản dựng React (react/dist). Không có → chỉ API. */
  reactDist?: string
  wp?: WpClient | null
  printer?: Printer | null
  /** Hộp niêm phong token thiết bị (Electron: safeStorage). Mặc định plainBox (chỉ cho máy dev / test). */
  box?: SecretBox
  /** Mã máy (WP cấp dải số theo mã này; token gắn mã này). */
  deviceId?: string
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
  state: { online: boolean; lastSync: string | null; lastError: string | null; lastPull?: unknown; locked: boolean }
  /** WP đang dùng (đổi sau khi ghép máy). */
  wp: () => WpClient | null
}

/** Cấu hình in của máy (settings `printer`). */
export function printOptions(db: Db): PrintOptions {
  return getSetting<PrintOptions>(db, 'printer', {})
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
  const state: LocalServer['state'] = { online: false, lastSync: null, lastError: null, locked: hasPin(db) }
  const box = opts.box ?? plainBox
  const deviceId = opts.deviceId ?? getSetting<string>(db, 'deviceId', '')
  let wpClient: WpClient | null = opts.wp ?? null
  const watchRevoke = (wp: WpClient | null) => {
    if (wp) wp.onRevoked = (code) => markRevoked(db, code)
  }
  watchRevoke(wpClient)
  const revokedCode = () => wpClient?.revoked ?? loadLink(db)?.revoked?.code ?? null
  const revokedFail = (code: string) => fail('POS_DEVICE_REVOKED', `Máy đã bị thu hồi quyền bán (${code}). Nhờ quản trị cửa hàng cấp mã ghép mới; đơn chưa gửi vẫn nằm ở máy.`, 409)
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
    if (codes.length < POOL_LOW && wpClient && !wpClient.revoked && state.online) void refillCodes(db, wpClient, today()).catch(() => undefined)
    return ok({ kind: 'sale', codes: codes.slice(0, 1000), expiresAt: earliestExpiry(db, now()) })
  }

  async function syncOnce(o: { pull?: boolean } = {}): Promise<Record<string, unknown>> {
    const wp = wpClient
    if (!wp) return { ok: false, error: 'Máy chưa ghép với cửa hàng' }
    const out: Record<string, unknown> = {}
    if (wp.revoked) return { ok: false, revoked: wp.revoked }
    try {
      state.online = await wp.ping()
      if (!state.online) {
        state.lastError = 'WP không trả lời'
        out.offline = true
      } else {
        // Kéo dữ liệu chủ khi được yêu cầu hoặc lần kéo trước chưa được (máy mới / WP vừa có lại).
        if (o.pull || (state.lastPull as { ok?: boolean } | undefined)?.ok !== true) state.lastPull = out.pull = await pullMaster(db, wp)
        // Đẩy đơn trước, rồi mới xin số (WP chỉ cấp dải mới khi số chưa dùng của máy ở WP còn ít).
        if (!wp.revoked) out.push = await pushOutbox(db, wp, now)
        if (!wp.revoked) out.codes = await refillCodes(db, wp, today())
        state.lastError = wp.revoked ? `Máy đã bị thu hồi (${wp.revoked})` : null
        if (wp.revoked) out.revoked = wp.revoked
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
        case '/pos/orders': if (revokedCode()) return revokedFail(revokedCode()!)
          return createOrder(db, req, {
          online: () => state.online,
          clock: () => shopClock(now(), offset),
          now,
          afterWrite: (o) => opts.printer?.print(o as unknown as Parameters<Printer['print']>[0]),
        })
        case '/pos/sequences/reserve': if (revokedCode()) return revokedFail(revokedCode()!)
          return idem('reserve', req, () => reserve(req))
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

    // Trang riêng của máy + điều hướng đầu vào.
    const html = (h: string) => {
      res.writeHead(200, { 'Content-Type': MIME['.html']!, 'Cache-Control': 'no-store' })
      res.end(h)
    }
    const redirect = (to: string) => {
      res.writeHead(302, { Location: to, 'Cache-Control': 'no-store' })
      res.end()
    }
    if (method === 'GET') {
      if (p === '/desktop/ui/pair') return html(pairPage())
      if (p === '/desktop/ui/unlock') return html(unlockPage())
      if (p === '/desktop/ui/settings') return state.locked ? redirect('/desktop/ui/unlock') : html(settingsPage())
      if (p === '/') return redirect(state.locked ? '/desktop/ui/unlock' : !wpClient || revokedCode() ? (allProducts(db).length && !revokedCode() ? '/pos/' : '/desktop/ui/pair') : '/pos/')
    }
    if (p === '/desktop/status' && method === 'GET') {
      const link = loadLink(db)
      return send(res, ok({
        ...state, outbox: outboxState(db), codesLeft: unusedCodes(db, now()).length, branch: shopSettings(db).branch.code, catalogVersion: catalogVersion(db),
        deviceId, paired: !!wpClient, siteUrl: link?.siteUrl ?? null, revoked: revokedCode() ? { code: revokedCode() } : null, hasPin: hasPin(db),
        hasCatalog: allProducts(db).length > 0, printer: printOptions(db),
      }))
    }
    if (p === '/desktop/unlock' && method === 'POST') {
      const c = checkPin(db, (body as { pin?: unknown } | null)?.pin, now().getTime())
      if (c.ok) {
        state.locked = false
        return send(res, ok({ locked: false }))
      }
      if (c.code === 'PIN_NOT_SET') {
        state.locked = false
        return send(res, ok({ locked: false }))
      }
      if (c.code === 'PIN_LOCKED') return send(res, fail('POS_PIN_LOCKED', `Sai PIN quá nhiều lần. Thử lại sau ${Math.ceil((c.until - now().getTime()) / 60000)} phút.`, 423, { until: new Date(c.until).toISOString() }))
      return send(res, fail('POS_PIN_WRONG', `Sai PIN. Còn ${c.left} lần thử trước khi khoá ${LOCK_MS / 60000} phút.`, 401, { left: c.left }))
    }
    // Từ đây trở xuống: máy có PIN mà đang khoá → chặn (API bán, in, ghép, cài đặt).
    if (state.locked && (p.startsWith('/desktop/') || p.startsWith('/api/') || p.startsWith('/wp-json/') || p.startsWith('/wp-admin/'))) {
      return send(res, fail('POS_LOCKED', 'Máy đang khoá — nhập PIN để mở.', 423))
    }
    if (p === '/desktop/lock' && method === 'POST') {
      if (!hasPin(db)) return send(res, fail('POS_PIN_NOT_SET', 'Máy chưa đặt PIN.', 409))
      state.locked = true
      return send(res, ok({ locked: true }))
    }
    if (p === '/desktop/pin' && method === 'POST') {
      const b = (body ?? {}) as { pin?: unknown; currentPin?: unknown; clear?: unknown }
      if (hasPin(db)) {
        const c = checkPin(db, b.currentPin, now().getTime())
        if (!c.ok) return send(res, c.code === 'PIN_LOCKED' ? fail('POS_PIN_LOCKED', 'Sai PIN quá nhiều lần, máy khoá.', 423) : fail('POS_PIN_WRONG', 'PIN hiện tại không đúng.', 401))
      }
      if (b.clear === true) {
        clearPin(db)
        return send(res, ok({ hasPin: false }))
      }
      if (!validPin(b.pin)) return send(res, fail('VALIDATION_ERROR', 'PIN phải 4–8 chữ số.', 422, { field: 'pin' }))
      setPin(db, b.pin)
      return send(res, ok({ hasPin: true }))
    }
    if (p === '/desktop/pair' && method === 'POST') {
      const b = (body ?? {}) as { siteUrl?: unknown; code?: unknown; deviceName?: unknown; pin?: unknown }
      if (typeof b.siteUrl !== 'string' || typeof b.code !== 'string' || !b.code.trim()) return send(res, fail('VALIDATION_ERROR', 'Cần địa chỉ cửa hàng và mã ghép.', 422))
      if (b.pin !== undefined && !validPin(b.pin)) return send(res, fail('VALIDATION_ERROR', 'PIN phải 4–8 chữ số.', 422, { field: 'pin' }))
      if (!deviceId) return send(res, fail('POS_DESKTOP_ERROR', 'Máy chưa có mã máy.', 500))
      let paired: Awaited<ReturnType<typeof pairAndSave>>
      try {
        paired = await pairAndSave(db, box, b.siteUrl, b.code, deviceId, typeof b.deviceName === 'string' ? b.deviceName.slice(0, 100) : '')
      } catch (e) {
        const err = e as Error & { code?: string; status?: number }
        return send(res, fail(err.code ?? 'POS_PAIR_FAILED', err.message.replace(/^[A-Z_]+: /, '') || 'Không ghép được.', err.status && err.status >= 400 && err.status < 500 ? err.status : 502))
      }
      wpClient = paired.wp
      watchRevoke(wpClient)
      if (typeof b.pin === 'string') setPin(db, b.pin)
      state.lastPull = undefined
      const sync = await syncOnce({ pull: true })
      return send(res, ok({ branch: paired.link.branch, cashier: paired.link.cashier, sync }))
    }
    if (p === '/desktop/printer' && method === 'POST') {
      const b = (body ?? {}) as { encoding?: unknown; codePage?: unknown }
      if (!PRINT_ENCODINGS.includes(b.encoding as PrintEncoding)) return send(res, fail('VALIDATION_ERROR', 'Cách in không hợp lệ.', 422, { field: 'encoding' }))
      const cp = b.codePage === null || b.codePage === undefined || b.codePage === '' ? undefined : Number(b.codePage)
      if (cp !== undefined && !(Number.isInteger(cp) && cp >= 0 && cp <= 255)) return send(res, fail('VALIDATION_ERROR', 'Số bảng mã 0–255.', 422, { field: 'codePage' }))
      const v: PrintOptions = { encoding: b.encoding as PrintEncoding, ...(cp !== undefined ? { codePage: cp } : {}) }
      setSetting(db, 'printer', v)
      return send(res, ok(v))
    }
    if (p === '/desktop/print-test' && method === 'POST') {
      if (!opts.printer) return send(res, fail('NO_PRINTER', 'Chưa khai máy in.', 409))
      const s = shopSettings(db)
      return send(res, ok({ file: opts.printer.print({
        code: 'IN-THU', createdAt: isoUtc(now()), total: 0, subtotal: 0, taxTotal: 0, cashier: cashier(db).name, branch: { name: s.branch.name },
        lines: [{ name: 'Dòng thử: Sữa bột Việt Nam ăn dặm — đủ dấu ắ ặ ổ ữ Đ', unitName: 'Hộp', unitQty: 1, unitPrice: 0, amount: 0, taxAmount: 0 }],
      }) }))
    }
    // Phiên tại máy cho React (vé WP → phiên Core ở bản trình duyệt): một phiên cố định; khoá máy bằng PIN ở trên.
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
    // Máy khoá: trang vào React (không phải tệp tĩnh) → trang mở khoá.
    if (method === 'GET' && state.locked && p.startsWith('/pos') && !/\.[a-z0-9]+$/i.test(p)) return redirect('/desktop/ui/unlock')
    if (method === 'GET' && serveStatic(p, res)) return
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
    wp: () => wpClient,
    close: () => new Promise<void>((resolve) => server.close(() => resolve())),
  }
}
