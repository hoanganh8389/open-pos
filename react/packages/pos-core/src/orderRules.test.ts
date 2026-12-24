import { describe, expect, it } from 'vitest'
import { checkOrderDraft, type RuleContext, type RuleDraft, type RuleItem } from './orderRules'

// [2026-12-24 Võ Hoàng] G5 — ca đơn vị của luật kiểm đơn (ví dụ kế hoạch §4.4: đơn bị sửa tổng 1.000đ thì WP từ chối) (đóng góp)

const catalog: Record<string, RuleItem> = {
  SUA400: { sku: 'SUA400', taxRate: 8, sellable: true, units: [{ unit: 'Hộp', ratio: 1, price: 216000 }, { unit: 'Thùng', ratio: 24, price: 5000000 }] },
  KCT: { sku: 'KCT', taxRate: 0, sellable: true, units: [{ unit: 'Gói', ratio: 1, price: 5500 }] },
  NOTAX: { sku: 'NOTAX', taxRate: null, sellable: true, units: [{ unit: 'Hộp', ratio: 1, price: 10000 }] },
  STOP: { sku: 'STOP', taxRate: 10, sellable: false, units: [{ unit: 'Hộp', ratio: 1, price: 10000 }] },
  NOPRICE: { sku: 'NOPRICE', taxRate: 10, sellable: true, units: [{ unit: 'Hộp', ratio: 1, price: null }] },
}
const ctx: RuleContext = { catalog, allowManual: true, cashMethods: ['TM'], minTotal: 0 }
const line = (over: Partial<RuleDraft['lines'][number]> = {}) => ({ lineId: 'L1', sku: 'SUA400', unitName: 'Hộp', unitQty: 3, clientUnitPrice: 216000, ...over })
const draft = (over: Partial<RuleDraft> = {}): RuleDraft => ({ lines: [line()], payment: { mode: 'cash', cashGiven: 648000 }, clientTotal: 648000, ...over })
const codes = (d: RuleDraft, c: RuleContext = ctx) => checkOrderDraft(d, c).issues.map((i) => i.code)

describe('checkOrderDraft', () => {
  it('đơn đúng: 3 hộp SUA400 = 648.000đ, tách thuế 8% ngược, tiền thối', () => {
    const r = checkOrderDraft(draft({ payment: { mode: 'cash', cashGiven: 700000 } }), ctx)
    expect(r.ok).toBe(true)
    expect(r.total).toBe(648000)
    expect(r.subtotal).toBe(600000)
    expect(r.taxTotal).toBe(48000)
    expect(r.change).toBe(52000)
  })

  it('máy gửi tổng bị sửa 1.000đ → TOTAL_MISMATCH (kế hoạch §4.4); lệch 1 đồng cũng chặn', () => {
    expect(codes(draft({ clientTotal: 1000, payment: { mode: 'cash', cashGiven: 1000 } }))).toEqual(['TOTAL_MISMATCH', 'CASH_INSUFFICIENT'])
    expect(codes(draft({ clientTotal: 648001, payment: { mode: 'cash', cashGiven: 648001 } }))).toEqual(['TOTAL_MISMATCH'])
  })

  it('giá máy khác bảng giá → PRICE_CHANGED; không có giá → NO_PRICE; thuế chưa khai, ngừng bán, ĐVT lạ', () => {
    expect(codes(draft({ lines: [line({ clientUnitPrice: 200000 })] }))).toContain('PRICE_CHANGED')
    expect(codes(draft({ lines: [line({ sku: 'NOPRICE', clientUnitPrice: 0 })], clientTotal: 0, payment: { mode: 'cash', cashGiven: 0 } }))).toEqual(['NO_PRICE'])
    expect(codes(draft({ lines: [line({ sku: 'NOTAX', clientUnitPrice: 10000 })] }))).toContain('TAX_NOT_DECLARED')
    expect(codes(draft({ lines: [line({ sku: 'STOP' })] }))).toContain('NOT_SELLABLE')
    expect(codes(draft({ lines: [line({ sku: 'KHONGCO' })] }))).toContain('NOT_SELLABLE')
    expect(codes(draft({ lines: [line({ unitName: 'Lốc' })] }))).toContain('UNIT_UNKNOWN')
    expect(codes(draft({ lines: [line({ unitName: ' hộp ' })] }))).toEqual([])
  })

  it('giảm tay: cần quyền + lý do; % ra nửa đồng làm tròn thành tiền (5.500 giảm 7,5% = 5.088)', () => {
    const d = draft({ lines: [line({ sku: 'KCT', unitName: 'Gói', unitQty: 1, clientUnitPrice: 5500, manualDiscount: { kind: 'percent', value: 7.5 }, manualReason: 'Hàng móp' })], clientTotal: 5088, payment: { mode: 'cash', cashGiven: 5088 } })
    const r = checkOrderDraft(d, ctx)
    expect(r.issues).toEqual([])
    expect(r.lines[0]).toMatchObject({ gross: 5088, discount: 412 })
    expect(codes(d, { ...ctx, allowManual: false })).toEqual(['MANUAL_DISCOUNT'])
    expect(codes({ ...d, lines: [{ ...d.lines[0]!, manualReason: '  ' }] })).toEqual(['MANUAL_REASON_REQUIRED'])
  })

  it('giảm vượt thành tiền / giảm chương trình không có policyRef / vừa giảm tay vừa giảm chương trình → DISCOUNT_INVALID', () => {
    expect(codes(draft({ lines: [line({ manualDiscount: { kind: 'amount', value: 700000 }, manualReason: 'x' })] }))).toContain('DISCOUNT_INVALID')
    expect(codes(draft({ lines: [line({ promoDiscount: 10000 })], clientTotal: 638000, payment: { mode: 'cash', cashGiven: 638000 } }))).toEqual(['DISCOUNT_INVALID', 'TOTAL_MISMATCH', 'CASH_INSUFFICIENT'])
    const ok = draft({ lines: [line({ promoDiscount: 10000, policyRef: { key: 'CT1', version: 1, line: 'discount' } })], clientTotal: 638000, payment: { mode: 'cash', cashGiven: 638000 } })
    expect(codes(ok)).toEqual([])
  })

  it('quà phải có chương trình (policyRef gift / promotionId) hoặc là quà tay có quyền + lý do', () => {
    const gift = { lineId: 'G1', sku: 'KCT', unitName: 'Gói', unitQty: 1, clientUnitPrice: 0, isGift: true }
    expect(codes(draft({ lines: [line(), gift] }))).toEqual(['GIFT_WITHOUT_POLICY'])
    expect(codes(draft({ lines: [line(), { ...gift, promotionId: 7 }] }))).toEqual([])
    expect(codes(draft({ lines: [line(), { ...gift, giftKey: 'tay:G1', manualReason: 'Khách quen' }] }))).toEqual([])
    expect(codes(draft({ lines: [line(), { ...gift, giftKey: 'tay:G1', manualReason: 'Khách quen' }] }), { ...ctx, allowManual: false })).toEqual(['MANUAL_DISCOUNT'])
  })

  it('chế độ local trước G8: chỉ tiền mặt — QR / ghi nợ / hình thức khác / nợ một phần bị từ chối; chia tiền phải đủ từng đồng', () => {
    expect(codes(draft({ payment: { mode: 'qr' } }))).toEqual(['PAYMENT_METHOD_NOT_ALLOWED'])
    expect(codes(draft({ payment: { mode: 'credit' } }))).toEqual(['PAYMENT_METHOD_NOT_ALLOWED'])
    expect(codes(draft({ payment: { mode: 'split', parts: [{ method: 'TM', amount: 600000 }, { method: 'CK', amount: 48000 }] } }))).toEqual(['PAYMENT_METHOD_NOT_ALLOWED'])
    expect(codes(draft({ payment: { mode: 'split', parts: [{ method: 'TM', amount: 647999 }] } }))).toEqual(['PAYMENT_MISMATCH'])
    expect(codes(draft({ payment: { mode: 'cash', cashGiven: 600000, debt: 48000 } }))).toEqual(['DEBT_NOT_ALLOWED', 'CASH_INSUFFICIENT'])
  })

  it('voucher / đổi điểm / ship thu hộ chưa có ở local; số phiếu dạng BH… / TL… của kế toán bị từ chối', () => {
    expect(codes(draft({ loyalty: { redeem: ['lp_1'] } }))).toEqual(['VOUCHER_NOT_AVAILABLE'])
    expect(codes(draft({ shipCollect: { amount: 20000 } }))).toEqual(['SHIP_COLLECT_NOT_ALLOWED'])
    expect(codes(draft({ reservedCode: 'BH2612000001' }))).toEqual(['CODE_FROM_KETOAN'])
    expect(codes(draft({ reservedCode: 'CN01BT10000' }))).toEqual([])
  })

  it('đơn rỗng, số lượng 0 / âm, dưới tổng tối thiểu', () => {
    expect(codes(draft({ lines: [], clientTotal: 0, payment: { mode: 'cash', cashGiven: 0 } }))).toEqual(['EMPTY_ORDER'])
    expect(codes(draft({ lines: [line({ unitQty: 0 })], clientTotal: 0, payment: { mode: 'cash', cashGiven: 0 } }))).toEqual(['QTY_INVALID'])
    expect(codes(draft(), { ...ctx, minTotal: 1_000_000 })).toEqual(['BELOW_MIN_TOTAL'])
  })
})
