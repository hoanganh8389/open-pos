import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { expireQr } from '@/mocks/qr'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { submitOrder } from './orders'
import { qrGateway, qrGatewayUrl } from './qrGateway'
import type { Bootstrap, Order, OrderDraft, Product, StockLevel } from './types'

// Đơn QR chuyển khoản (C2; docs 10 Q2 = B, QRa–c): module pos giữ tồn + chốt đơn khi WP báo; cổng WP tạo mã, khớp
// sao kê (đúng mã phiếu + đúng tiền), bấm tay có lưu vết.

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

function product(min: number): Product {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && (db.stock.get(x.sku) ?? 0) >= min)
  if (!p) throw new Error('fixture thiếu sản phẩm')
  return p
}

function draft(p: Product, qty: number, payment: OrderDraft['payment']): OrderDraft {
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
    payment: payment.mode === 'split' && payment.parts.length === 0 ? { mode: 'split', parts: [{ method: 'qr', amount: total }] } : payment,
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
  }
}

const totalOf = (p: Product, qty: number) => cartTotals([{ sku: p.sku, unitPrice: p.price, qty, taxRate: p.taxRate }]).total

async function stock(sku: string) {
  const [l] = await api.get<StockLevel[]>('/pos/stock', { skus: sku })
  return l!
}

async function qrOrder(qty = 2, payment: OrderDraft['payment'] = { mode: 'qr' }) {
  const p = product(qty + 3)
  const before = (await stock(p.sku)).available
  const { order } = await submitOrder(draft(p, qty, payment), uuidv7())
  const session = await qrGateway.open({ orderId: order.id, code: order.code, amount: order.qr!.amount, expiresAt: order.qr!.expiresAt })
  return { p, before, order, session }
}

const bankCredit = (description: string, amount: number) =>
  fetch(qrGatewayUrl('/__bank'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ description, amount }) })

const getOrder = (id: string) => api.get<Order>(`/pos/orders/${id}`)

async function codeOf(p: Promise<unknown>) {
  try {
    await p
    return 'OK'
  } catch (e) {
    return e instanceof ApiError ? e.code : String(e)
  }
}

describe('đơn QR chuyển khoản', () => {
  it('tạo đơn: chờ chuyển khoản, giữ tồn 5 phút; mã QR mang đúng mã phiếu', async () => {
    const { p, before, order, session } = await qrOrder()
    expect(order.status).toBe('awaiting_payment')
    expect(order.qr).toMatchObject({ amount: order.total, status: 'waiting' })
    expect(Date.parse(order.qr!.expiresAt) - Date.now()).toBeGreaterThan(4 * 60_000)
    expect(await stock(p.sku)).toMatchObject({ available: before - 2, held: 2 })
    expect(session).toMatchObject({ status: 'waiting', amount: order.total, content: `TT QR ${order.code} TGSSHOP1` })
    // Mở lại hộp: cùng hạn → cùng mã, không sinh mã mới.
    const again = await qrGateway.open({ orderId: order.id, code: order.code, amount: order.total, expiresAt: order.qr!.expiresAt })
    expect(again.paymentId).toBe(session.paymentId)
  })

  it('ngân hàng báo có đúng mã + đúng tiền → WP báo module pos, đơn hoàn tất, trừ tồn', async () => {
    const { p, before, order } = await qrOrder()
    await bankCredit(`MBVCB.123 TT QR ${order.code} TGSSHOP1 chuyen tien`, order.total)
    const s = await qrGateway.status(order.id)
    expect(s).toMatchObject({ status: 'paid', notify: 'done' })
    const done = await getOrder(order.id)
    expect(done.status).toBe('completed')
    expect(done.qr).toMatchObject({ status: 'paid', paymentRef: s.paymentId })
    expect(done.qr!.manual).toBeUndefined()
    expect(await stock(p.sku)).toMatchObject({ available: before - 2, held: 0 })
  })

  it('đúng mã sai tiền → báo lệch, chưa chốt; mã nằm giữa chuỗi số dài hơn không tính', async () => {
    const { order } = await qrOrder()
    await bankCredit(`TT QR ${order.code} TGSSHOP1`, order.total - 1000)
    await bankCredit(`TT QR 9${order.code}9`, order.total)
    expect((await qrGateway.status(order.id)).status).toBe('amount_mismatch')
    expect((await getOrder(order.id)).status).toBe('awaiting_payment')
  })

  it('bấm "Đã thanh toán": lưu người bấm, ghi chú, ngân hàng đã thấy tiền chưa', async () => {
    const { order } = await qrOrder()
    const s = await qrGateway.confirm(order.id, 'thấy GD 14:05 trên merchant')
    expect(s.status).toBe('paid')
    const done = await getOrder(order.id)
    expect(done.status).toBe('completed')
    expect(done.qr!.manual).toMatchObject({ by: { id: db.session.user.id }, note: 'thấy GD 14:05 trên merchant', bankSawPayment: false })
    expect(done.qr!.manual!.waitedSeconds).toBeGreaterThanOrEqual(0)
  })

  it('hết hạn: nhả tồn, đơn vẫn chờ; bấm tay trong ngày khi còn hàng thì chốt được', async () => {
    const { p, before, order } = await qrOrder()
    expireQr(order.id)
    expect((await getOrder(order.id)).qr!.status).toBe('expired')
    expect(await stock(p.sku)).toMatchObject({ available: before, held: 0 })
    await qrGateway.confirm(order.id, '')
    expect((await getOrder(order.id)).status).toBe('completed')
    expect((await stock(p.sku)).available).toBe(before - 2)
  })

  it('hết hạn: bấm tay khi đã hết hàng → OUT_OF_STOCK; đơn ngày trước → QR_EXPIRED', async () => {
    const { p, order } = await qrOrder()
    expireQr(order.id)
    db.stock.set(p.sku, 1)
    expect(await codeOf(qrGateway.confirm(order.id, ''))).toBe('rejected')
    expect((await getOrder(order.id)).status).toBe('awaiting_payment')
    const r = await api.post<Order>(`/pos/orders/${order.id}/qr/renew`, {}, { idempotencyKey: uuidv7() }).catch((e: ApiError) => e)
    expect((r as ApiError).code).toBe('OUT_OF_STOCK')
    db.stock.set(p.sku, 50)
    db.orders.get(order.id)!.businessDate = '2020-01-01'
    expect(await codeOf(api.post(`/pos/orders/${order.id}/qr/renew`, {}, { idempotencyKey: uuidv7() }))).toBe('QR_EXPIRED')
  })

  it('hết hạn nhưng ngân hàng đã báo có → vẫn nhận (khách đã trả), thiếu hàng thì gắn cờ bán âm', async () => {
    const { p, order } = await qrOrder()
    expireQr(order.id)
    db.stock.set(p.sku, 0)
    await bankCredit(`TT QR ${order.code} TGSSHOP1`, order.total)
    expect((await qrGateway.status(order.id)).status).toBe('paid')
    const done = await getOrder(order.id)
    expect(done.status).toBe('completed')
    expect(done.flags.oversold).toBe(true)
  })

  it('tạo mã mới: gia hạn giữ tồn, mã cũ huỷ, mã mới cùng nội dung', async () => {
    const { p, before, order, session } = await qrOrder()
    expireQr(order.id)
    const { data: renewed } = await api.post<Order>(`/pos/orders/${order.id}/qr/renew`, {}, { idempotencyKey: uuidv7() })
    expect(renewed.qr!.status).toBe('waiting')
    expect(await stock(p.sku)).toMatchObject({ available: before - 2, held: 2 })
    const fresh = await qrGateway.regenerate(order.id, renewed.qr!.expiresAt)
    expect(fresh.paymentId).not.toBe(session.paymentId)
    expect(fresh.content).toBe(session.content)
    expect(fresh.expiresAt).toBe(renewed.qr!.expiresAt)
  })

  it('chia tiền có phần QR: phần còn lại thu ngay, đơn chờ đúng số tiền phần QR', async () => {
    const p = product(5)
    const total = totalOf(p, 1)
    const parts = [
      { method: 'cash', amount: 1000 },
      { method: 'qr', amount: total - 1000 },
    ]
    const { order } = await submitOrder(draft(p, 1, { mode: 'split', parts }), uuidv7())
    expect(order.status).toBe('awaiting_payment')
    expect(order.qr!.amount).toBe(total - 1000)
    const s = await qrGateway.open({ orderId: order.id, code: order.code, amount: order.qr!.amount, expiresAt: order.qr!.expiresAt })
    expect(s.amount).toBe(total - 1000)
    // Hai phần QR không được.
    const two = draft(p, 1, { mode: 'split', parts: [{ method: 'qr', amount: total - 1000 }, { method: 'qr', amount: 1000 }] })
    expect(await codeOf(submitOrder(two, uuidv7()))).toBe('VALIDATION_ERROR')
  })

  it('module pos: số tiền khác phần QR → PAYMENT_MISMATCH; đơn đã huỷ → CONFLICT; báo lại cùng mã → trả đơn', async () => {
    const { order, session } = await qrOrder()
    const notify = (amount: number, ref = session.paymentId) =>
      api.post<Order>('/pos/payments/qr/notify', { orderId: order.id, paymentRef: ref, amount, paidAt: new Date().toISOString() })
    expect(await codeOf(notify(order.total + 1))).toBe('PAYMENT_MISMATCH')
    expect((await notify(order.total)).data.status).toBe('completed')
    expect((await notify(order.total)).data.status).toBe('completed')

    const other = await qrOrder()
    await api.post(`/pos/orders/${other.order.id}/cancel`, {}, { idempotencyKey: uuidv7() })
    expect(await codeOf(api.post('/pos/payments/qr/notify', { orderId: other.order.id, paymentRef: other.session.paymentId, amount: other.order.total, paidAt: new Date().toISOString() }))).toBe('CONFLICT')
  })

  // [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: QR trên bill đơn ship ghi nợ — chỉ đọc, không tạo thanh toán ở cổng (đóng góp)
  it('NT-BH-137: GET /qr/bill trả chuỗi VietQR + nội dung "TT <mã đơn>" + số tiền; không tạo bản ghi thanh toán; thiếu tiền → 422', async () => {
    const before = db.qrPayments.size
    const b = await qrGateway.bill('HD-CH01-000123', 330000)
    expect(b).toMatchObject({ content: 'TT HD-CH01-000123', amount: 330000, accountNo: expect.any(String) })
    expect(b.payload.startsWith('000201')).toBe(true)
    expect(db.qrPayments.size).toBe(before)
    await expect(qrGateway.bill('HD1', 0)).rejects.toMatchObject({ status: 422 })
  })
})
