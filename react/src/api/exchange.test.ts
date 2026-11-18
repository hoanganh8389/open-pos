import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { submitOrder } from './orders'
import type { Bootstrap, CreateOrderResult, Order, OrderDraft, Product, Returnable, ReturnOrder } from './types'

// #22: hoàn ở shop khác cùng MST, hạn đổi trả có duyệt, đổi hàng (phiếu hoàn + đơn mới, đối trừ).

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

const products = () => db.products.filter((x) => x.sendTax && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 5)

function draft(p: Product, qty: number, over: Partial<OrderDraft> = {}): OrderDraft {
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty, taxRate: p.taxRate }])
  return {
    id: uuidv7(),
    reservedCode: boot.reservedCodes.sale[0],
    businessDate: localBusinessDate(),
    shiftId: boot.openShift!.id,
    exportReasonCode: 'XBA',
    customer: { retail: true },
    lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: qty, clientUnitPrice: p.price }],
    promotionSelections: [],
    payment: { mode: 'cash', cashGiven: total },
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
    ...over,
  }
}

const post = <T>(path: string, body: unknown) => api.post<T>(path, body, { idempotencyKey: uuidv7() }).then((r) => r.data)
const codeOf = (p: Promise<unknown>) =>
  p.then(
    () => 'OK',
    (e: ApiError) => e.code,
  )

describe('hoàn ở shop khác', () => {
  it('bootstrap có luật hoàn (3 ngày, cùng MST) và MST chi nhánh', () => {
    expect(boot.returnPolicy).toEqual({ days: 3, crossShop: 'same_tax_code' })
    expect(boot.branch.taxCode).toBeTruthy()
  })

  it('tra đơn theo mã ở mọi shop; shop cùng MST hoàn được, ghi ở shop nhận trả, nhớ shop bán', async () => {
    const o = await api.get<Order>('/pos/orders/lookup', { code: '26002BT10001' })
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info.blockers).toEqual([])
    const ret = await post<ReturnOrder>('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId: o.lines[0]!.lineId, qty: 1 }], refundMethod: 'cash', reason: 'Lỗi NSX' })
    expect(ret.branch?.code).toBe(boot.branch.code)
    expect(ret.sourceBranch?.code).toBe('shop2')
  })

  // NT-BH-030: như module pos kế toán — blocker OTHER_SHOP, phiếu hoàn 409 POS_RETURN_OTHER_SHOP (máy bán nhận RETURN_OTHER_SHOP).
  it('shop khác MST → không hoàn được (OTHER_SHOP, "khác mã số thuế"); mã lạ → NOT_FOUND', async () => {
    const o = await api.get<Order>('/pos/orders/lookup', { code: '26009BT10001' })
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info.blockers.map((b) => b.code)).toEqual(['OTHER_SHOP'])
    expect(info.blockers[0]!.message).toContain('khác mã số thuế')
    expect(await codeOf(post('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId: o.lines[0]!.lineId, qty: 1 }], refundMethod: 'cash', reason: 'x' }))).toBe('RETURN_OTHER_SHOP')
    expect(await codeOf(api.get('/pos/orders/lookup', { code: 'KHONGCO' }))).toBe('NOT_FOUND')
  })
})

describe('hạn đổi trả', () => {
  // NT-BH-030: bỏ người duyệt gõ tay — quá hạn đi yêu cầu trả quá hạn (xem returns-dot-3.test.ts); phiếu gửi approval cũ vẫn bị chặn.
  it('quá 3 ngày → RETURN_EXPIRED; gửi kèm người duyệt gõ tay (cách cũ) cũng không được', async () => {
    const p = products()[0]!
    const { order } = await submitOrder(draft(p, 2), uuidv7())
    db.orders.get(order.id)!.businessDate = '2020-01-01'
    const info = await api.get<Returnable>(`/pos/orders/${order.id}/returnable`)
    expect(info).toMatchObject({ late: true, deadline: '2020-01-04' })
    const base = { orderId: order.id, lines: [{ lineId: order.lines[0]!.lineId, qty: 1 }], refundMethod: 'cash', reason: 'Lỗi NSX' }
    expect(await codeOf(post('/pos/returns', { id: uuidv7(), ...base }))).toBe('RETURN_EXPIRED')
    expect(await codeOf(post('/pos/returns', { id: uuidv7(), ...base, approval: { by: 'Chị Lan (KD)', note: 'Lỗi nhà sản xuất' } }))).toBe('RETURN_EXPIRED')
  })
})

describe('đổi hàng', () => {
  const exchange = (orderId: string, lineId: string, nd: OrderDraft) =>
    post<{ return: ReturnOrder; order: CreateOrderResult }>('/pos/exchanges', {
      id: uuidv7(),
      return: { id: uuidv7(), orderId, lines: [{ lineId, qty: 1 }], refundMethod: 'doi_tru', reason: 'Đổi vị' },
      order: nd,
    })

  it('trả 1 món, lấy món giá cao hơn: phiếu hoàn + đơn mới, đối trừ đúng tiền hoàn, tồn hai mã đúng', async () => {
    const [a, b] = products().sort((x, y) => x.price - y.price)
    const { order } = await submitOrder(draft(a!, 1), uuidv7())
    const stockA = db.stock.get(a!.sku)!
    const stockB = db.stock.get(b!.sku)!
    const refund = order.total
    const nd = draft(b!, 1)
    const due = nd.clientTotal - refund
    nd.payment = { mode: 'split', parts: [{ method: 'doi_tru', amount: refund }, ...(due > 0 ? [{ method: 'cash', amount: due }] : [])] }
    const r = await exchange(order.id, order.lines[0]!.lineId, nd)
    expect(r.return.refundTotal).toBe(refund)
    expect(r.return.refundMethod).toBe('doi_tru')
    expect(r.return.exchangeOrderId).toBe(r.order.order.id)
    expect(db.stock.get(a!.sku)).toBe(stockA + 1)
    expect(db.stock.get(b!.sku)).toBe(stockB - 1)
  })

  it('đơn mới thấp hơn hàng trả → từ chối, không ghi gì', async () => {
    const [a, b] = products().sort((x, y) => y.price - x.price)
    const { order } = await submitOrder(draft(a!, 1), uuidv7())
    const nd = draft(b!, 1)
    nd.payment = { mode: 'split', parts: [{ method: 'doi_tru', amount: nd.clientTotal }] }
    expect(await codeOf(exchange(order.id, order.lines[0]!.lineId, nd))).toBe('VALIDATION_ERROR')
    expect(db.returns.size).toBe(0)
  })

  it('đơn mới hỏng (đối trừ sai số) → phiếu hoàn cũng không còn, tồn trả về như cũ', async () => {
    const [a, b] = products().sort((x, y) => x.price - y.price)
    const { order } = await submitOrder(draft(a!, 1), uuidv7())
    const stockA = db.stock.get(a!.sku)!
    const nd = draft(b!, 1)
    nd.payment = { mode: 'split', parts: [{ method: 'doi_tru', amount: 1000 }, { method: 'cash', amount: nd.clientTotal - 1000 }] }
    expect(await codeOf(exchange(order.id, order.lines[0]!.lineId, nd))).toBe('VALIDATION_ERROR')
    expect(db.returns.size).toBe(0)
    expect(db.stock.get(a!.sku)).toBe(stockA)
    expect(db.orders.get(order.id)!.returnedAmount ?? 0).toBe(0)
  })

  it('bán thường không được dùng đối trừ', async () => {
    const d = draft(products()[0]!, 1)
    d.payment = { mode: 'split', parts: [{ method: 'doi_tru', amount: d.clientTotal }] }
    expect(await codeOf(submitOrder(d, uuidv7()))).toBe('VALIDATION_ERROR')
  })
})
