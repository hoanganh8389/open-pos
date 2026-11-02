import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { allocateAcrossKeys } from './apply'
import { computePromotions, type PromoCartLine, type PromoInput } from './compute'
import { toggleRow } from './selection'
import type { PromoLookups, PromoPolicy, PromoProduct, PromoUnitConfig } from './types'

// Luật chọn + áp khuyến mãi theo POS cũ, trên bộ chương trình mẫu (scripts/doi-chieu-khuyen-mai/cases.json).

const data = JSON.parse(fs.readFileSync(path.resolve('scripts/doi-chieu-khuyen-mai/cases.json'), 'utf8')) as {
  now: PromoInput['now']
  products: PromoProduct[]
  units: Record<string, PromoUnitConfig[]>
  policies: PromoPolicy[]
}
const lookups: PromoLookups = {
  productById: (id) => data.products.find((p) => p.id === id),
  productBySku: (sku) => data.products.find((p) => p.sku === sku),
  units: (sku) => data.units[sku] ?? [],
  lotBatch: () => undefined,
  hclSkus: (id) => (id === 7 ? ['120052009', '120052010', '160219002'] : []),
}
const product = (sku: string) => data.products.find((p) => p.sku === sku)!
const line = (sku: string, qty: number, over: Partial<PromoCartLine> = {}): PromoCartLine => ({
  key: `${sku}-${over.unitName ?? ''}`,
  productId: product(sku).id,
  sku,
  name: product(sku).name,
  unitName: '',
  unitRatio: 1,
  unitPrice: (product(sku) as PromoProduct & { price: number }).price,
  qty,
  ...over,
})
const run = (lines: PromoCartLine[], over: Partial<PromoInput> = {}) =>
  computePromotions({ policies: data.policies, lookups, now: data.now, storeId: 2, lines, stock: (sku) => product(sku)?.stockQty, ...over })

describe('chọn + áp khuyến mãi', () => {
  it('mã có hai chương trình đổi giá: tự tick chương trình MỚI NHẤT (như POS cũ), chương trình kia bị khoá vì trùng mã', () => {
    // 2 lon Biomil 400g: "còn 299.000 từ 2 lon" (id 1) và "khung giờ 22:00–11:00 giảm 1%" (id 22, đang 10:30)
    const out = run([line('100021001', 2)])
    const picked = out.rows.filter((r) => out.selected[r.rowKey]).map((r) => r.promoId)
    expect(picked).toEqual([22])
    expect(out.lineDiscounts).toEqual({ '100021001-': 6500 })
    const fixedRow = out.rows.find((r) => r.promoId === 1)!
    expect(toggleRow(fixedRow.rowKey, out.selected, out.rows).blocked).toBe('conflict')
  })

  it('bỏ tick chương trình tự chọn thì chọn được chương trình kia; quà trùng mã cũng bị khoá như vậy', () => {
    const first = run([line('100021001', 2)])
    const auto = first.rows.find((r) => r.promoId === 22)!
    const off = toggleRow(auto.rowKey, first.selected, first.rows).selected
    const fixedRow = first.rows.find((r) => r.promoId === 1)!
    const on = toggleRow(fixedRow.rowKey, off, first.rows)
    expect(on.blocked).toBe('')
    const out = run([line('100021001', 2)], { selected: on.selected })
    expect(out.lineDiscounts).toEqual({ '100021001-': 52000 }) // (325.000 − 299.000) × 2
    const gift = out.rows.find((r) => r.promoId === 4)!
    expect(gift.rowType).toBe('gift')
    expect(toggleRow(gift.rowKey, out.selected, out.rows).blocked).toBe('conflict')
  })

  it('quà: tick dòng quà → có suất quà, kẹp theo tồn quà', () => {
    const lines = [line('100021002', 1)] // Biomil 800g: "mua 1 tặng bình nước" (id 4) + "tuỳ chỉnh" (id 20, không có dòng chọn)
    const first = run(lines)
    const gift = first.rows.find((r) => r.promoId === 4 && r.rowType === 'gift')!
    const sel = toggleRow(gift.rowKey, first.selected, first.rows).selected
    const out = run(lines, { selected: sel })
    expect(out.gifts.map((g) => [g.sku, g.qty])).toEqual([['GIFT01', 1]])
    expect(out.rows.some((r) => r.promoId === 20)).toBe(false) // loại 12 không có dòng chọn
  })

  it('quà theo tổng đơn: hai chương trình cấp đơn không cộng dồn → chỉ chọn được một', () => {
    const lines = [line('100021002', 2)] // 1.300.000đ: đơn từ 500.000 (id 17) và từ 1.000.000 (id 18, chọn 1 trong 2 quà)
    const out = run(lines)
    const g17 = out.rows.find((r) => r.promoId === 17)!
    const g18 = out.rows.find((r) => r.promoId === 18 && r.optionIndex === 0)!
    const s1 = toggleRow(g17.rowKey, out.selected, out.rows)
    expect(toggleRow(g18.rowKey, s1.selected, out.rows).blocked).toBe('conflict')
  })

  it('mã giảm giá: áp qua mã, lỗi trả lý do; voucher chia tiền giảm ra từng dòng', () => {
    const lines = [line('100021001', 1, { excluded: true }), line('190422021', 10)]
    const out = run(lines, { coupons: ['VC5', 'KHONGCO', 'VCHET'] })
    expect(out.couponErrors).toEqual({ KHONGCO: 'Mã giảm giá không tồn tại hoặc đã hết hạn', VCHET: 'Mã giảm giá đã hết lượt sử dụng' })
    const vc = out.applied.find((p) => p.code === 'VC5')!
    expect(vc.viaCoupon).toBe(true)
    // 5% của tổng giỏ 545.000, trần 30.000 → 27.250; dòng giảm tay không nhận voucher
    expect(vc.calculated_result.discount_amount).toBe(27250)
    expect(out.lineDiscounts['100021001-']).toBeUndefined()
  })

  it('chia tiền: tổng các phần đúng bằng khoản tiền, phần dư theo phần lẻ lớn nhất', () => {
    expect(allocateAcrossKeys([{ key: 'a', weight: 1 }, { key: 'b', weight: 1 }, { key: 'c', weight: 1 }], 100)).toEqual({ a: 34, b: 33, c: 33 })
  })
})
