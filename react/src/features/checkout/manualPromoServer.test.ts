// [2026-12-04 01:35 PM Võ Hoàng] NGHIEM-THU — NT-BH-087: API giả nhận / từ chối đơn có quà tay / giảm tay như module pos (đóng góp)
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, uuidv7 } from '@tgs/pos-core'
import { exchangeTicket } from '@/api/auth'
import { ApiError, api } from '@/api/client'
import { submitOrder } from '@/api/orders'
import type { Bootstrap, OrderDraft } from '@/api/types'
import { localBusinessDate } from './checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'

let boot: Bootstrap
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
})
afterEach(() => server.resetHandlers())

function draft(opts: { reason?: string; offline?: boolean } = {}): OrderDraft {
  const [p, g] = db.products.filter((x) => x.sendTax && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 3).slice(0, 2)
  const total = Math.round(p!.price * 2) - 5000
  const giftLineId = uuidv7()
  return {
    id: uuidv7(), businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA', customer: { retail: true },
    lines: [
      { lineId: uuidv7(), productId: p!.id, sku: p!.sku, unitName: p!.unitName, unitQty: 2, clientUnitPrice: p!.price, manualDiscount: { kind: 'amount', value: 5000 }, ...(opts.reason !== undefined ? { manualReason: opts.reason } : {}) },
      { lineId: giftLineId, productId: g!.id, sku: g!.sku, unitName: g!.unitName, unitQty: 1, clientUnitPrice: g!.price, isGift: true, giftKey: `tay:${giftLineId}`, ...(opts.reason !== undefined ? { manualReason: opts.reason } : {}) },
    ],
    promotionSelections: [], payment: { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
    ...(opts.offline ? { offlineCreatedAt: new Date().toISOString() } : {}),
  } as OrderDraft
}

describe('API giả — quà tay / giảm tay (NT-BH-087)', () => {
  it('bootstrap báo quyền manualPromo', () => {
    expect(boot.manualPromo).toBe(true)
  })

  it('người được chọn, có lý do: nhận đơn — quà tay 0đ, doanh thu sau giảm tay', async () => {
    const d = draft({ reason: 'khai trương' })
    const { order } = await submitOrder(d, uuidv7())
    const all = [...order.lines, ...(order.zBill?.lines ?? [])]
    expect(all.find((l) => l.giftKey?.startsWith('tay:'))).toMatchObject({ unitPrice: 0, amount: 0 })
    expect(order.total).toBe(d.clientTotal)
  })

  it('thiếu lý do → lỗi kiểm dữ liệu; người không được chọn → MANUAL_DISCOUNT; mất mạng gửi bù vẫn nhận', async () => {
    const noReason = await submitOrder(draft(), uuidv7(), { retryDelaysMs: [] }).catch((e: ApiError) => e)
    expect(noReason).toBeInstanceOf(ApiError)
    expect((noReason as ApiError).code).toBe('VALIDATION_ERROR')
    db.manualPromo = false
    const noRight = await submitOrder(draft({ reason: 'khách VIP' }), uuidv7(), { retryDelaysMs: [] }).catch((e: ApiError) => e)
    expect((noRight as ApiError).code).toBe('MANUAL_DISCOUNT')
    const offline = await submitOrder(draft({ reason: 'khách VIP', offline: true }), uuidv7())
    expect(offline.order.id).toBeTruthy()
  })
})
