import { useMemo } from 'react'
import { useStock } from '@/api/hooks'
import { useBootstrap } from '@/application/useBootstrap'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { coreRows, legacyRows, type PromoTableRow } from './promoTable'
import type { TabPromotionState } from './usePromotions'

/** Dòng bảng khuyến mãi của hoá đơn (hộp "Chọn quà tặng / giá khuyến mãi"): nguồn theo chế độ máy (Core / luật website). */
export function usePromoTableRows(tab: InvoiceTab, promos: TabPromotionState, products: readonly Product[] | undefined): PromoTableRow[] {
  const full = promos.core?.full
  const current = promos.core?.current
  const excluded = promos.core?.excluded
  const outcome = promos.outcome
  // Máy nối kế toán: Core không trả tồn quà — hỏi tồn để tô "HẾT TỒN" (luật website đã có tồn trong dòng chọn).
  const giftSkus = useMemo(() => [...new Set([...(full?.gifts ?? []), ...(current?.gifts ?? [])].map((g) => g.sku))], [full, current])
  // NT-BH-028: cửa hàng có kho quà (KKM) → tồn quà lấy ở kho quà, không trừ số đang bán cùng mã (hai kho tách nhau).
  const boot = useBootstrap()
  const stock = useStock(excluded ? giftSkus : [], boot.data?.warehouses?.gift ? 'gift' : 'sale')
  const bySku = useMemo(() => new Map((products ?? []).map((p) => [p.sku, p])), [products])
  return useMemo(() => {
    if (!excluded) return legacyRows(outcome, (sku) => tab.lines.filter((l) => l.product.sku === sku).reduce((t, l) => t + l.qty, 0))
    return coreRows({
      ...(full ? { full } : {}),
      ...(current ? { current } : {}),
      excluded,
      tab,
      productBySku: (sku) => bySku.get(sku),
      stockOf: (sku) => stock.data?.find((s) => s.sku === sku)?.available,
    })
  }, [full, current, excluded, outcome, tab, bySku, stock.data])
}
