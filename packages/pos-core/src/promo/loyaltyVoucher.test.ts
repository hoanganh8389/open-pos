import { describe, expect, it } from 'vitest'
import { applyLoyaltyVoucher, loyaltyVoucherId, type LoyaltyVoucher } from './loyaltyVoucher'

// Luật apply_issued_voucher của tgs_loyalty_points (POS cũ), cộng phần chia tiền giảm ra từng mã.

const v: LoyaltyVoucher = {
  code: 'VC-1',
  name: 'Voucher 10%',
  customerId: 'kh-1',
  discountType: 'percent',
  discountValue: 10,
  maxDiscount: 30000,
  minOrderAmount: 200000,
  expiresAt: '2026-12-31T00:00:00.000Z',
  status: 'active',
}
const now = new Date('2026-11-03T03:00:00.000Z')
const ctx = { cartTotal: 250000, customerId: 'kh-1', now, skuTotals: { A: 150000, B: 100000 } }

describe('voucher đổi điểm', () => {
  it('giảm theo %, có trần; chia tiền giảm theo thành tiền từng mã', () => {
    const r = applyLoyaltyVoucher(v, ctx)
    expect(typeof r).toBe('object')
    if (typeof r === 'string') return
    expect(r.calculated_result).toMatchObject({ discount_amount: 25000, loyalty_voucher: true, voucher_code: 'VC-1', discount_lines: { A: 15000, B: 10000 } })
    expect(r.id).toBe(loyaltyVoucherId('vc-1'))
    expect(r.id).toBeLessThan(0)
    const capped = applyLoyaltyVoucher(v, { ...ctx, cartTotal: 900000 })
    expect(typeof capped !== 'string' && capped.calculated_result.discount_amount).toBe(30000)
  })

  it('giảm tiền không quá tổng giỏ', () => {
    const r = applyLoyaltyVoucher({ ...v, discountType: 'fixed', discountValue: 300000, minOrderAmount: 0 }, ctx)
    expect(typeof r !== 'string' && r.calculated_result.discount_amount).toBe(250000)
  })

  it('từ chối: đã dùng, hết hạn, chưa đủ đơn tối thiểu, của khách khác; không có khách thì không kiểm chủ (như POS cũ)', () => {
    expect(applyLoyaltyVoucher({ ...v, status: 'used' }, ctx)).toBe('Voucher đổi điểm không còn hiệu lực')
    expect(applyLoyaltyVoucher(v, { ...ctx, now: new Date('2027-01-01T00:00:00Z') })).toBe('Voucher đổi điểm đã hết hạn')
    expect(applyLoyaltyVoucher(v, { ...ctx, cartTotal: 199999 })).toBe('Đơn hàng chưa đạt giá trị tối thiểu để dùng voucher')
    expect(applyLoyaltyVoucher(v, { ...ctx, customerId: 'kh-2' })).toBe('Voucher này thuộc về khách hàng khác')
    expect(typeof applyLoyaltyVoucher(v, { cartTotal: ctx.cartTotal, now, skuTotals: ctx.skuTotals })).toBe('object')
  })
})
