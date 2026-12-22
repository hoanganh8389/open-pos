import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { exchangeTicket } from '@/api/auth'
import { ApiError, api, moduleRoute, toApiErrorBody } from '@/api/client'
import type { Bootstrap, Order, OrderDraft, Product } from '@/api/types'
import { buildReceipt } from '@/features/receipt/receipt'
import { buildDraft, classifyFailure, localBusinessDate } from '@/features/checkout/checkout'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import type { PricedTab } from '@/features/promotions/pricing'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { allocate, applyShopVouchers, issuedVoucherLines, voucherCodes, type ShopVoucher } from './shopVoucher'

// Kế toán NT-BH-026: voucher TGS (chiết khấu) / hãng (dòng thanh toán) ở máy bán, voucher lần mua sau in trên bill.

const line = (sku: string, unitPrice: number, qty = 1) => ({ lineId: sku, productId: sku, sku, name: sku, unitName: 'Hộp', unitRatio: 1, unitPrice, qty, taxRate: 8, sendTax: true, promoDiscount: 0 })
const priced = (lines: ReturnType<typeof line>[]): PricedTab => ({
  lines, promoDiscount: 0, totals: cartTotals(lines.map((l) => ({ sku: l.sku, unitPrice: l.unitPrice, qty: l.qty, taxRate: l.taxRate }))),
})
const v = (p: Partial<ShopVoucher>): ShopVoucher => ({
  code: 'V1', campaignName: 'Đợt', kind: 'cash', issuer: 'tgs', paymentMethodCode: null, faceValue: 20_000, minOrder: 0, expiresOn: null, usable: true, applicableSkus: null, ...p,
})

describe('tính voucher trên máy', () => {
  it('voucher TGS 20K: chiết khấu chia vào dòng, tổng giảm đúng 20K', () => {
    const r = applyShopVouchers(priced([line('A', 60_000), line('B', 40_000)]), [v({})])
    expect(r.priced.totals.total).toBe(80_000)
    expect(r.priced.lines.map((l) => l.voucherDiscount)).toEqual([12_000, 8_000])
    expect(r.uses).toEqual([{ code: 'V1', issuer: 'tgs', amount: 20_000, campaignName: 'Đợt' }])
    expect(r.payments).toEqual([])
  })
  it('voucher hãng 50K cho đơn 30K: dòng thanh toán 30K, phần dư mất, tổng hoá đơn giữ nguyên', () => {
    const r = applyShopVouchers(priced([line('A', 30_000)]), [v({ code: 'ABB', issuer: 'brand', faceValue: 50_000, paymentMethodCode: 'VC-ABBOTT' })])
    expect(r.priced.totals.total).toBe(30_000)
    expect(r.payments).toEqual([{ methodCode: 'VC-ABBOTT', amount: 30_000 }])
    expect(voucherCodes(r)).toEqual(['ABB'])
  })
  it('lần mua sau: chỉ trừ ở dòng áp dụng; mã không còn gì để trừ / không dùng được → báo, không áp', () => {
    const r = applyShopVouchers(priced([line('BIOMIL', 300_000), line('SP', 100_000)]), [v({ faceValue: 30_000, applicableSkus: ['BIOMIL'] })])
    expect(r.priced.lines.map((l) => l.voucherDiscount ?? 0)).toEqual([30_000, 0])
    const full = applyShopVouchers(priced([line('A', 30_000)]), [v({ code: 'B1', issuer: 'brand', faceValue: 50_000, paymentMethodCode: 'X' }), v({ code: 'B2', issuer: 'brand', paymentMethodCode: 'X' }), v({ code: 'N', usable: false, message: 'Hết hạn' })])
    expect(full.errors).toEqual({ B2: 'Đơn không còn tiền phải trả để trừ — bỏ bớt voucher', N: 'Hết hạn' })
    expect(voucherCodes(full)).toEqual(['B1'])
  })
  // [2026-11-27 Võ Hoàng] NT-BH-050: voucher giảm % có trần — cùng cách module voucher tính ở máy chủ.
  it('voucher % : 10% đơn 300K tối đa 20K → trừ 20K; đơn 100K → 10K; lần mua sau tính trên dòng áp dụng; làm tròn đồng nửa lên', () => {
    const pct = v({ code: 'P', faceValue: 0, discountType: 'percent', discountPercent: 10, maxDiscount: 20_000 })
    expect(applyShopVouchers(priced([line('A', 100_000, 3)]), [pct]).uses[0]!.amount).toBe(20_000)
    expect(applyShopVouchers(priced([line('A', 100_000)]), [pct]).uses[0]!.amount).toBe(10_000)
    const np = v({ code: 'Q', faceValue: 0, discountType: 'percent', discountPercent: 10, maxDiscount: null, applicableSkus: ['BIOMIL'] })
    const r = applyShopVouchers(priced([line('BIOMIL', 300_000), line('SP', 100_000)]), [np])
    expect(r.priced.lines.map((l) => l.voucherDiscount ?? 0)).toEqual([30_000, 0])
    expect(applyShopVouchers(priced([line('A', 99_999)]), [v({ code: 'R', faceValue: 0, discountType: 'percent', discountPercent: 7.5, maxDiscount: null })]).uses[0]!.amount).toBe(7_500)
  })
  it('chia tiền không lệch đồng', () => {
    expect(allocate(100, [1, 1, 1])).toEqual([34, 33, 33])
  })
})

describe('nối kế toán', () => {
  it('đường voucher sang module voucher; lỗi VOUCHER_* giữ mã, câu dễ hiểu', () => {
    expect(moduleRoute('/pos/vouchers/customer', true)).toBe('/voucher/customer')
    const body = toApiErrorBody({ code: 'VALIDATION_ERROR', message: 'Voucher ABB-001 đã dùng ở đơn HD2611000001', details: { reason: 'VOUCHER_USED', items: [{ code: 'ABB-001' }] } })
    expect(body).toMatchObject({ code: 'VOUCHER_USED', details: [{ code: 'ABB-001' }] })
    const f = classifyFailure(new ApiError(400, body))
    expect(f).toMatchObject({ kind: 'rejected', code: 'VOUCHER_USED' })
    expect(f.message).toContain('HD2611000001')
    expect(f.message).toContain('Bỏ voucher đó khỏi đơn')
  })
  it('đơn gửi mã voucher đã áp; bill in voucher TGS, dòng thanh toán voucher hãng, mã voucher lần mua sau', () => {
    const tab = { id: 't1', no: 1, lines: [], note: '', customer: { name: 'Lan', phone: '0901234567' } } as unknown as InvoiceTab
    const d = buildDraft(tab, { shiftId: 's', promotionsVersion: '', minTotal: 0, businessDate: '2026-11-18' }, { mode: 'cash', cashGiven: 0 }, priced([line('A', 30_000)]), ['ABB'])
    expect((d as OrderDraft & { vouchers?: string[] }).vouchers).toEqual(['ABB'])
    const order = {
      id: 'o', code: 'HD1', status: 'completed', businessDate: '2026-11-18', createdAt: '2026-11-18T03:00:00Z', customer: { id: '', name: 'Lan', phone: '0901234567' },
      lines: [], subtotal: 27_778, taxTotal: 2_222, total: 30_000, payment: { mode: 'cash', cashGiven: 0, change: 0 }, flags: { oversold: false, promoMismatch: false }, promotions: [],
      branch: { code: 'CN01', name: 'CN01' }, mirror: { status: 'pending' },
      voucherUses: [{ code: 'ABB', issuer: 'brand', amount: 30_000, campaignName: 'Abbott 50K', methodCode: 'VC' }],
      issuedVouchers: [{ code: 'LABC', campaignName: 'Biomil 30K', faceValue: 30_000, expiresOn: '2026-12-17' }],
    } as unknown as Order
    const r = buildReceipt(order, { store: { name: 'Shop' }, cashier: 'Thu ngân' })
    const rows = JSON.stringify(r)
    expect(rows).toContain('Voucher ABB (Abbott 50K)')
    expect(rows).toContain('LABC')
    expect(issuedVoucherLines((order as unknown as { issuedVouchers: never }).issuedVouchers)[0]!.label).toContain('HSD 17/12/2026')
  })
})

describe('API giả (MSW)', () => {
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

  const product = () => db.products.find((x) => x.sendTax && x.taxRate !== null && x.price >= 60_000 && (db.stock.get(x.sku) ?? 0) >= 5)!
  const order = (p: Product, vouchers: string[], total: number, cashGiven: number, over: Partial<OrderDraft> = {}) => ({
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
    customer: { phone: '0901234567', name: 'Lan' }, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price }],
    promotionSelections: [], payment: { mode: 'cash', cashGiven }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion, vouchers, ...over,
  })

  it('voucher còn hạn của khách; dùng TGS + hãng ở một đơn; dùng lại → từ chối; khách khác → không thuộc khách', async () => {
    const p = product()
    const list = await api.get<ShopVoucher[]>('/pos/vouchers/customer', { phone: '0901234567', skus: p.sku, total: p.price })
    expect(list.map((x) => [x.code, x.usable])).toEqual([['TGS20K-DEMO', true], ['ABB50K-DEMO', true]])
    const due = p.price - 20_000 - Math.min(50_000, p.price - 20_000)
    const r = await api.post<{ order: Order }>('/pos/orders', order(p, ['TGS20K-DEMO', 'ABB50K-DEMO'], p.price - 20_000, due), { idempotencyKey: uuidv7() })
    const o = r.data.order as Order & { voucherUses: { code: string; amount: number }[] }
    expect(o.total).toBe(p.price - 20_000)
    expect(o.voucherUses.map((u) => u.code)).toEqual(['TGS20K-DEMO', 'ABB50K-DEMO'])
    const again = await api.post('/pos/orders', order(p, ['TGS20K-DEMO'], p.price - 20_000, p.price), { idempotencyKey: uuidv7() }).catch((e: ApiError) => e)
    expect((again as ApiError).message).toContain('đã dùng ở đơn')
    const other = await api.get<ShopVoucher[]>('/pos/vouchers/customer', { phone: '0909999999', code: 'ABB50K-DEMO', skus: p.sku, total: p.price })
    expect(other[0]).toMatchObject({ usable: false, reason: 'VOUCHER_NOT_OWNER' })
  })

  it('kịch bản voucher_next_purchase: đơn có khách trả voucher lần mua sau để in bill', async () => {
    setScenarios(['voucher_next_purchase'])
    const p = product()
    const r = await api.post<{ order: Order }>('/pos/orders', order(p, [], p.price, p.price), { idempotencyKey: uuidv7() })
    expect((r.data.order as Order & { issuedVouchers?: unknown[] }).issuedVouchers).toEqual([expect.objectContaining({ faceValue: 30_000, campaignName: 'Lần mua sau 30K' })])
  })
})
