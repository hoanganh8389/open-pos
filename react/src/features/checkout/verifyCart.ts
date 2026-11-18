import { verifyLine, verifySkuTotals, type FreshInfo, type VerifyLineResult } from '@tgs/pos-core'
import type { Product, StockLevel } from '@/api/types'
import { heldQtyBySku, type CartState, type InvoiceTab } from '@/features/cart/cartLogic'
import { productUnits } from '@/features/catalog/productUnits'

// Cổng kiểm giỏ trước khi mở hộp thanh toán (docs GIA_VA_DON_VI_TINH.md §10 của POS cũ): hỏi tồn mới nhất, lấy ĐVT /
// giá / thuế suất từ danh mục đang có, chạy verifyLine của @tgs/pos-core cho từng dòng. Tự sửa được thì sửa rồi báo
// một lượt; chỉ chặn khi hết tồn. Mất mạng thì KHÔNG chặn bán: server vẫn kiểm lần cuối lúc tạo đơn.

export type CartIssue = { lineId?: string; sku: string; name: string; message: string }

export type CartVerifyReport =
  | { offline: true }
  | { offline: false; results: Map<string, VerifyLineResult>; changes: CartIssue[]; blockers: CartIssue[] }

export async function verifyCart(
  state: CartState,
  tab: InvoiceTab,
  catalog: ReadonlyMap<string, Product>,
  fetchStock: (skus: string[]) => Promise<StockLevel[]>,
): Promise<CartVerifyReport> {
  const skus = [...new Set(tab.lines.map((l) => l.product.sku))]
  let stock: StockLevel[]
  try {
    stock = await fetchStock(skus)
  } catch {
    return { offline: true }
  }
  const stockOf = new Map(stock.map((s) => [s.sku, s.available]))
  const otherTabs = heldQtyBySku(state, tab.id)

  const fresh = (sku: string): FreshInfo | undefined => {
    const available = stockOf.get(sku)
    if (available === undefined) return undefined
    const p = catalog.get(sku)
    // Mã không còn trong danh mục: giữ ĐVT / giá đang có, chỉ kiểm tồn.
    const line = tab.lines.find((l) => l.product.sku === sku)!
    return { stock: available, taxRate: p ? p.taxRate : undefined, units: p ? productUnits(p) : line.product.units }
  }

  const results = new Map<string, VerifyLineResult>()
  const changes: CartIssue[] = []
  const blockers: CartIssue[] = []
  for (const l of tab.lines) {
    // NT-BH-022: dòng bán của mã cần giá (quà nằm ở phần khuyến mại, không ở dòng giỏ) mà ĐVT đang chọn chưa có giá → không thanh toán được.
    if (l.unitPrice <= 0 && l.product.variant !== 'internal' && l.product.sendTax !== false) {
      blockers.push({ lineId: l.lineId, sku: l.product.sku, name: l.product.name, message: `${l.product.name} (${l.unit}) chưa có giá ở cửa hàng — báo kế toán khai giá.` })
      continue
    }
    const sameTabOtherLines = tab.lines
      .filter((o) => o !== l && o.product.sku === l.product.sku)
      .reduce((sum, o) => sum + o.qty * o.ratio, 0)
    const r = verifyLine(
      { sku: l.product.sku, unit: l.unit, ratio: l.ratio, qty: l.qty, unitPrice: l.unitPrice, taxRate: l.product.taxRate },
      fresh(l.product.sku),
      { otherTabs: otherTabs.get(l.product.sku) ?? 0, sameTabOtherLines },
    )
    results.set(l.lineId, r)
    const base = { lineId: l.lineId, sku: l.product.sku, name: l.product.name }
    for (const c of r.changes) changes.push({ ...base, message: c.message })
    if (r.blocker) blockers.push({ ...base, message: r.blocker })
  }

  const blocked = new Set(blockers.map((b) => b.sku))
  const totals = verifySkuTotals(
    tab.lines.map((l) => {
      const v = results.get(l.lineId)!.line
      return { sku: v.sku, qty: v.qty, ratio: v.ratio }
    }),
    Object.fromEntries([...stockOf].map(([sku, available]) => [sku, { stock: available - (otherTabs.get(sku) ?? 0) }])),
    blocked,
  )
  for (const t of totals) blockers.push({ sku: t.sku, name: catalog.get(t.sku)?.name ?? t.sku, message: t.message })

  return { offline: false, results, changes, blockers }
}
