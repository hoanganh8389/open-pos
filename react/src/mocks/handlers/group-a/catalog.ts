import { http } from 'msw'
import { matchesAllWords } from '@tgs/pos-core'
import type { CatalogSnapshot, Product, PromotionCatalog, StockLevel } from '@/api/types'
import { availableQty, currentPromotions, db, heldQty } from '../../db'
import { FAKE_PROMOTIONS_VERSION } from '../../fakePromotions'
import { fail, guard, ok, url } from '../../respond'
import { isActive } from '../../scenarios'

// 🧪 FAKE nhóm A (docs 06 §2.2). Bên cung cấp thật: D13.

const SEARCH_LIMIT = 20
/** Phiên bản danh mục khi bật kịch bản corrupt_catalog (bootstrap báo cùng số để máy tải lại danh mục). */
export const CORRUPT_CATALOG_VERSION = 'fake-2-corrupt'

async function guardA(request: Request) {
  return (await guard(request)) ?? (isActive('source_a_down') ? fail('SOURCE_A_UNAVAILABLE') : undefined)
}

export const catalogHandlers = [
  http.get(url('/pos/catalog/snapshot'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    if (isActive('corrupt_catalog')) {
      // G1: bản "hỏng" — thuế 37 % ở mọi mã, một mã giá âm (bootstrap báo phiên bản fake-2 để máy tải lại).
      const items = db.products.map((p, i) => ({ ...p, taxRate: 37, ...(i === 0 ? { price: -1 } : {}) }))
      return ok<CatalogSnapshot>({ items, version: CORRUPT_CATALOG_VERSION, cursor: CORRUPT_CATALOG_VERSION })
    }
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

  // NT-BH-011: tồn cả cửa hàng cho Excel cuối ca.
  http.get(url('/pos/stock/all'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    const rows = db.products.map((p) => ({ sku: p.sku, name: p.name, unit: p.unitName, qty: availableQty(p.sku) })).filter((r) => r.qty !== 0)
    return ok({ branch: { code: 'CN01', name: 'Cửa hàng thử' }, rows })
  }),

  // NT-BH-025: lượt còn của khuyến mại có hạn mức — khuyến mãi giả không có hạn mức; kịch bản promo_quota_exhausted: mọi mã hỏi đều hết lượt.
  http.get(url('/pos/promo/quota'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    const keys = (new URL(request.url).searchParams.get('keys') ?? '').split(',').filter(Boolean)
    const items = isActive('promo_quota_exhausted') ? keys.map((key) => ({ key, quota: 2, used: 2, left: 0 })) : []
    return ok({ branch: 'CN01', items })
  }),

  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088: phần còn lại của hạn mức số lượng (db.promoLimits; mặc định rỗng = không hạn mức) (đóng góp).
  http.get(url('/pos/promo/limits'), async ({ request }) => {
    const blocked = await guardA(request)
    if (blocked) return blocked
    return ok({ items: db.promoLimits })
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
