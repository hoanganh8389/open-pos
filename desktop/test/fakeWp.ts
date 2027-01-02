// [2027-01-02 Võ Hoàng] G11 bước 2 — WP giả dùng chung cho test: ghép máy bằng mã một lần → token thiết bị, thu hồi, xin số, nhận đơn không trùng (đóng góp)
import { createServer, type Server } from 'node:http'
import type { AddressInfo } from 'node:net'
import { BR, codes, PRODUCTS } from './helpers'

/** Token mặc định của máy MAY-A1 (test không qua bước ghép). */
export const TOKEN_A1 = 'tgsd_thu-may-a1-khong-phai-bi-mat'

export type FakeWp = ReturnType<typeof fakeWp>

/**
 * WP giả theo hợp đồng TGS_POS_Device_Token + POS Local API: POST /desktop/pair đổi mã (một lần) lấy token; route /pos/* đòi
 * X-TGS-Device-Token + X-Device-Id đúng máy; token bị thu hồi → 401 POS_DEVICE_REVOKED. Đơn khoá theo id (gửi lại → 200 bản cũ).
 */
export function fakeWp(opts: { dropFirstOrderResponse?: boolean; reject?: Set<string> } = {}) {
  const orders = new Map<string, { code: string; body: Record<string, unknown> }>()
  const posts: string[] = []
  /** token → { device, revoked } */
  const tokens = new Map<string, { device: string; revoked: boolean }>([[TOKEN_A1, { device: 'MAY-A1', revoked: false }]])
  /** mã ghép (chuẩn hoá) → đã dùng */
  const pairCodes = new Map<string, boolean>()
  const seenHeaders: Record<string, string | undefined>[] = []
  let dropped = false
  let next = 20001
  let seq = 0
  const server: Server = createServer((req, res) => {
    let raw = ''
    req.on('data', (c) => (raw += c))
    req.on('end', () => {
      const url = new URL(req.url ?? '/', 'http://x')
      const json = (status: number, body: unknown, headers: Record<string, string> = {}) => {
        res.writeHead(status, { 'Content-Type': 'application/json', ...headers })
        res.end(JSON.stringify(body))
      }
      const p = url.pathname.replace('/shop/wp-json/tgs-pos/v1', '')
      if (p === '' || p === '/') return json(200, { namespace: 'tgs-pos/v1' })
      if (p === '/desktop/pair' && req.method === 'POST') {
        const b = JSON.parse(raw || '{}') as { code?: string; deviceId?: string }
        const norm = String(b.code ?? '').toUpperCase().replace(/[^0-9A-Z]/g, '')
        if (!pairCodes.has(norm) || pairCodes.get(norm)) return json(401, { code: 'POS_DEVICE_CODE_INVALID', message: 'Mã ghép sai, đã dùng hoặc hết hạn.', data: { status: 401 } })
        pairCodes.set(norm, true)
        for (const t of tokens.values()) if (t.device === b.deviceId) t.revoked = true
        const token = `tgsd_gia-${++seq}-${norm.toLowerCase()}`
        tokens.set(token, { device: String(b.deviceId), revoked: false })
        return json(201, { ok: true, data: { token, deviceId: b.deviceId, branch: BR, user: { id: 7, name: 'Thu ngân WP' } } })
      }
      seenHeaders.push({ cookie: req.headers.cookie, nonce: req.headers['x-wp-nonce'] as string | undefined, token: req.headers['x-tgs-device-token'] as string | undefined })
      const t = tokens.get(String(req.headers['x-tgs-device-token'] ?? ''))
      if (!t) return json(401, { code: req.headers['x-tgs-device-token'] ? 'POS_DEVICE_TOKEN_INVALID' : 'rest_forbidden', data: { status: 401 } })
      if (t.revoked) return json(401, { code: 'POS_DEVICE_REVOKED', message: 'Máy này đã bị thu hồi quyền bán.', data: { status: 401 } })
      if (t.device !== req.headers['x-device-id']) return json(403, { code: 'POS_DEVICE_MISMATCH', data: { status: 403 } })
      if (p === '/pos/bootstrap') return json(200, { ok: true, data: { branch: { code: BR, name: 'Shop WP', taxCode: '', address: '' }, user: { id: '7', name: 'Thu ngân WP' }, paymentMethods: [{ code: 'TM', name: 'Tiền mặt', kind: 'cash' }], requireOpenShift: true, minTotal: 0, reservedCodes: { sale: [] } } })
      if (p === '/pos/catalog/snapshot') return json(200, { ok: true, data: { items: PRODUCTS, version: 'wp-1' } })
      if (p === '/pos/stock') return json(200, { ok: true, data: (url.searchParams.get('skus') ?? '').split(',').map((sku) => ({ sku, available: 50, held: 0 })) })
      if (p === '/pos/promotions') return json(200, { ok: true, data: { items: [], version: '' } })
      if (p === '/pos/sequences/reserve') {
        const c = codes(next, 200)
        next += 200
        return json(200, { ok: true, data: { kind: 'sale', codes: c, expiresAt: '2099-01-01T00:00:00Z' } })
      }
      if (p === '/pos/orders' && req.method === 'POST') {
        const b = JSON.parse(raw) as Record<string, unknown>
        const id = String(b.id)
        posts.push(id)
        if (opts.reject?.has(id)) return json(422, { ok: false, error: { code: 'PRICE_CHANGED', message: 'Giá đổi' } })
        const had = orders.get(id)
        if (had) return json(200, { ok: true, data: { order: { id, code: had.code } } }, { 'Idempotent-Replayed': 'true' })
        orders.set(id, { code: String(b.reservedCode), body: b })
        if (opts.dropFirstOrderResponse && !dropped) {
          dropped = true
          return void res.socket?.destroy()
        }
        return json(201, { ok: true, data: { order: { id, code: String(b.reservedCode) } } })
      }
      json(404, { ok: false, error: { code: 'NOT_FOUND' } })
    })
  })
  return {
    orders,
    posts,
    seenHeaders,
    /** Quản trị cấp mã ghép (dạng XXXXX-XXXXX). */
    issueCode: (code: string) => pairCodes.set(code.toUpperCase().replace(/[^0-9A-Z]/g, ''), false),
    /** Quản trị thu hồi mọi token của máy. */
    revokeDevice: (device: string) => {
      for (const t of tokens.values()) if (t.device === device) t.revoked = true
    },
    listen: (port = 0) => new Promise<number>((r) => server.listen(port, '127.0.0.1', () => r((server.address() as AddressInfo).port))),
    close: () => new Promise<void>((r) => server.close(() => r())),
  }
}
