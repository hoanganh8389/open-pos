import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { customerOverrideOf, einvoice, validTaxCode } from './einvoice'
import { submitOrder } from './orders'
import type { Bootstrap, Order, OrderDraft, Product } from './types'

// Hoá đơn điện tử (C5): tra phiếu bản sao → review → lưu người mua ở PG → phát hành qua plugin Viettel (fake).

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

function product(): Product {
  return db.products.find((x) => x.sendTax && x.taxRate !== null && (db.stock.get(x.sku) ?? 0) >= 3)!
}

async function sell(payment: OrderDraft['payment'] | null = null): Promise<Order> {
  const p = product()
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 1, taxRate: p.taxRate }])
  const draft: OrderDraft = {
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
    customer: { retail: true }, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price }],
    promotionSelections: [], payment: payment ?? { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }
  return (await submitOrder(draft, uuidv7())).order
}

describe('hoá đơn điện tử', () => {
  it('đơn đã bán: tra được phiếu bán bản sao, review có dòng hàng và khách', async () => {
    const order = await sell()
    const s = await einvoice.sale(order.id)
    expect(s).toMatchObject({ orderId: order.id, mirrored: true })
    const r = await einvoice.review(s.saleLedgerId!)
    expect(r.main_items).toHaveLength(1)
    expect(r.sale_code).toBe(order.code)
    expect(r.nothing_to_send).toBe(false)
  })

  it('đơn chưa xong (chờ QR) → chưa có phiếu bán, máy đợi', async () => {
    const order = await sell({ mode: 'qr' })
    expect(await einvoice.sale(order.id)).toMatchObject({ mirrored: false, saleLedgerId: null })
  })

  it('lưu người mua ở PG (MST kiểm khuôn) rồi phát hành; phát hành lại không trùng', async () => {
    const order = await sell()
    const bad = await api.post(`/pos/orders/${order.id}/invoice-buyer`, { taxCode: '12345' }, { idempotencyKey: uuidv7() }).catch((e: ApiError) => e)
    expect((bad as ApiError).code).toBe('VALIDATION_ERROR')
    // NT-BH-034: có MST thì bắt buộc địa chỉ (luật như POS cũ, máy chủ kiểm lại).
    const buyer = { name: 'Nguyễn A', companyName: 'Cty B', taxCode: '0101234567', address: '1 Phố B', email: 'a@b.vn' }
    const saved = await api.post<Order>(`/pos/orders/${order.id}/invoice-buyer`, buyer, { idempotencyKey: uuidv7() })
    expect(saved.data.invoiceBuyer).toMatchObject(buyer)
    const s = await einvoice.sale(order.id)
    expect((await einvoice.review(s.saleLedgerId!)).customer).toMatchObject({ name: 'Nguyễn A', tax_code: '0101234567' })
    const r = await einvoice.issue({ saleLedgerId: s.saleLedgerId!, customer: customerOverrideOf(buyer), excludedItemIds: [], forceUnder24: false })
    expect(r).toMatchObject({ ok: true, invoiceNo: '1001' })
    expect(db.einvoices.get(s.saleLedgerId!)?.buyer).toMatchObject({ customer_tax_code: '0101234567', customer_company_name: 'Cty B' })
    expect(await einvoice.issue({ saleLedgerId: s.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: false })).toMatchObject({ ok: true, alreadySent: true })
  })

  it('hàng chính dưới 24 tháng → cần xác nhận; xác nhận thì phát hành', async () => {
    const order = await sell()
    db.under24Skus.add(order.lines[0]!.sku)
    const s = await einvoice.sale(order.id)
    expect(await einvoice.issue({ saleLedgerId: s.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: false })).toMatchObject({ ok: false, needConfirm: true, under24Skus: [order.lines[0]!.sku] })
    expect(await einvoice.issue({ saleLedgerId: s.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: true })).toMatchObject({ ok: true })
  })

  it('lỗi gửi CQT → phát hành lại bị chặn (requires_retry), Gửi lại thì xong', async () => {
    const order = await sell()
    const s = await einvoice.sale(order.id)
    setScenarios(['einvoice_fail'])
    expect(await einvoice.issue({ saleLedgerId: s.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: false })).toMatchObject({ ok: false, step: 'send_cqt' })
    setScenarios([])
    expect(await einvoice.issue({ saleLedgerId: s.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: false })).toMatchObject({ ok: false, requiresRetry: true })
    expect(await einvoice.retry(s.saleLedgerId!, {}, [])).toMatchObject({ ok: true, invoiceNo: '1001' })
    expect(db.einvoiceRetries).toEqual([{ saleLedgerId: s.saleLedgerId, excluded: [] }])
  })

  it('MST: 10 số, 10 số + 3 số chi nhánh; trống được', () => {
    expect(['', '0101234567', '0101234567-001', '0101234567001'].every(validTaxCode)).toBe(true)
    expect(['123', '01012345678', 'abc0101234567'].some(validTaxCode)).toBe(false)
  })
})
