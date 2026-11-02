import { describe, expect, it } from 'vitest'
import { applyCoupon, getApplicablePromotions, policyDisplayMeta, resolveUnit } from './engine'
import type { PromoContext, PromoLookups, PromoPolicy } from './types'

// Ca dễ đọc cho các luật quan trọng. Đối chiếu số liệu đầy đủ với PHP: engine.legacy.test.ts.

const products = [
  { id: 1, sku: 'A', name: 'Sữa A', parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 10 },
  { id: 2, sku: 'B', name: 'Sữa B', parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 10 },
  { id: 3, sku: 'Q', name: 'Quà', parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 3 },
]
const lk: PromoLookups = {
  productById: (id) => products.find((p) => p.id === id),
  productBySku: (sku) => products.find((p) => p.sku === sku),
  units: () => [],
  lotBatch: () => undefined,
  hclSkus: (id) => (id === 9 ? ['B'] : []),
}
const NOW = { weekday: 1, time: '10:30', date: '2026-11-02', unix: 1793586600 }
const policy = (over: Partial<PromoPolicy>): PromoPolicy => ({
  id: 1,
  title: 'CT',
  code: 'CT',
  type: 5,
  priority: 0,
  status: 1,
  autoApply: true,
  startDate: null,
  endDate: null,
  applyToBlogIds: [],
  applyToBatchIds: [],
  productSkus: [],
  rules: [],
  meta: {},
  ...over,
})
const ctx = (items: PromoContext['items'], over: Partial<PromoContext> = {}): PromoContext => ({
  storeId: 2,
  now: NOW,
  cartTotal: items.reduce((t, i) => t + i.price * i.saleQty, 0),
  items,
  ...over,
})
const line = (productId: number, sku: string, price: number, saleQty: number) => ({ key: sku, productId, sku, name: sku, price, saleQty, unitName: '', unitRatio: 1 })

describe('engine khuyến mãi', () => {
  it('mua X tặng Y: khai trùng mã chỉ được một suất quà (vụ TGS_0726_57)', () => {
    const p = policy({ type: 2, rules: [{ type: 'buy_x_get_y', buy_items: [{ sku: 'A', qty: 1 }, { sku: 'A', qty: 1 }], gift_options: [{ sku: 'Q', qty: 1 }] }] })
    const [r] = getApplicablePromotions([p], ctx([line(1, 'A', 100000, 1)]), lk)
    expect(r?.calculated_result).toMatchObject({ free_items: 1, free_product_sku: 'Q', stock_qty: 3 })
    expect(r?.calculated_result.extra_gifts).toBeUndefined()
  })

  it('nhóm hàng (HCL): giỏ không có mã nào của nhóm thì không áp', () => {
    const p = policy({ rules: [{ type: 'percent_discount', sku: 'A', discount_percent: 10 }], meta: { scope: { mode: 'hcl_group', hcl_id: 9 } } })
    expect(getApplicablePromotions([p], ctx([line(1, 'A', 100000, 1)]), lk)).toEqual([])
    expect(getApplicablePromotions([p], ctx([line(1, 'A', 100000, 1), line(2, 'B', 1000, 1)]), lk)).toHaveLength(1)
  })

  it('voucher: không tự áp, chỉ qua mã; khoản giảm chia ra từng mã theo thành tiền, phần dư theo phần lẻ lớn nhất', () => {
    const p = policy({ type: 10, code: 'VC', rules: [{ type: 'voucher', discount_type: 'fixed', discount_value: 10001 }] })
    const items = [line(1, 'A', 20000, 1), line(2, 'B', 10000, 1)]
    expect(getApplicablePromotions([p], ctx(items), lk)).toEqual([])
    const r = applyCoupon([p], 'VC', ctx(items), lk)
    expect(typeof r === 'string' ? r : r.calculated_result.discount_lines).toEqual({ A: 6667, B: 3334 })
    expect(applyCoupon([p], 'KHAC', ctx(items), lk)).toBe('Mã giảm giá không tồn tại hoặc đã hết hạn')
  })

  it('ĐVT trong luật: có tên thì tìm theo tên (không có → bỏ luật), không tên thì ĐVT chính', () => {
    const units = [
      { unit: 'Lốc_4', ratio: 4, isDefault: true, unitPrice: 0, hasPrice: false },
      { unit: 'Hộp', ratio: 1, isDefault: false, unitPrice: 0, hasPrice: false },
    ]
    expect(resolveUnit(units, 'hộp', 0)?.ratio).toBe(1)
    expect(resolveUnit(units, 'Két', 0)).toBeNull()
    expect(resolveUnit(units, '', 1)?.unit).toBe('Lốc_4')
  })

  it('câu tóm tắt như màn chính sách cũ', () => {
    expect(policyDisplayMeta(policy({ type: 5, rules: [{ type: 'percent_discount', sku: 'A', discount_percent: 10, max_discount: 50000 }] })).summary).toBe(
      'SKU A giảm 10%, tối đa 50.000đ cho cả dòng SKU',
    )
    expect(policyDisplayMeta(policy({ type: 14, rules: [{ type: 'order_total_gift', gift_options: [{ sku: 'Q', qty: 1 }] }], meta: { conditions: { min_order_total: 500000 } } })).summary).toBe(
      'Tặng SKU Q x1 cho đơn từ 500.000đ',
    )
  })
})
