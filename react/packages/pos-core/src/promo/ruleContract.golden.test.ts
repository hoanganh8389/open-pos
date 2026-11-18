import { describe, expect, it } from 'vitest'
import { getApplicablePromotions } from './engine'
import type { PromoContext, PromoLookups, PromoPolicy } from './types'

// Bộ ca chung T031-RC-1 của PHASE-031 (open-ketoan, docs/phases/PHASE-031-…/40-MASTER-CHECKLIST.md):
// Rule Contract `sale.promo.buy_x_get_y@1`, chương trình mua 2 A tặng 1 B. Engine của POS là bản tính ngoại tuyến
// (Q031-3) nên phải ra đúng bảng số này; khi Core có `POST /api/v1/policies/evaluate`, cùng bảng là chuẩn của cả hai.

const products = [
  { id: 1, sku: 'A', name: 'Sữa A', parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 100 },
  { id: 2, sku: 'B', name: 'Quà B', parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 100 },
]
const lk: PromoLookups = {
  productById: (id) => products.find((p) => p.id === id),
  productBySku: (sku) => products.find((p) => p.sku === sku),
  units: () => [],
  lotBatch: () => undefined,
  hclSkus: () => [],
}
const NOW = { weekday: 1, time: '10:30', date: '2026-11-15', unix: 1794800000 }
const promo: PromoPolicy = {
  id: 1, title: 'Mua 2 tặng 1', code: 'SALE-PROMO-001', type: 2, priority: 0, status: 1, autoApply: true,
  startDate: null, endDate: null, applyToBlogIds: [], applyToBatchIds: [], productSkus: ['A'],
  rules: [{ type: 'buy_x_get_y', buy_items: [{ sku: 'A', qty: 2 }], gift_options: [{ sku: 'B', qty: 1 }] }],
  meta: {},
}
const ctx = (qtyA: number): PromoContext => ({
  storeId: 2, now: NOW, cartTotal: 150000 * qtyA,
  items: [{ key: 'A', productId: 1, sku: 'A', name: 'A', price: 150000, saleQty: qtyA, unitName: '', unitRatio: 1 }],
})

describe('T031-RC-1 · sale.promo.buy_x_get_y@1 (mua 2 A tặng 1 B)', () => {
  it.each([
    [1, 0],
    [2, 1],
    [3, 1],
    [4, 2],
    [5, 2],
    [6, 3],
  ])('%i × A → %i × B', (qtyA, giftB) => {
    const [r] = getApplicablePromotions([promo], ctx(qtyA), lk)
    expect(r ? Number(r.calculated_result.free_items ?? 0) : 0).toBe(giftB)
    if (r) expect(r.calculated_result.free_product_sku).toBe('B')
  })
})
