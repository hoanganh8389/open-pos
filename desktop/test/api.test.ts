// [2027-01-02 Võ Hoàng] G11 — server tại máy: hợp đồng POS Local API (qua chính lớp kiểm G1 của React), ca, số, đơn, gửi trùng, sổ + hộp thư đi (đóng góp)
import { afterEach, describe, expect, it } from 'vitest'
import { inspectInbound } from '../../react/src/api/inbound/guard'
import { BR, cashDraft, codes, harness, type Harness } from './helpers'

let h: Harness | null = null
afterEach(async () => {
  await h?.srv.close()
  h = null
})

const g1 = (method: string, path: string, data: unknown, extra: Record<string, unknown> = {}) =>
  inspectInbound({ method, path, branch: BR, local: true, ...extra }, data)

describe('POS Local API tại máy — khuôn như WP, React dùng lại nguyên', () => {
  it('bootstrap / danh mục / tồn / ca / xin số / ghi đơn / chốt ca đều qua lớp kiểm G1 (inspectInbound = null)', async () => {
    h = await harness()
    const boot = await h.call('GET', '/pos/bootstrap', undefined)
    expect(boot.status).toBe(200)
    expect(g1('GET', '/pos/bootstrap', boot.body.data, { query: { branch: BR } })).toBeNull()
    expect(boot.body.data.openShift).toBeNull()
    expect(boot.body.data.reservedCodes.sale).toHaveLength(200)
    expect(boot.body.data.sources.source).toBe('desktop-local')

    const snap = await h.call('GET', '/pos/catalog/snapshot')
    expect(g1('GET', '/pos/catalog/snapshot', snap.body.data)).toBeNull()
    expect(snap.body.data.items.map((p: { sku: string }) => p.sku)).toEqual(['QUA1', 'SP1', 'SP2'])
    const search = await h.call('GET', '/pos/catalog/search?q=sua')
    expect(g1('GET', '/pos/catalog/search', search.body.data)).toBeNull()
    expect(search.body.data.map((p: { sku: string }) => p.sku)).toContain('SP1')
    const stock = await h.call('GET', '/pos/stock?skus=SP1,SP2')
    expect(g1('GET', '/pos/stock', stock.body.data, { query: { skus: 'SP1,SP2' } })).toBeNull()

    const reserveBody = { kind: 'sale', count: 50, businessDate: '2027-01-02', deviceId: 'MAY-THU' }
    const rs = await h.call('POST', '/pos/sequences/reserve', reserveBody)
    expect(g1('POST', '/pos/sequences/reserve', rs.body.data, { body: reserveBody })).toBeNull()

    const open = await h.call('POST', '/pos/shifts/open', { openingCash: 500000 })
    expect(open.status).toBe(201)
    expect(g1('POST', '/pos/shifts/open', open.body.data, { body: { openingCash: 500000 } })).toBeNull()

    const draft = cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 2, clientUnitPrice: 108000 }, { sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 300000, { reservedCode: 'CN01BT10001' })
    const created = await h.call('POST', '/pos/orders', draft)
    expect(created.status).toBe(201)
    expect(g1('POST', '/pos/orders', created.body.data, { body: draft })).toBeNull()
    const o = created.body.data.order
    expect(o).toMatchObject({ code: 'CN01BT10001', status: 'completed', total: 238000, subtotal: 220000, taxTotal: 18000, payment: { mode: 'cash', cashGiven: 300000, change: 62000 }, shiftId: open.body.data.id })
    expect(created.body.data.nextReservedCodes).not.toContain('CN01BT10001')

    const cur = await h.call('GET', '/pos/shifts/current')
    expect(g1('GET', '/pos/shifts/current', cur.body.data)).toBeNull()
    expect(cur.body.data).toMatchObject({ orderCount: 1, total: 238000, cashSales: 238000, expectedCash: 738000, byPayment: [{ method: 'TM', amount: 238000 }] })

    const closeBody = { shiftId: open.body.data.id, countedCash: 736000, note: 'thiếu 2 nghìn' }
    const closed = await h.call('POST', '/pos/shifts/close', closeBody)
    expect(closed.status).toBe(200)
    expect(g1('POST', '/pos/shifts/close', closed.body.data, { body: closeBody })).toBeNull()
    expect(closed.body.data).toMatchObject({ difference: -2000, countedCash: 736000, forced: false })
    expect((await h.call('GET', '/pos/shifts/current')).status).toBe(404)
  })

  it('cùng đường dẫn ở gốc module pos (/api/v1/m) và phiên tại máy cho React (wp-sso)', async () => {
    h = await harness()
    const b = await h.call('GET', '/api/v1/m/pos/bootstrap')
    expect(b.status).toBe(200)
    const sso = await h.call('POST', '/api/v1/auth/wp-sso', { ticket: 'may-tinh' })
    expect(sso.body).toMatchObject({ ok: true, data: { user: { role: 'cashier' } } })
    expect(typeof sso.body.data.token).toBe('string')
    const none = await h.call('GET', '/pos/reports/daily')
    expect(none.status).toBe(404)
    expect(none.body.error.code).toBe('NOT_AVAILABLE_ON_DESKTOP')
  })
})

describe('ghi đơn ở máy — luật như WP', () => {
  it('chưa mở ca (BH17 requireOpenShift) → 409 SHIFT_NOT_OPEN; không bắt ca → ca ngày', async () => {
    h = await harness()
    const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000)
    const r = await h.call('POST', '/pos/orders', d)
    expect(r.status).toBe(409)
    expect(r.body.error.code).toBe('SHIFT_NOT_OPEN')
    await h.srv.close()
    h = await harness({ shop: { requireOpenShift: false } })
    const r2 = await h.call('POST', '/pos/orders', d)
    expect(r2.status).toBe(201)
    expect(r2.body.data.order.shiftId).toBe('ngay-2027-01-02')
  })

  it('gửi lại cùng id đơn → 200 Idempotent-Replayed, đúng phản hồi cũ, không ghi đơn / sổ / hộp thư thứ hai', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    const d = cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 108000 }], 200000)
    const a = await h.call('POST', '/pos/orders', d, { 'Idempotency-Key': d.id })
    const b = await h.call('POST', '/pos/orders', d, { 'Idempotency-Key': d.id })
    expect(a.status).toBe(201)
    expect(b.status).toBe(200)
    expect(b.headers.get('idempotent-replayed')).toBe('true')
    expect(b.body.data).toEqual(a.body.data)
    const n = (t: string, w = '') => Number((h!.db.prepare(`SELECT COUNT(*) AS n FROM ${t} ${w}`).get() as { n: number }).n)
    expect(n('local_orders')).toBe(1)
    expect(n('outbox')).toBe(1)
    expect(n('local_ledger', 'WHERE local_ledger_type = 10')).toBe(1)
    expect(n('local_ledger', 'WHERE local_ledger_type = 7')).toBe(1)
    expect(n('local_ledger_item')).toBe(1)
    expect((h.db.prepare("SELECT available FROM stock WHERE sku = 'SP1'").get() as { available: number }).available).toBe(99)
  })

  it('giá lệch bảng giá máy → 422 PRICE_CHANGED (luật pos-core), không ghi gì', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    const d = cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 100000 }], 100000)
    const r = await h.call('POST', '/pos/orders', d)
    expect(r.status).toBe(422)
    expect(r.body.error).toMatchObject({ code: 'PRICE_CHANGED', details: { reason: 'POS_PRICE_CHANGED', items: [{ sku: 'SP1', lineId: 'l1' }] } })
    expect(Number((h.db.prepare('SELECT COUNT(*) AS n FROM local_orders').get() as { n: number }).n)).toBe(0)
  })

  it('quá tồn máy → 409 OUT_OF_STOCK kèm items { sku, need, have }', async () => {
    h = await harness({ shop: { requireOpenShift: false }, stock: 3 })
    const d = cashDraft([{ sku: 'SP1', unitName: 'Thùng', unitQty: 1, clientUnitPrice: 1250000 }], 1250000)
    const r = await h.call('POST', '/pos/orders', d)
    expect(r.status).toBe(409)
    expect(r.body.error).toMatchObject({ code: 'OUT_OF_STOCK', details: { reason: 'POS_STOCK_SHORT', items: [{ sku: 'SP1', need: 12, have: 3 }] } })
  })

  it('quà theo chương trình mà máy không có chương trình → 422 PROMO_CHANGED (như WP khi bảng KM rỗng)', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    const d = cashDraft([{ sku: 'SP1', unitName: 'Hộp', unitQty: 2, clientUnitPrice: 108000 }], 216000)
    ;(d.lines as Record<string, unknown>[]).push({ lineId: 'g1', productId: 'QUA1', sku: 'QUA1', unitName: 'Cái', unitQty: 1, clientUnitPrice: 0, isGift: true, policyRef: { key: 'KM-SUA', version: 1, line: 'gift' } })
    const r = await h.call('POST', '/pos/orders', { ...d, policyRefs: [{ key: 'KM-SUA', version: 1, hash: 'h1' }] })
    expect(r.status).toBe(422)
    expect(r.body.error.code).toBe('PROMO_CHANGED')
  })

  it('số: dùng số máy gửi nếu còn trong dải; số lạ / đã dùng → số kế tiếp của dải; hết dải → 409 POS_CODE_POOL_EMPTY', async () => {
    h = await harness({ shop: { requireOpenShift: false }, pool: codes(10001, 2) })
    const d1 = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000, { reservedCode: 'CN01BT10002' })
    expect((await h.call('POST', '/pos/orders', d1)).body.data.order.code).toBe('CN01BT10002')
    const d2 = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000, { reservedCode: 'CN01BT10002' })
    const r2 = await h.call('POST', '/pos/orders', d2)
    expect(r2.body.data.order.code).toBe('CN01BT10001')
    expect(r2.body.data.nextReservedCodes).toEqual([])
    const d3 = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000)
    const r3 = await h.call('POST', '/pos/orders', d3)
    expect(r3.status).toBe(409)
    expect(r3.body.error.code).toBe('POS_CODE_POOL_EMPTY')
    expect(Number((h.db.prepare('SELECT COUNT(*) AS n FROM local_orders').get() as { n: number }).n)).toBe(2)
  })

  // [2027-01-02 Võ Hoàng] G11 bước 2 — Hoàng chốt 02/01/2027 ý 1: mất mạng mà hết dải số → CHẶN bán, không dùng số tạm (đóng góp)
  it('mất mạng + hết dải số WP cấp → 409 POS_CODE_POOL_EMPTY, không số tạm, không ghi đơn / sổ / hộp thư đi', async () => {
    h = await harness({ shop: { requireOpenShift: false }, pool: [] })
    h.srv.state.online = false
    const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 1, clientUnitPrice: 22000 }], 22000, { reservedCode: 'TAM-0001' })
    const r = await h.call('POST', '/pos/orders', d)
    expect(r.status).toBe(409)
    expect(r.body.error.code).toBe('POS_CODE_POOL_EMPTY')
    const rs = await h.call('POST', '/pos/sequences/reserve', { kind: 'sale' })
    expect(rs.status).toBe(409)
    expect(rs.body.error.code).toBe('POS_CODE_POOL_EMPTY')
    for (const t of ['local_orders', 'outbox', 'local_ledger']) expect(Number((h.db.prepare(`SELECT COUNT(*) AS n FROM ${t}`).get() as { n: number }).n)).toBe(0)
  })

  it('đơn bán lúc WP không trả lời được đánh dấu để khi đẩy lên mang offlineCreatedAt', async () => {
    h = await harness({ shop: { requireOpenShift: false } })
    h.srv.state.online = false
    const d = cashDraft([{ sku: 'SP2', unitName: 'Gói', unitQty: 2, clientUnitPrice: 22000 }], 50000)
    await h.call('POST', '/pos/orders', d)
    const box = JSON.parse((h.db.prepare('SELECT payload FROM outbox').get() as { payload: string }).payload)
    expect(box.soldOffline).toBe(true)
    expect(box.draft).toMatchObject({ id: d.id, reservedCode: 'CN01BT10001', clientTotal: 44000 })
  })
})

describe('an toàn server tại máy', () => {
  it('chỉ nhận Host 127.0.0.1 / localhost của chính cổng; Origin lạ bị chặn; X-Branch khác shop bị chặn', async () => {
    h = await harness()
    const port = h.srv.port
    const { request } = await import('node:http')
    const raw = (headers: Record<string, string>) => new Promise<number>((resolve) => {
      const r = request({ host: '127.0.0.1', port, path: '/wp-json/tgs-pos/v1/pos/bootstrap', headers }, (res) => {
        res.resume()
        resolve(res.statusCode ?? 0)
      })
      r.end()
    })
    expect(await raw({ Host: 'evil.example' })).toBe(403)
    expect(await raw({ Host: `127.0.0.1:${port}`, Origin: 'https://evil.example' })).toBe(403)
    expect(await raw({ Host: `127.0.0.1:${port}` })).toBe(200)
    expect((await h.call('GET', '/pos/bootstrap', undefined, { 'X-Branch': 'KHAC1' })).status).toBe(403)
  })
})
