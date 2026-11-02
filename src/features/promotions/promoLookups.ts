import type { PromoLookups, PromoProduct, PromoUnitConfig } from '@tgs/pos-core'
import type { Product, PromotionCatalog } from '@/api/types'
import { productUnits } from '@/features/catalog/productUnits'

// Dữ liệu tra cứu cho engine khuyến mãi, dựng từ danh mục (D13: kế toán) + gói chương trình. Máy bán và fake API /
// server dùng CHUNG để mã sản phẩm và ĐVT hai bên giống hệt — lệch là server tính ra khuyến mãi khác máy.

/** Engine cũ dùng id số của sản phẩm; danh mục mới dùng SKU. Đổi SKU → số ổn định (FNV-1a 31 bit, luôn > 0). */
export function promoId(key: string): number {
  let h = 0x811c9dc5
  for (let i = 0; i < key.length; i++) {
    h ^= key.charCodeAt(i)
    h = Math.imul(h, 0x01000193)
  }
  return (h >>> 1) || 1
}

export function buildPromoLookups(
  products: readonly Product[],
  catalog: Pick<PromotionCatalog, 'hclSkus'>,
  stockOf: (sku: string) => number | undefined = () => undefined,
): PromoLookups {
  const bySku = new Map(products.map((p) => [p.sku, p]))
  const byId = new Map(products.map((p) => [promoId(p.sku), p]))
  const toPromo = (p: Product): PromoProduct => ({
    id: promoId(p.sku),
    sku: p.sku,
    name: p.name,
    parentSku: '',
    isTracking: false,
    hasHsdChildren: false,
    stockQty: stockOf(p.sku) ?? 0,
  })
  return {
    productById: (id) => {
      const p = byId.get(id)
      return p && toPromo(p)
    },
    productBySku: (sku) => {
      const p = bySku.get(sku)
      return p && toPromo(p)
    },
    units: (sku) => {
      const p = bySku.get(sku)
      if (!p) return []
      // ĐVT chính trước, rồi tỉ lệ tăng dần — đúng thứ tự bảng giá trả cho engine cũ.
      const units = productUnits(p).map<PromoUnitConfig>((u) => ({ unit: u.unit, ratio: u.ratio, isDefault: u.isDefault, unitPrice: u.price ?? 0, hasPrice: u.price !== null }))
      return [...units].sort((a, b) => Number(b.isDefault) - Number(a.isDefault) || a.ratio - b.ratio || a.unit.localeCompare(b.unit))
    },
    // Chưa bán theo lô (kế toán chưa có lô, docs 18 §4): chương trình theo lô không khớp được.
    lotBatch: () => undefined,
    hclSkus: (id) => catalog.hclSkus[String(id)] ?? [],
  }
}

/** Giờ của shop cho engine (giờ máy; server thật dùng giờ của chi nhánh). */
export function promoNow(d = new Date()) {
  const pad = (n: number) => String(n).padStart(2, '0')
  return {
    weekday: d.getDay() === 0 ? 7 : d.getDay(),
    time: `${pad(d.getHours())}:${pad(d.getMinutes())}`,
    date: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`,
    unix: Math.floor(d.getTime() / 1000),
  }
}
