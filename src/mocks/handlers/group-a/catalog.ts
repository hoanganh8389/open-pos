import { http } from 'msw'
import { matchesAllWords } from '@tgs/pos-core'
import type { CatalogSnapshot, Product, PromotionCatalog, StockLevel } from '@/api/types'
import { availableQty, currentPromotions, db, heldQty } from '../../db'
import { FAKE_PROMOTIONS_VERSION } from '../../fakePromotions'
import { fail, guard, ok, url } from '../../respond'
import { isActive } from '../../scenarios'

// 🧪 FAKE nhóm A (docs 06 §2.2). Bên cung cấp thật: D13.

const SEARCH_LIMIT = 20

async function guardA(request: Request) {
  return (await guard(request)) ?? (isActive('source_a_down') ? fail('SOURCE_A_UNAVAILABLE') : undefined)
}

export const catalogHandlers = [
  http.get(url('/pos/catalog/snapshot'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    return ok<CatalogSnapshot>({ items: db.products, version: 'fake-1', cursor: 'fake-1' })
  }),

  http.get(url('/pos/promotions'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    return ok<PromotionCatalog>({ version: FAKE_PROMOTIONS_VERSION, policies: currentPromotions(), hclSkus: {} })
  }),

  http.get(url('/pos/catalog/search'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    const q = new URL(request.url).searchParams.get('q')?.trim() ?? ''
    if (!q) return ok<Product[]>([])
    const items = db.products
      .filter((p) => p.sku.startsWith(q) || p.barcode === q || matchesAllWords(p.name, q))
      .slice(0, SEARCH_LIMIT)
    return ok(items)
  }),

  http.get(url('/pos/catalog/barcode/:code'), async ({ request, params }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    const code = String(params.code)
    const product = db.products.find((p) => p.barcode === code || p.sku === code)
    return product ? ok(product) : fail('NOT_FOUND', { code }, `Không tìm thấy mã ${code}`, 404)
  }),

  http.get(url('/pos/stock'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    const skus = (new URL(request.url).searchParams.get('skus') ?? '').split(',').filter(Boolean)
    return ok<StockLevel[]>(
      skus.map((sku) => ({ sku, available: isActive('out_of_stock') ? 0 : availableQty(sku), held: heldQty(sku) })),
    )
  }),
]
