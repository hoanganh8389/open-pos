import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { classifyFailure, localBusinessDate } from '@/features/checkout/checkout'
import { returnErrorMessage, taxInvoiceNotice } from '@/features/returns/returnErrors'
import { BAD_RETURN_WAREHOUSE, db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api, toApiErrorBody } from './client'
import { submitOrder } from './orders'
import type { Bootstrap, Order, OrderDraft, Product, Returnable, ReturnOrder } from './types'

// NT-BH-024 trả lại hàng bán đợt 2: tình trạng hàng trả (kho nhận), quà đổi điểm không trả, đơn có MST không trả / đổi ở quầy.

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

const product = (): Product => db.products.find((x) => x.sendTax && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 5)!

async function sell(qty = 2): Promise<Order> {
  const p = product()
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty, taxRate: p.taxRate }])
  const draft: OrderDraft = {
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
    customer: { retail: true }, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: qty, clientUnitPrice: p.price }],
    promotionSelections: [], payment: { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }
  return (await submitOrder(draft, uuidv7())).order
}
const cash = () => boot.paymentMethods.find((m) => m.kind === 'cash')!.code
const post = <T>(path: string, body: unknown) => api.post<T>(path, body, { idempotencyKey: uuidv7() }).then((r) => r.data)
const fail = (p: Promise<unknown>) => p.then(() => null, (e: ApiError) => e)

describe('tình trạng hàng trả', () => {
  it('còn trả được báo kho hàng lỗi của shop; một phiếu: phần nguyên vẹn về tồn bán, phần lỗi vào kho hàng trả lại', async () => {
    const o = await sell(2)
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info).toMatchObject({ taxInvoice: null, badWarehouse: BAD_RETURN_WAREHOUSE, blockers: [] })
    const sku = o.lines[0]!.sku
    const before = db.stock.get(sku) ?? 0
    const r = await post<ReturnOrder>('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId: o.lines[0]!.lineId, qty: 1, condition: 'bad' }], refundMethod: cash(), reason: 'Hàng móp' })
    expect(r.lines[0]).toMatchObject({ condition: 'bad', warehouseCode: BAD_RETURN_WAREHOUSE })
    expect(db.stock.get(sku)).toBe(before)
    const g = await post<ReturnOrder>('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId: o.lines[0]!.lineId, qty: 1 }], refundMethod: cash(), reason: 'Đổi ý' })
    expect(g.lines[0]).toMatchObject({ condition: 'good' })
    expect(g.lines[0]).not.toHaveProperty('warehouseCode')
    expect(db.stock.get(sku)).toBe(before + o.lines[0]!.unitRatio)
  })
})

describe('đơn đã xuất hoá đơn MST', () => {
  it('ghi người mua có MST → còn trả được báo TAX_INVOICE; hoàn bị chặn RETURN_TAX_INVOICE, câu chuyển kế toán', async () => {
    const o = await sell(1)
    await post(`/pos/orders/${o.id}/invoice-buyer`, { name: 'Nguyễn B', companyName: 'Cty B', address: '1 Phố B', taxCode: '0101234567' })
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info.taxInvoice).toEqual({ taxCode: '0101234567' })
    expect(info.blockers.map((b) => b.code)).toContain('TAX_INVOICE')
    const e = await fail(post('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId: o.lines[0]!.lineId, qty: 1 }], refundMethod: cash(), reason: 'x' }))
    expect(e?.code).toBe('RETURN_TAX_INVOICE')
    expect(returnErrorMessage(e!.code, e!.details)).toBe(taxInvoiceNotice('0101234567'))
    expect(taxInvoiceNotice('0101234567')).toBe('Đơn đã xuất hoá đơn MST 0101234567 — chuyển kế toán lập phiếu trả.')
  })
})

describe('quà đổi điểm', () => {
  it('dòng quà lp: không trả được (returnableQty 0, LOYALTY_GIFT); gửi trả → RETURN_LOYALTY_GIFT', async () => {
    const o = await sell(1)
    const stored = db.orders.get(o.id)!
    const main = stored.lines[0]!
    stored.lines.push({ ...main, lineId: 'g-lp', isGift: true, giftKey: 'lp:lp_4_qua1', amount: 0, taxAmount: 0 })
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info.lines.find((l) => l.lineId === 'g-lp')).toMatchObject({ returnableQty: 0, loyaltyGift: true, notReturnable: 'LOYALTY_GIFT' })
    const e = await fail(post('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId: 'g-lp', qty: 1 }], refundMethod: cash(), reason: 'x' }))
    expect(e?.code).toBe('RETURN_LOYALTY_GIFT')
    expect(returnErrorMessage(e!.code, e!.details, () => 'Quà A')).toBe('Quà A: quà đổi bằng điểm không trả được — bỏ dòng quà khỏi phiếu.')
  })
})

describe('lỗi máy chủ kế toán → câu dễ hiểu', () => {
  const fromServer = (status: number, code: string, reason: string, extra: Record<string, unknown> = {}) =>
    new ApiError(status, toApiErrorBody({ code, message: 'câu máy chủ', details: { reason, ...extra } }))

  it('bỏ tiền tố POS_, đổi ra câu cho thu ngân (cả đổi hàng qua classifyFailure)', () => {
    const tax = fromServer(409, 'CONFLICT', 'POS_RETURN_TAX_INVOICE', { taxCode: '0312345678' })
    expect(tax.code).toBe('RETURN_TAX_INVOICE')
    expect(classifyFailure(tax)).toEqual({ kind: 'rejected', code: 'RETURN_TAX_INVOICE', message: 'Đơn đã xuất hoá đơn MST 0312345678 — chuyển kế toán lập phiếu trả.' })
    const noWh = fromServer(400, 'VALIDATION_ERROR', 'POS_RETURN_NO_BAD_WAREHOUSE', { branchCode: 'CN01' })
    expect(classifyFailure(noWh).message).toContain('chưa có kho hàng trả lại')
    expect(classifyFailure(fromServer(400, 'VALIDATION_ERROR', 'POS_RETURN_CONDITION', { lineId: 'l1' })).message).toContain('một tình trạng')
    expect(classifyFailure(fromServer(400, 'VALIDATION_ERROR', 'POS_RETURN_LOYALTY_GIFT', { lineId: 'g1', sku: 'QUA1' }), () => 'Quà A').message).toContain('Quà A')
    expect(returnErrorMessage('OUT_OF_STOCK', undefined)).toBeNull()
  })
})
