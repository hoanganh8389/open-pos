import { describe, expect, it } from 'vitest'
import { cartTotals } from '@tgs/pos-core'
import { withLoyaltyVoucher, type PricedTab } from './pricing'

// NT-BH-020 bước 2: máy nối kế toán trừ voucher đổi điểm sau khuyến mại Core; tổng = tổng trước − tiền voucher (máy chủ cùng tổng).
const line = (lineId: string, unitPrice: number, qty: number) => ({ lineId, productId: lineId, sku: lineId, name: lineId, unitName: 'Lon', unitRatio: 1, unitPrice, qty, taxRate: 8, sendTax: true, promoDiscount: 0 })
const priced = (lines: ReturnType<typeof line>[]): PricedTab => ({ lines, totals: cartTotals(lines.map((l) => ({ sku: l.sku, unitPrice: l.unitPrice, qty: l.qty, taxRate: l.taxRate }))), promoDiscount: 0 })
const VC = { code: 'TGS50-AAAA0000', name: 'Voucher 50.000đ', customerId: '0901234567', discountType: 'fixed' as const, discountValue: 50_000, maxDiscount: 0, minOrderAmount: 0, expiresAt: null, status: 'active' as const }

describe('voucher đổi điểm trên máy nối kế toán', () => {
  it('325.000 − 50.000 = 275.000 (trước thuế 254.630, thuế 20.370), dòng mang tiền giảm', () => {
    const r = withLoyaltyVoucher(priced([line('100021001', 325_000, 1)]), VC, '0901234567')
    expect(r.error).toBeUndefined()
    expect(r.priced.totals).toMatchObject({ total: 275_000, subtotal: 254_630, tax: 20_370 })
    expect(r.priced.lines[0]!.voucherDiscount).toBe(50_000)
  })
  it('nhiều dòng: chia đủ từng đồng theo thành tiền', () => {
    const r = withLoyaltyVoucher(priced([line('a', 100_001, 1), line('b', 200_000, 1), line('c', 33_333, 1)]), VC, '0901234567')
    expect(r.priced.lines.reduce((t, l) => t + (l.voucherDiscount ?? 0), 0)).toBe(50_000)
    expect(r.priced.totals.total).toBe(333_334 - 50_000)
  })
  it('voucher khách khác / đã dùng → lỗi, giữ nguyên giá', () => {
    expect(withLoyaltyVoucher(priced([line('a', 325_000, 1)]), VC, '0999999999').error).toBe('Voucher này thuộc về khách hàng khác')
    expect(withLoyaltyVoucher(priced([line('a', 325_000, 1)]), { ...VC, status: 'used' }, '0901234567').priced.totals.total).toBe(325_000)
  })
})
