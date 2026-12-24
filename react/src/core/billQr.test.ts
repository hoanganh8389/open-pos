// [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: bill đơn ship ghi nợ in QR chuyển khoản (T9–T12) (đóng góp)
import { describe, expect, it } from 'vitest'
import type { BillQr } from '@/api/qrGateway'
import type { Order } from '@/api/types'
import { billQrAmount, needsBillQr } from './billQr'
import { buildReceipt, buildZReceipt, renderReceiptHtml } from './receipt'

const ON = { sellOnCredit: true, shipCollect: true }
const v1: Order = {
  id: 'o1',
  code: 'HD-CH01-000123',
  status: 'completed',
  businessDate: '2026-12-24',
  createdAt: new Date(2026, 11, 24, 9, 0, 0).toISOString(),
  customer: { id: '0912137002', name: 'Chị Lan', phone: '0912137002' },
  lines: [{ lineId: 'l1', productId: '1', sku: 'SUA300', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 300000, name: 'Sữa 300', unitRatio: 1, unitPrice: 300000, taxRate: 8, amount: 277778, taxAmount: 22222, promoDiscount: 0, promotions: [] }],
  subtotal: 277778,
  taxTotal: 22222,
  total: 300000,
  payment: { mode: 'cash', cashGiven: 0, debt: 330000 },
  debt: { amount: 330000, ship: 30000 },
  shipCollect: { amount: 30000, debt: 30000, payments: [] },
  flags: { oversold: false, promoMismatch: false },
  promotions: [],
  mirror: { status: 'pending' },
}
const qr = (amount: number): BillQr => ({ payload: `000201010212TEST${amount}6304ABCD`, content: 'TT HD-CH01-000123', amount, bankName: 'VietinBank', accountNo: '108000000001', accountName: 'TGS TEST' })

describe('NT-BH-137 — QR trên bill đơn ship ghi nợ', () => {
  it('T9: V1 — có QR, số tiền = số còn nợ của đơn 330.000, nội dung TT <mã>, tài khoản shop; QR nằm dưới khối thanh toán', () => {
    expect(needsBillQr(v1, ON)).toBe(true)
    expect(billQrAmount(v1)).toBe(330000)
    const m = buildReceipt(v1, { store: { name: 'Shop 1' }, cashier: 'A', billQr: qr(330000) })
    expect(m.payQr?.lines).toEqual(['Quét để chuyển khoản · 330.000', 'VietinBank · 108000000001', 'TGS TEST', 'Nội dung: TT HD-CH01-000123'])
    expect(m.payment.map((r) => [r.label, r.value])).toContainEqual(['Còn nợ', '330.000'])
    const html = renderReceiptHtml(m)
    expect(html).toContain('<svg')
    expect(html).toContain('aria-label="Mã QR chuyển khoản"')
    expect(html.indexOf('r-payqr')).toBeGreaterThan(html.indexOf('Còn nợ'))
    // Bill Z của cùng đơn không in QR.
    expect(buildZReceipt({ ...v1, zBill: { code: 'HD-CH01-000123Z', lines: v1.lines } }, { store: { name: 'Shop 1' }, cashier: 'A', billQr: qr(330000) })?.payQr).toBeUndefined()
  })

  it('T10: không QR — đơn trả đủ (V4), đơn ghi nợ không ship, công tắc tắt (bill nhánh main), bill thử', () => {
    expect(needsBillQr({ ...v1, debt: undefined }, ON)).toBe(false)
    expect(needsBillQr({ ...v1, shipCollect: undefined }, ON)).toBe(false)
    expect(needsBillQr(v1, { sellOnCredit: false, shipCollect: true })).toBe(false)
    expect(needsBillQr(v1, { sellOnCredit: true, shipCollect: false })).toBe(false)
    expect(needsBillQr(v1, ON, true)).toBe(false)
    expect(buildReceipt(v1, { store: { name: 'Shop 1' }, cashier: 'A', test: true, billQr: qr(330000) }).payQr).toBeUndefined()
  })

  it('T11: website không trả QR (shop chưa khai tài khoản) → bill in như cũ, không QR', () => {
    const m = buildReceipt(v1, { store: { name: 'Shop 1' }, cashier: 'A', billQr: null })
    expect(m.payQr).toBeUndefined()
    expect(renderReceiptHtml(m)).not.toContain('r-payqr"')
  })

  it('T12 (V5): in lại sau Thu nợ 100.000 → số QR = số còn nợ mới nhất 230.000; hết nợ thì không QR', () => {
    expect(billQrAmount({ ...v1, debt: { amount: 330000, ship: 30000, collected: 100000, remaining: 230000 } })).toBe(230000)
    expect(needsBillQr({ ...v1, debt: { amount: 330000, collected: 330000, remaining: 0 } }, ON)).toBe(false)
  })
})
