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

/**
 * Dòng của mặt hàng có lên hoá đơn thuế không: ô Gửi lên thuế VÀ ô Khai thuế (NT-DM-026); thiếu ô (dữ liệu cũ) = có, Nội bộ luôn không.
 * Chỉ quyết định cờ `sendTax` của DÒNG (hoá đơn, bill Z). Quà / không cần giá vẫn xét `product.sendTax` (mã Z), không xét ô Khai thuế.
 */
// [2026-12-14 11:50 PM Võ Hoàng] NT-DM-026: mặt hàng Không khai thuế — dòng không lên hoá đơn, cùng luật máy chủ (lenHoaDon) (đóng góp)
export function sendsTax(p: { variant?: Product['variant']; sendTax?: boolean; declareTax?: boolean } | undefined): boolean {
  if (!p) return true
  return p.sendTax !== false && p.declareTax !== false && !isInternal(p)
}
