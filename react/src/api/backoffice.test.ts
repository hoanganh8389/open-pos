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
const BIOMIL = '100021001' // 325.000đ, 8% — chương trình 103 tặng 1 hộp Me n Mil (mã Nội bộ, không gửi thuế) khi mua 2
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

/** Đổi ô của một mặt hàng trong danh mục giả (bản sao, không đụng fixture dùng chung). */
const setProduct = (sku: string, over: Partial<NonNullable<ReturnType<typeof db.productsBySku.get>>>) => {
  const p = db.productsBySku.get(sku)!
  db.productsBySku.set(sku, { ...p, ...over })
}

describe('bill Z', () => {
  it('quà 0đ mã không gửi thuế (Nội bộ) tự tách sang bill Z (mã đơn + Z), bill chính chỉ còn hàng gửi thuế', async () => {
    const order = await sell(draft(BIOMIL, 2, [103]))
    expect(order.lines.map((l) => l.sku)).toEqual([BIOMIL])
    expect(order.lines[0]).toMatchObject({ sendTax: true })
    expect(order.zBill).toEqual({ code: `${order.code}Z`, lines: [expect.objectContaining({ sku: '100045001Z', amount: 0, isGift: true, sendTax: false })] })
    expect(order.giftTaxWarnings).toBeUndefined()
  })

  it('tách theo ô Gửi lên thuế, không đọc chữ cuối mã: mã số Nội bộ sang bill Z, giá ép 0đ', async () => {
    // Mã mới chỉ là số (cha 110051001, con 11005100103). Danh mục có giá nhưng biến thể Nội bộ luôn bán 0đ.
    const sku = '11005100103'
    db.productsBySku.set(sku, { ...db.productsBySku.get(KUN)!, id: sku, sku, name: 'Bình sữa quà tặng', itemId: '01JC0000000000000000000000', variant: 'internal', sendTax: false })
    db.stock.set(sku, 50)
    const d = draft(KUN, 1)
    d.lines.push({ lineId: uuidv7(), productId: sku, sku, unitName: d.lines[0]!.unitName, unitQty: 1, clientUnitPrice: 0 })
    const order = await sell(d)
    expect(order.lines.map((l) => l.sku)).toEqual([KUN])
    expect(order.zBill?.lines).toEqual([expect.objectContaining({ sku, unitPrice: 0, amount: 0, sendTax: false, itemId: '01JC0000000000000000000000' })])
  })

  it('mã còn đuôi Z nhưng ô Gửi lên thuế bật thì ở lại bill chính', async () => {
    setProduct('100045001Z', { variant: 'normal', sendTax: true })
    const order = await sell(draft(BIOMIL, 2, [103]))
    expect(order.zBill).toBeUndefined()
    expect(order.lines.map((l) => l.sku)).toEqual([BIOMIL, '100045001Z'])
  })

  it('mã không gửi thuế mà thu tiền: không tách gì (phiếu thu khớp phiếu bán), dòng mang cờ không gửi thuế', async () => {
    setProduct(KUN, { variant: 'clip', sendTax: false })
    const order = await sell(draft(KUN, 2))
    expect(order.zBill).toBeUndefined()
    expect(order.lines).toEqual([expect.objectContaining({ sku: KUN, sendTax: false })])
    expect(order.lines[0]!.amount).toBeGreaterThan(0)
  })
})

describe('quà phải là mã không gửi thuế', () => {
  it('chế độ cảnh báo (mặc định): tặng mã có gửi thuế vẫn ra đơn, đơn ghi lại mã sai', async () => {
    setProduct('100045001Z', { variant: 'normal', sendTax: true })
    expect(boot.giftTaxMode).toBe('warn')
    const order = await sell(draft(BIOMIL, 2, [103]))
    expect(order.giftTaxWarnings).toEqual([{ sku: '100045001Z', name: expect.any(String), qty: 1 }])
  })

  it('chế độ chặn: từ chối đơn GIFT_TAX_SKU, nêu mã sai; tặng đúng mã quà thì vẫn bán được', async () => {
    db.giftTaxMode = 'block'
    expect((await api.get<Bootstrap>('/pos/bootstrap')).giftTaxMode).toBe('block')
    expect(await sell(draft(BIOMIL, 2, [103]))).toMatchObject({ zBill: expect.anything() })
    setProduct('100045001Z', { variant: 'normal', sendTax: true })
    const err = await sell(draft(BIOMIL, 2, [103])).catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect(err).toMatchObject({ code: 'GIFT_TAX_SKU', details: [{ sku: '100045001Z', name: expect.any(String), qty: 1 }] })
    expect((err as ApiError).message).toContain('Không ra được đơn')
  })
})

describe('bill Z (chuyển tay)', () => {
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
    // NT-BH-027: phiếu hoàn dạng shop {mã shop}.B{5 số}
    expect(first.code).toMatch(/^\d{2}001\.B\d{5}$/)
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
