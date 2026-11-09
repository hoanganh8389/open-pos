import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, uuidv7 } from '@tgs/pos-core'
import { exchangeTicket } from '@/api/auth'
import { ApiError, api } from '@/api/client'
import { einvoice } from '@/api/einvoice'
import { submitOrder } from '@/api/orders'
import type { Bootstrap, OrderDraft } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import type { PricedTab } from '@/features/promotions/pricing'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { buildLocalOrder } from './localOrder'
import { saveToWp, useFallback } from './store'

// Chế độ dự phòng (D4; docs 16): API kế toán chết → đơn dựng trên máy, ghi hàng đợi + WP; sống lại → phát lại không trùng.

let boot: Bootstrap
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  useFallback.setState({ active: false, manual: false, failures: 0, queue: [], replaying: false })
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
})
afterEach(() => server.resetHandlers())

/** Hoá đơn đã tính (như màn bán): 2 dòng, một dòng giảm tay 5.000đ. */
function sample(): { draft: OrderDraft; priced: PricedTab } {
  const ps = db.products.filter((x) => !x.isGift && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 3 && !/Z$/.test(x.sku)).slice(0, 2)
  const lines = ps.map((p, i) => ({
    lineId: uuidv7(), productId: p.id, sku: p.sku, name: p.name, unitName: p.unitName, unitRatio: 1, unitPrice: p.price, qty: 2, taxRate: p.taxRate,
    ...(i === 1 ? { manualDiscount: { kind: 'amount' as const, value: 5000 } } : {}), promoDiscount: 0,
  }))
  const priced = { lines, totals: { subtotal: 0, tax: 0, total: 0, untaxedSkus: [] }, promoDiscount: 0 } as unknown as PricedTab
  const order = buildLocalOrder({ id: uuidv7(), businessDate: localBusinessDate(), payment: { mode: 'cash', cashGiven: 0 }, customer: { retail: true } } as unknown as OrderDraft, priced)
  const draft: OrderDraft = {
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA', customer: { retail: true },
    lines: lines.map((l) => ({ lineId: l.lineId, productId: l.productId, sku: l.sku, unitName: l.unitName, unitQty: l.qty, clientUnitPrice: l.unitPrice, ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : {}) })),
    promotionSelections: [], payment: { mode: 'cash', cashGiven: order.total + 3000 }, clientTotal: order.total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }
  return { draft, priced }
}

describe('chế độ dự phòng', () => {
  it('đơn dựng trên máy ra đúng tiền / thuế / mã phiếu như server tính', async () => {
    const { draft, priced } = sample()
    const local = buildLocalOrder(draft, priced)
    const { order } = await submitOrder(draft, uuidv7())
    expect(local.code).toBe(order.code)
    expect([local.subtotal, local.taxTotal, local.total]).toEqual([order.subtotal, order.taxTotal, order.total])
    expect(local.lines.map((l) => [l.amount, l.taxAmount])).toEqual(order.lines.map((l) => [l.amount, l.taxAmount]))
    expect(local.payment).toMatchObject({ mode: 'cash', change: 3000 })
  })

  it('API kế toán lỗi 3 lần liên tiếp → tự bật dự phòng', () => {
    const f = useFallback.getState()
    expect([f.noteFailure(), useFallback.getState().noteFailure(), useFallback.getState().noteFailure()]).toEqual([false, false, true])
    expect(useFallback.getState().active).toBe(true)
  })

  it('pg_down: đơn vào hàng đợi + WP (hoá đơn phát hành được trong ngày); sống lại → phát lại, server nhận đúng id, không trùng', async () => {
    setScenarios(['pg_down'])
    const { draft, priced } = sample()
    expect(await submitOrder(draft, uuidv7(), { retryDelaysMs: [] }).catch((e: ApiError) => e.code)).toBe('SOURCE_A_UNAVAILABLE')
    const key = uuidv7()
    const order = buildLocalOrder(draft, priced)
    const queued = { ...draft, offlineCreatedAt: new Date().toISOString() }
    await useFallback.getState().enqueue({ key, draft: queued, order, wpSaved: false, tries: 0, queuedAt: new Date().toISOString() })
    expect(await saveToWp(order, { paymentNames: { cash: 'Tiền mặt' } })).toBe(true)
    // WP có phiếu tạm → hoá đơn điện tử phát hành được dù kế toán chết.
    const sale = await einvoice.sale(order.id)
    expect(sale.mirrored).toBe(true)
    expect(await einvoice.issue({ saleLedgerId: sale.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: false })).toMatchObject({ ok: true })
    expect(await useFallback.getState().replay()).toEqual({ sent: 0, left: 1 })

    setScenarios([])
    useFallback.setState({ active: true })
    expect(await useFallback.getState().replay()).toEqual({ sent: 1, left: 0 })
    expect(useFallback.getState().active).toBe(false)
    expect(db.orders.get(draft.id)).toMatchObject({ code: order.code, total: order.total, status: 'completed' })
    // Phát lại lần nữa (máy khác / mạng chập chờn) không sinh đơn thứ hai.
    await submitOrder(queued, key)
    expect([...db.orders.values()].filter((o) => o.code === order.code)).toHaveLength(1)
    // Phiếu bán bản sao giữ nguyên id (hoá đơn đã phát hành vẫn gắn đúng phiếu).
    expect((await einvoice.sale(order.id)).saleLedgerId).toBe(sale.saleLedgerId)
  })
})
