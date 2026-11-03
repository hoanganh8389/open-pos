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
    // Loại 12 (tuỳ chỉnh) nay có dòng chọn (Q23) và tự tick → quà trùng mã bị khoá; bỏ tick nó rồi mới chọn quà.
    const custom = first.rows.find((r) => r.promoId === 20)!
    expect(first.selected[custom.rowKey]).toBe(true)
    const gift = first.rows.find((r) => r.promoId === 4 && r.rowType === 'gift')!
    expect(toggleRow(gift.rowKey, first.selected, first.rows).blocked).toBe('conflict')
    const off = toggleRow(custom.rowKey, first.selected, first.rows).selected
    const sel = toggleRow(gift.rowKey, off, first.rows).selected
    const out = run(lines, { selected: sel, autoSelect: false })
    expect(out.gifts.map((g) => [g.sku, g.qty])).toEqual([['GIFT01', 1]])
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

  it('#20: tiền giảm từng dòng tách theo chương trình, tổng các phần = tiền giảm của dòng', () => {
    // 2 lon Biomil 400g: tự tick "giảm 1%" (id 22) + nhập voucher VC5 (5% cả giỏ) → dòng nhận tiền của hai chương trình
    const lines = [line('100021001', 2), line('190422021', 10)]
    const out = run(lines, { coupons: ['VC5'] })
    const vc = out.applied.find((p) => p.code === 'VC5')!
    for (const [key, amount] of Object.entries(out.lineDiscounts)) {
      expect(out.linePromotions[key]!.reduce((t, x) => t + x.amount, 0)).toBe(amount)
    }
    expect(out.linePromotions['100021001-']!.map((x) => x.promotionId).sort()).toEqual([22, vc.id].sort())
    // Cộng theo chương trình trên mọi dòng ra đúng tiền giảm của chương trình
    const byPromo = (id: number) => Object.values(out.linePromotions).flat().filter((x) => x.promotionId === id).reduce((t, x) => t + x.amount, 0)
    expect(byPromo(vc.id)).toBe(Math.round(Number(vc.calculated_result.discount_amount)))
  })

  it('chia tiền: tổng các phần đúng bằng khoản tiền, phần dư theo phần lẻ lớn nhất', () => {
    expect(allocateAcrossKeys([{ key: 'a', weight: 1 }, { key: 'b', weight: 1 }, { key: 'c', weight: 1 }], 100)).toEqual({ a: 34, b: 33, c: 33 })
  })

  it('Q23-1: combo nhóm có dòng chọn và giảm được; chỉ giảm cho mã có dòng được tick (không giảm hai lần)', () => {
    // 1 hộp Dielac 110ml + 1 hộp Dielac 180ml: combo (id 16, 2 mã khác nhau giảm 7%) và "nhóm hàng giảm 3%" (id 28) cho 180ml
    const lines = [line('120052009', 1, { unitName: 'Hộp' }), line('120052010', 1, { unitName: 'Hộp' })]
    const out = run(lines)
    const combo = out.rows.filter((r) => r.promoId === 16)
    expect(combo.map((r) => r.sku).sort()).toEqual(['120052009', '120052010'])
    // 110ml chỉ có combo → tự tick combo; 180ml có thêm chương trình mới hơn (28) → tick 28, dòng combo của 180ml bị khoá
    expect(Object.keys(out.selected).map((k) => Number(k.split('|')[0])).sort()).toEqual([16, 28])
    expect(out.lineDiscounts).toEqual({ '120052009-Hộp': Math.round(8750 * 0.07), '120052010-Hộp': Math.round(13875 * 0.03) })
  })

  it('Q23-2: giá theo lô giảm tiền thật: mỗi mã lô thuộc lô được áp bán với giá lô', () => {
    const lk = { ...lookups, lotBatch: (b: string) => ({ 'LOT-A1': 1, 'LOT-B1': 2 })[b] }
    const policies = data.policies.filter((p) => p.type === 4) // riêng chương trình "Lô 1 giá 300.000"
    const out = run([line('100021001', 3, { lotBarcodes: ['LOT-A1', 'LOT-A1', 'LOT-B1'] })], { lookups: lk, policies })
    const batch = out.applied.find((p) => p.type === 'batch_price')
    expect(out.lineDiscounts).toEqual({ '100021001-': 50000 })
    // Lô 1 giá 300.000: 2 lon thuộc lô 1 → giảm (325.000 − 300.000) × 2
    expect(batch?.calculated_result.discount_amount).toBe(50000)
  })
})
