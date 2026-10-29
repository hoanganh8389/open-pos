import { foldVietnamese } from '@tgs/pos-core'
import type { Product } from '@/api/types'

// Tìm sản phẩm ngay trên catalog đã tải về máy (docs 07 §3): gõ tới đâu ra tới đó, không gọi server.
// Thứ tự: trùng mã / barcode → mã bắt đầu bằng chuỗi gõ → tên chứa đủ các từ (tên bắt đầu bằng từ đầu xếp trước).

export type CatalogIndex = { items: Product[]; names: string[]; bySku: Map<string, Product>; byBarcode: Map<string, Product> }

export function buildCatalogIndex(items: Product[]): CatalogIndex {
  const byBarcode = new Map<string, Product>()
  for (const p of items) {
    // Barcode nhà sản xuất có thể nhiều mã, cách nhau bằng "/" (quy ước bảng products của kế toán).
    for (const code of p.barcode.split('/')) if (code.trim()) byBarcode.set(code.trim(), p)
  }
  return {
    items,
    names: items.map((p) => foldVietnamese(p.name)),
    bySku: new Map(items.map((p) => [p.sku.toUpperCase(), p])),
    byBarcode,
  }
}

/** Mã quét / gõ trùng đúng một sản phẩm (dùng khi bấm Enter hoặc máy quét). */
export function findExact(index: CatalogIndex, code: string): Product | undefined {
  const c = code.trim()
  return index.byBarcode.get(c) ?? index.bySku.get(c.toUpperCase())
}

export function searchCatalog(index: CatalogIndex, query: string, limit = 20): Product[] {
  const q = foldVietnamese(query)
  if (!q) return []
  const words = q.split(' ')
  const qUpper = query.trim().toUpperCase()
  const exact = findExact(index, query)

  const skuPrefix: Product[] = []
  const nameStart: Product[] = []
  const nameAll: Product[] = []
  index.items.forEach((p, i) => {
    if (p === exact) return
    if (p.sku.toUpperCase().startsWith(qUpper)) skuPrefix.push(p)
    else if (words.every((w) => index.names[i]!.includes(w))) {
      ;(index.names[i]!.startsWith(words[0]!) ? nameStart : nameAll).push(p)
    }
  })
  return [...(exact ? [exact] : []), ...skuPrefix, ...nameStart, ...nameAll].slice(0, limit)
}
