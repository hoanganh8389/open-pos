import type { Vnd } from '../money'
import type { AppliedPromotion } from './selection'

// Voucher đổi điểm dùng như mã giảm giá cả đơn. Port TGS_Loyalty_Engine::apply_issued_voucher (tgs_loyalty_points):
// còn hiệu lực, chưa hết hạn, đủ đơn tối thiểu, đúng chủ; giảm theo tiền hoặc % (có trần), không quá tổng giỏ.
// Khác bản cũ: chia tiền giảm ra từng mã (discount_lines) như voucher của chương trình, để cột CK cộng ra đúng tổng.

export type LoyaltyVoucher = {
  code: string
  name: string
  /** Khách sở hữu; null = ai cũng dùng được. */
  customerId: string | null
  discountType: 'fixed' | 'percent'
  discountValue: number
  maxDiscount: number
  minOrderAmount: number
  /** ISO; null = không hết hạn. */
  expiresAt: string | null
  status: 'active' | 'used'
}

export type VoucherContext = {
  cartTotal: Vnd
  /** Khách của đơn; không có khách thì không kiểm chủ (như POS cũ). */
  customerId?: string
  now: Date
  /** Thành tiền theo SKU của các dòng nhận khuyến mãi — để chia tiền giảm. */
  skuTotals: Readonly<Record<string, number>>
}

/** Id âm, ổn định theo mã: không trùng id chương trình khuyến mãi (luôn dương). */
export function loyaltyVoucherId(code: string): number {
  let h = 0x811c9dc5
  for (const ch of code.toUpperCase()) {
    h ^= ch.codePointAt(0)!
    h = Math.imul(h, 0x01000193) >>> 0
  }
  return -(h % 2147483647) - 1
}

export function applyLoyaltyVoucher(v: LoyaltyVoucher, ctx: VoucherContext): AppliedPromotion | string {
  if (v.status !== 'active') return 'Voucher đổi điểm không còn hiệu lực'
  if (v.expiresAt && ctx.now.getTime() > Date.parse(v.expiresAt)) return 'Voucher đổi điểm đã hết hạn'
  const total = Math.max(0, ctx.cartTotal)
  if (v.minOrderAmount > 0 && total < v.minOrderAmount) return 'Đơn hàng chưa đạt giá trị tối thiểu để dùng voucher'
  if (ctx.customerId && v.customerId && v.customerId !== ctx.customerId) return 'Voucher này thuộc về khách hàng khác'
  if (!(v.discountValue > 0)) return 'Voucher không có giá trị giảm hợp lệ'
  let amount = v.discountType === 'percent' ? total * (v.discountValue / 100) : v.discountValue
  if (v.discountType === 'percent' && v.maxDiscount > 0) amount = Math.min(amount, v.maxDiscount)
  amount = Math.max(0, Math.min(amount, total))
  if (!(amount > 0)) return 'Voucher chưa đủ điều kiện áp dụng'

  const sum = Object.values(ctx.skuTotals).reduce((t, x) => t + Math.max(0, x), 0)
  const discountLines: Record<string, number> = {}
  if (sum > 0) for (const [sku, x] of Object.entries(ctx.skuTotals)) if (x > 0) discountLines[sku] = (amount * x) / sum
  const code = v.code.toUpperCase()
  return {
    id: loyaltyVoucherId(code),
    name: v.name || `Voucher ${code}`,
    code,
    type: 'voucher',
    priority: 0,
    allow_with_other_policies: true,
    rule_summary: v.discountType === 'percent' ? `Voucher đổi điểm giảm ${v.discountValue}%` : `Voucher đổi điểm giảm ${v.discountValue}đ`,
    rule_badges: [],
    viaCoupon: true,
    calculated_result: {
      discount_amount: amount,
      discount_type: v.discountType,
      discount_value: v.discountValue,
      max_discount: v.maxDiscount,
      min_order_amount: v.minOrderAmount,
      loyalty_voucher: true,
      voucher_code: code,
      discount_lines: discountLines,
    },
  }
}
