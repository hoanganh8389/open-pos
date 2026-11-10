import { buildSaleUnits, type SaleUnit } from '@tgs/pos-core'
import type { Product } from '@/api/types'

/**
 * ĐVT bán được của một mặt hàng (luật ở @tgs/pos-core units.ts). Danh mục không gửi `units` thì chỉ có ĐVT gốc
 * với giá niêm yết. Client và fake API dùng chung để giá theo ĐVT luôn khớp nhau.
 *
 * Biến thể Nội bộ (hàng tặng) luôn bán 0đ ở mọi ĐVT, như POS cũ (pos-cart.js applyPromoSplitFreePrice). Xét theo
 * ô Biến thể, không đọc chữ cuối mã (tgs_shop_management/docs/ma-hang-so-va-bien-the.md).
 */
export function productUnits(p: Pick<Product, 'unitName' | 'price' | 'units'> & { variant?: Product['variant'] }): SaleUnit[] {
  const units = p.units?.length ? buildSaleUnits(p.units) : []
  const all = units.length ? units : buildSaleUnits([{ unit: p.unitName, ratio: 1, price: p.price, isDefault: true }])
  return isInternal(p) ? all.map((u) => ({ ...u, price: 0 })) : all
}

/** Biến thể Nội bộ: chỉ dùng cho giá 0đ, KHÔNG dùng để quyết định thuế (thuế xét `sendTax`). */
export function isInternal(p: { variant?: Product['variant'] }): boolean {
  return p.variant === 'internal'
}

/** Có gửi lên thuế không. Căn cứ duy nhất để tách khỏi thuế; thiếu ô (dữ liệu cũ) = gửi, Nội bộ luôn không. */
export function sendsTax(p: { variant?: Product['variant']; sendTax?: boolean } | undefined): boolean {
  if (!p) return true
  return p.sendTax !== false && !isInternal(p)
}
