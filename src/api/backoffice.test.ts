import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, computePromotions, uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { buildPromoLookups, promoId, promoNow } from '@/features/promotions/promoLookups'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api, request } from './client'
import { submitOrder } from './orders'
import type { Bootstrap, Dashboard, Order, OrderDraft, PromotionCatalog, Returnable, ReturnOrder, ShiftReport, ShiftSummary } from './types'

// Màn sau bán trên fake API: hoàn hàng, bill Z, danh sách đơn, tổng quan, chốt ca.

let boot: Bootstrap
let catalog: PromotionCatalog

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
  catalog = await api.get<PromotionCatalog>('/pos/promotions')
})

// Phiếu hoàn lấy ngày theo giờ máy, nên đơn cũng phải là hôm nay để lọc cùng khoảng.
const TODAY = localBusinessDate()
const BIOMIL = '100021001' // 325.000đ, 8% — chương trình 103 tặng 1 hộp Me n Mil mã Z khi mua 2
const KUN = '160219002' // 14.000đ

/** Đơn tiền mặt (đủ tiền) của một mã; promoIds = chương trình tick (dòng quà dựng như máy bán). */
function draft(sku: string, qty: number, promoIds: number[] = [], over: Partial<OrderDraft> = {}): OrderDraft {
  const p = db.productsBySku.get(sku)!
  const lineId = uuidv7()
  const lines = [{ key: lineId, productId: promoId(sku), sku, name: p.name, unitName: p.unitName, unitRatio: 1, unitPrice: p.price, qty }]
  const base = { policies: catalog.policies, lookups: buildPromoLookups(db.products, catalog, (s) => db.stock.get(s)), now: promoNow(), storeId: 2, lines }
  const first = computePromotions({ ...base, autoSelect: false })
  const keys = first.rows.filter((r) => promoIds.includes(r.promoId)).map((r) => r.rowKey)
  const out = computePromotions({ ...base, selected: Object.fromEntries(keys.map((k) => [k, true as const])), autoSelect: false })
  const promo = out.lineDiscounts[lineId] ?? 0
  const total = cartTotals([{ sku, unitPrice: p.price, qty, taxRate: p.taxRate, ...(promo ? { manualDiscount: { kind: 'amount' as const, value: promo } } : {}) }]).total
  return {
    id: uuidv7(),
    businessDate: TODAY,
    shiftId: db.shift?.id ?? '',
    exportReasonCode: 'XBA',
    customer: { retail: true },
    lines: [
      { lineId, productId: p.id, sku, unitName: p.unitName, unitQty: qty, clientUnitPrice: p.price },
      ...out.gifts
        .filter((g) => g.qty > 0)
        .map((g) => ({ lineId: uuidv7(), productId: g.sku, sku: g.sku, unitName: db.productsBySku.get(g.sku)!.unitName, unitQty: g.qty, clientUnitPrice: 0, isGift: true, giftKey: g.key, promotionId: g.promoId })),
    ],
    promotionSelections: keys.map((rowKey) => ({ kind: 'row' as const, rowKey })),
    payment: { mode: 'cash', cashGiven: total },
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
    ...over,
  }
}

const sell = async (d: OrderDraft) => (await submitOrder(d, uuidv7())).order
const post = <T>(path: string, body: unknown, key = uuidv7()) => request<T>(path, { method: 'POST', body, idempotencyKey: key }).then((r) => r.data)
const returnDraft = (order: Order, lines: { lineId: string; qty: number }[], over = {}) => ({ id: uuidv7(), orderId: order.id, lines, refundMethod: 'cash', reason: 'Khách đổi ý', ...over })

describe('bill Z', () => {
  it('quà 0đ mã đuôi Z tự tách sang bill Z (mã đơn + Z), bill chính chỉ còn hàng khai thuế', async () => {
    const order = await sell(draft(BIOMIL, 2, [103]))
    expect(order.lines.map((l) => l.sku)).toEqual([BIOMIL])
    expect(order.zBill).toEqual({ code: `${order.code}Z`, lines: [expect.objectContaining({ sku: '100045001Z', amount: 0, isGift: true })] })
  })

  it('chuyển tay dòng 0đ sang bill Z; dòng có tiền → 409', async () => {
    const order = await sell(draft(KUN, 1))
    await expect(post(`/pos/orders/${order.id}/lines/${order.lines[0]!.lineId}/move-to-z`, {})).rejects.toMatchObject({ code: 'CONFLICT' })
  })
})

describe('hoàn hàng', () => {
  it('hoàn một phần rồi hoàn nốt: tổng tiền hoàn đúng bằng tiền khách đã trả, tồn nhập lại', async () => {
    const order = await sell(draft(KUN, 3))
    const line = order.lines[0]!
    const before = db.stock.get(KUN)!
    const first = await post<ReturnOrder>('/pos/returns', returnDraft(order, [{ lineId: line.lineId, qty: 1 }]))
    expect(first.code).toMatch(/^\d{2}001HT\d+$/)
    expect(first.refundTotal).toBe(Math.round((line.amount + line.taxAmount) / 3))
    const left = await api.get<Returnable>(`/pos/orders/${order.id}/returnable`)
    expect(left.lines[0]).toMatchObject({ returnedQty: 1, returnableQty: 2 })
    const second = await post<ReturnOrder>('/pos/returns', returnDraft(order, [{ lineId: line.lineId, qty: 2 }]))
    expect(first.refundTotal + second.refundTotal).toBe(order.total)
    expect(db.stock.get(KUN)).toBe(before + 3)
    expect((await api.get<Order>(`/pos/orders/${order.id}`)).returnedAmount).toBe(order.total)
  })

  it('hoàn quá số còn lại / thiếu lý do / hoàn bằng voucher → chặn; gửi lại cùng key → trả phiếu cũ', async () => {
    const order = await sell(draft(KUN, 1))
    const lineId = order.lines[0]!.lineId
    await expect(post('/pos/returns', returnDraft(order, [{ lineId, qty: 2 }]))).rejects.toMatchObject({ code: 'VALIDATION_ERROR' })
    await expect(post('/pos/returns', returnDraft(order, [{ lineId, qty: 1 }], { reason: ' ' }))).rejects.toMatchObject({ code: 'VALIDATION_ERROR' })
    await expect(post('/pos/returns', returnDraft(order, [{ lineId, qty: 1 }], { refundMethod: 'voucher' }))).rejects.toMatchObject({ code: 'VALIDATION_ERROR' })
    const key = uuidv7()
    const body = returnDraft(order, [{ lineId, qty: 1 }])
    const a = await post<ReturnOrder>('/pos/returns', body, key)
    const b = await post<ReturnOrder>('/pos/returns', body, key)
    expect(b.id).toBe(a.id)
    expect(db.returns.size).toBe(1)
  })

  it('đơn có quà, hoàn một phần: quà trả theo (thiếu quà → báo đúng số); trả kèm quà → gắn cờ chờ kế toán (G1)', async () => {
    const order = await sell(draft(BIOMIL, 2, [103]))
    const giftLine = order.zBill!.lines.find((l) => l.isGift)!
    const short = await post('/pos/returns', returnDraft(order, [{ lineId: order.lines[0]!.lineId, qty: 1 }])).catch((e: ApiError) => e)
    expect(short).toMatchObject({ code: 'VALIDATION_ERROR', details: { code: 'GIFT_REQUIRED', gifts: [{ lineId: giftLine.lineId, qty: 1 }] } })
    const ret = await post<ReturnOrder>('/pos/returns', returnDraft(order, [{ lineId: order.lines[0]!.lineId, qty: 1 }, { lineId: giftLine.lineId, qty: 1 }]))
    expect(ret.flags.promoReview).toBe(true)
    expect(ret.warnings.join(' ')).toContain('G1')
    // Quà nằm ở bill Z hoàn được (giá 0)
    const info = await api.get<Returnable>(`/pos/orders/${order.id}/returnable`)
    expect(info.lines.find((l) => l.isGift)).toMatchObject({ sku: '100045001Z', lineTotal: 0, returnableQty: 0, returnedQty: 1 })
  })
})

describe('đơn hàng, tổng quan', () => {
  it('lọc theo mã / nguồn bán, có tổng tiền; tổng quan cộng theo HTTT, nguồn bán, CTKM, trừ tiền hoàn', async () => {
    const a = await sell(draft(KUN, 2))
    const b = await sell(draft(BIOMIL, 2, [103], { saleSource: boot.saleSources[2]!.code }))
    await post('/pos/returns', returnDraft(a, [{ lineId: a.lines[0]!.lineId, qty: 1 }]))

    const all = await request<Order[]>('/pos/reports/orders', { query: { from: TODAY, to: TODAY } })
    expect(all.data.map((o) => o.code)).toEqual([b.code, a.code])
    expect(all.meta?.sums?.total).toBe(a.total + b.total)
    const bySource = await api.get<Order[]>('/pos/reports/orders', { saleSource: boot.saleSources[2]!.code })
    expect(bySource.map((o) => o.code)).toEqual([b.code])
    expect((await api.get<Order[]>('/pos/reports/orders', { q: a.code })).map((o) => o.id)).toEqual([a.id])

    const d = await api.get<Dashboard>('/pos/reports/dashboard', { from: TODAY, to: TODAY })
    expect(d).toMatchObject({ orderCount: 2, total: a.total + b.total, returnCount: 1 })
    expect(d.net).toBe(d.total - d.returnTotal)
    expect(d.byPayment).toEqual([{ method: 'cash', name: 'Tiền mặt', amount: a.total + b.total }])
    expect(d.bySaleSource.map((x) => x.code).sort()).toEqual([boot.saleSources[0]!.code, boot.saleSources[2]!.code].sort())
    expect(d.byPromotion).toEqual([expect.objectContaining({ promotionId: 103, orders: 1, giftQty: 1 })])
  })
})

describe('chốt ca', () => {
  it('két dự kiến = đầu ca + tiền mặt bán − tiền mặt hoàn; chênh lệch; chốt xong không nhận đơn vào ca cũ; mở ca mới', async () => {
    const order = await sell(draft(KUN, 2))
    await post('/pos/returns', returnDraft(order, [{ lineId: order.lines[0]!.lineId, qty: 1 }]))
    const s = await api.get<ShiftSummary>('/pos/shifts/current')
    const refund = Math.round(order.total / 2)
    expect(s).toMatchObject({ orderCount: 1, cashSales: order.total, cashRefunds: refund, expectedCash: order.total - refund, blockers: [] })

    const report = await post<ShiftReport>('/pos/shifts/close', { shiftId: s.id, countedCash: s.expectedCash - 1000 })
    expect(report).toMatchObject({ difference: -1000, forced: false })
    await expect(api.get('/pos/shifts/current')).rejects.toMatchObject({ code: 'NOT_FOUND' })
    await expect(sell(draft(KUN, 1, [], { shiftId: s.id }))).rejects.toMatchObject({ code: 'CONFLICT' })
    expect((await api.get<Bootstrap>('/pos/bootstrap')).openShift).toBeNull()

    const opened = await post<{ id: string }>('/pos/shifts/open', { openingCash: 500000 })
    expect((await api.get<ShiftSummary>('/pos/shifts/current')).expectedCash).toBe(500000)
    await expect(sell(draft(KUN, 1, [], { shiftId: opened.id }))).resolves.toBeTruthy()
  })

  it('còn đơn chờ QR → chặn chốt thường; chốt cưỡng bức phải có lý do', async () => {
    await sell(draft(KUN, 1, [], { payment: { mode: 'qr' } }))
    const s = await api.get<ShiftSummary>('/pos/shifts/current')
    expect(s.blockers).toHaveLength(1)
    await expect(post('/pos/shifts/close', { shiftId: s.id, countedCash: 0 })).rejects.toMatchObject({ code: 'CONFLICT' })
    await expect(post('/pos/shifts/close', { shiftId: s.id, countedCash: 0, force: true })).rejects.toMatchObject({ code: 'VALIDATION_ERROR' })
    const r = await post<ShiftReport>('/pos/shifts/close', { shiftId: s.id, countedCash: 0, force: true, note: 'Khách bỏ đi, chưa quét' })
    expect(r.forced).toBe(true)
  })
})
