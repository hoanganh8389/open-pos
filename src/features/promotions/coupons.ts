import type { LoyaltyVoucherDto } from '@/api/types'
import type { InvoiceTab, TabPromotions } from '@/features/cart/cartLogic'

/** Thêm một mã vào hoá đơn; `voucher` có thì là voucher đổi điểm (dùng chung với nút "Dùng" ở khung điểm). */
export function addCouponCode(tab: InvoiceTab, code: string, voucher: LoyaltyVoucherDto | null, setPromotions: (tabId: string, promo: TabPromotions) => void) {
  const promo = tab.promo ?? { selected: {}, coupons: [], cartSig: '' }
  if (promo.coupons.includes(code)) return
  const vouchers = [...(promo.vouchers ?? []).filter((v) => v.code !== code), ...(voucher ? [voucher] : [])]
  setPromotions(tab.id, { ...promo, coupons: [...promo.coupons, code], ...(vouchers.length ? { vouchers } : {}) })
}
