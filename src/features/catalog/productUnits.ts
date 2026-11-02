import { buildSaleUnits, type SaleUnit } from '@tgs/pos-core'
import type { Product } from '@/api/types'

/**
 * ĐVT bán được của một mặt hàng (luật ở @tgs/pos-core units.ts). Danh mục không gửi `units` thì chỉ có ĐVT gốc
 * với giá niêm yết. Client và fake API dùng chung để giá theo ĐVT luôn khớp nhau.
 */
export function productUnits(p: Pick<Product, 'unitName' | 'price' | 'units'>): SaleUnit[] {
  const units = p.units?.length ? buildSaleUnits(p.units) : []
  return units.length ? units : buildSaleUnits([{ unit: p.unitName, ratio: 1, price: p.price, isDefault: true }])
}
