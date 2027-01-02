// [2027-01-02 Võ Hoàng] G11 — bán lúc mất mạng rồi đẩy hộp thư đi lên WP giả: đủ đơn, không trùng khi mất phản hồi giữa chừng, lỗi nghiệp vụ giữ lại (đóng góp)
import { createServer, type Server } from 'node:http'
import type { AddressInfo } from 'node:net'
import { afterEach, describe, expect, it } from 'vitest'
import { pullMaster, pushOutbox, refillCodes } from '../src/server/sync'
import { WpClient } from '../src/server/wp'
import { BR, cashDraft, codes, harness, PRODUCTS, type Harness } from './helpers'

/** WP giả: đăng nhập cookie + nonce, xin số, nhận đơn (khoá theo id đơn như TGS_POS_Local_Orders). */
function fakeWp(opts: { dropFirstOrderResponse?: boolean; reject?: Set<string> } = {}) {
  const orders = new Map<string, { code: string; body: Record<string, unknown> }>()
  const posts: string[] = []
  let dropped = false
  let next = 20001
  const server: Server = createServer((req, res) => {
    let raw = ''
    req.on('data', (c) => (raw += c))
    req.on('end', () => {
      const url = new URL(req.url ?? '/', 'http://x')
      const json = (status: number, body: unknown, headers: Record<string, string> = {}) => {
        res.writeHead(status, { 'Content-Type': 'application/json', ...headers })
        res.end(JSON.stringify(body))
      }
      if (url.pathname === '/shop/wp-login.php') {
        res.writeHead(302, { 'Set-Cookie': ['wordpress_logged_in_abc=thu; path=/', 'wordpress_abc=thu; path=/'], Location: '/shop/wp-admin/' })
        return void res.end()
      }
      if (url.pathname === '/shop/wp-admin/admin-ajax.php') {
        res.writeHead(200, { 'Content-Type': 'text/plain' })
        return void res.end(/wordpress_logged_in_abc=thu/.test(String(req.headers.cookie)) ? 'abc123ef' : '0')
      }
      if (req.headers['x-wp-nonce'] !== 'abc123ef') return json(403, { code: 'rest_cookie_invalid_nonce' })
      const p = url.pathname.replace('/shop/wp-json/tgs-pos/v1', '')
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
    listen: (port = 0) => new Promise<number>((r) => server.listen(port, '127.0.0.1', () => r((server.address() as AddressInfo).port))),
    close: () => new Promise<void>((r) => server.close(() => r())),
  }
}

let h: Harness | null = null
afterEach(async () => {
  await h?.srv.close()
  h = null
})
const later = (min: number) => () => new Date(Date.now() + min * 60_000)

describe('đồng bộ máy ↔ WP', () => {
  it('kéo dữ liệu chủ + xin dải số từ WP; WP tắt → máy vẫn bán bằng số đã cấp; WP bật → đẩy đủ 3 đơn, số khác nhau, mang offlineCreatedAt', async () => {
    const wp = fakeWp()
    const port = await wp.listen()
    h = await harness({ pool: [] })
    const client = new WpClient({ siteUrl: `http://127.0.0.1:${port}/shop/`, user: 'thu', password: 'x', deviceId: 'MAY-A1', timeoutMs: 2000 })
    expect((await pullMaster(h.db, client)).ok).toBe(true)
    expect((await refillCodes(h.db, client, '2027-01-02')).added).toBe(200)
    await wp.close() // mất mạng

    h.srv.state.online = false
    await h.call('POST', '/pos/shifts/open', { openingCash: 0 })
    const ids: string[] = []
    for (let i = 0; i < 3; i++) {
      const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 50000)
      const r = await h.call('POST', '/pos/orders', d)
      expect(r.status).toBe(201)
      ids.push(d.id)
    }
    const down = await pushOutbox(h.db, client)
    expect(down).toMatchObject({ sent: 0, left: 3 })

    const wp2 = fakeWp()
    await wp2.listen(port) // có mạng lại
    const up = await pushOutbox(h.db, client, later(30))
    expect(up).toMatchObject({ sent: 3, rejected: 0, left: 0 })
    expect([...wp2.orders.keys()].sort()).toEqual([...ids].sort())
    const sentCodes = [...wp2.orders.values()].map((o) => o.code)
    expect(new Set(sentCodes).size).toBe(3)
    expect(sentCodes.sort()).toEqual(['CN01BT20001', 'CN01BT20002', 'CN01BT20003'])
    for (const o of wp2.orders.values()) expect(o.body).toMatchObject({ deviceId: 'MAY-A1', offlineCreatedAt: expect.stringMatching(/Z$/) })
    // Đẩy lại lần nữa: không gửi gì thêm.
    expect(await pushOutbox(h.db, client, later(60))).toMatchObject({ sent: 0, left: 0 })
    expect(wp2.posts).toHaveLength(3)
    await wp2.close()
  })

  it('mất phản hồi sau khi WP đã ghi đơn → gửi lại cùng id, WP trả bản cũ: một đơn ở WP, máy ghi đã gửi', async () => {
    const wp = fakeWp({ dropFirstOrderResponse: true })
    const port = await wp.listen()
    h = await harness({ shop: { requireOpenShift: false } })
    const client = new WpClient({ siteUrl: `http://127.0.0.1:${port}/shop/`, user: 'thu', password: 'x', deviceId: 'MAY-A1', timeoutMs: 2000 })
    client.setBranch(BR)
    await h.call('POST', '/pos/orders', cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000 }], 108000))
    const first = await pushOutbox(h.db, client)
    expect(first).toMatchObject({ sent: 0, left: 1 })
    const again = await pushOutbox(h.db, client, later(30))
    expect(again).toMatchObject({ sent: 1, left: 0 })
    expect(wp.orders.size).toBe(1)
    expect(wp.posts).toHaveLength(2)
    const row = h.db.prepare('SELECT status, receipt FROM outbox').get() as { status: string; receipt: string }
    expect(row.status).toBe('sent')
    expect(JSON.parse(row.receipt)).toMatchObject({ replayed: true })
    await wp.close()
  })

  it('WP từ chối nghiệp vụ (422) → giữ đơn ở máy trạng thái rejected, không gửi lại tự động', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000)
    const wp = fakeWp({ reject: new Set([d.id]) })
    const port = await wp.listen()
    const client = new WpClient({ siteUrl: `http://127.0.0.1:${port}/shop/`, user: 'thu', password: 'x', deviceId: 'MAY-A1' })
    await h.call('POST', '/pos/orders', d)
    expect(await pushOutbox(h.db, client)).toMatchObject({ rejected: 1, left: 0 })
    expect(await pushOutbox(h.db, client, later(60))).toMatchObject({ sent: 0, rejected: 0 })
    expect(wp.posts).toHaveLength(1)
    expect((h.db.prepare('SELECT status, last_error FROM outbox').get() as { status: string; last_error: string }).last_error).toMatch(/^PRICE_CHANGED/)
    await wp.close()
  })
})
