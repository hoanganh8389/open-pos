import { describe, expect, it } from 'vitest'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { coreOutcome, type CoreEvaluate } from './corePromotions'
import { draftLines, priceTab } from './pricing'
import { applyPromoLimits, type PromoLimit } from './promoLimits'

// [2026-12-25 Võ Hoàng] NT-BH-144 chốt 25/12 — B2: hạn mức "SL hàng được giảm" của combo giá cố định đếm theo phần thuộc bộ và kẹp theo TRỌN BỘ;
//   B4: lý do bộ chưa thành (Core nối vào explain) hiện trên bảng khuyến mại (đóng góp).

const product = (sku: string, name: string) => ({ id: sku, sku, name, unitName: 'Gói', taxRate: 0, price: 0 }) as unknown as Product
const products = new Map([['KHOAI', product('KHOAI', 'Khoai')], ['MIEN', product('MIEN', 'Miến')]])
const bySku = (sku: string) => products.get(sku)

const tabOf = (k: number, m: number) => ({
  id: 'tab-1', no: 1, note: '',
  lines: [
    { lineId: 'k', product: products.get('KHOAI'), unit: 'Gói', ratio: 1, unitPrice: 69_000, qty: k },
    { lineId: 'm', product: products.get('MIEN'), unit: 'Gói', ratio: 1, unitPrice: 69_000, qty: m },
  ],
}) as unknown as InvoiceTab

const ref = { key: 'CT-KM', version: 1, line: 'discount' as const }
/** Kết quả Core của combo@2 "Khoai + miến" (giá bộ 120.000, mỗi bộ giảm 18.000) với `times` bộ. */
function core(times: number, explain = `Combo Khoai + miến × ${times}: −${(18_000 * times).toLocaleString('vi-VN')}`): CoreEvaluate {
  const amt = 9_000 * times
  return {
    applied: [{ policyRef: { key: 'CT-KM', version: 1, hash: 'h' }, explain, ruleContract: 'sale.promo.combo@2',
      result: { detail: { bundles: [{ code: 'KM', name: 'Khoai + miến', times, discount: 18_000 * times, lines: [{ lineKey: 'k', qty: times, amount: amt }, { lineKey: 'm', qty: times, amount: amt }] }] } } }],
    skipped: [],
    policyRefs: [{ key: 'CT-KM', version: 1, hash: 'h', policyId: 'p' }],
    gifts: [],
    discounts: [
      { lineKey: 'k', sku: 'KHOAI', qty: times, amount: amt, policyRef: ref },
      { lineKey: 'm', sku: 'MIEN', qty: times, amount: amt, policyRef: ref },
    ],
  }
}
const priced = (tab: InvoiceTab, r: CoreEvaluate) => { const { outcome, refs } = coreOutcome(r, bySku); return priceTab(tab, outcome, bySku, refs) }
const lim = (remaining: number | null): PromoLimit[] => [{ policyKey: 'CT-KM', gift: { remaining: null }, discountQty: { remaining } }]

describe('NT-BH-144 B2 — combo: SL được giảm theo bộ', () => {
  it('3 khoai + 3 miến chỉ thành 1 bộ → dòng gửi promoQty 1 + 1 (máy chủ đếm 2, không phải 6); combo gửi đi mang amount (bill gom bộ, chốt 26/12)', () => {
    const p = priced(tabOf(3, 3), core(1))
    expect(p.lines.map((l) => [l.lineId, l.promoDiscount, l.promoQty])).toEqual([['k', 9_000, 1], ['m', 9_000, 1]])
    const d = draftLines(p)
    expect(d.map((l) => l.promoQty)).toEqual([1, 1])
    expect(d[0]!.combo).toEqual([{ key: 'CT-KM', code: 'KM', name: 'Khoai + miến', times: 1, qty: 1, amount: 9_000 }])
    // Không hạn mức / còn đủ → giữ nguyên.
    expect(applyPromoLimits(p, lim(5)).priced).toBe(p)
  })

  it('dòng nằm trọn trong bộ → không gửi promoQty (như cũ)', () => {
    const p = priced(tabOf(1, 1), core(1))
    expect(p.lines.map((l) => l.promoQty)).toEqual([undefined, undefined])
  })

  it('còn 3, giỏ 2 bộ (mỗi bộ 2 đơn vị) → giữ trọn 1 bộ: giảm 9.000 + 9.000, promoQty 1 + 1, bill "× 1"; không giảm nửa bộ', () => {
    const p = priced(tabOf(2, 2), core(2))
    const r = applyPromoLimits(p, lim(3))
    expect(r.priced.lines.map((l) => [l.lineId, l.promoDiscount, l.promoQty])).toEqual([['k', 9_000, 1], ['m', 9_000, 1]])
    expect(r.priced.lines[0]!.combo).toEqual([{ key: 'CT-KM', code: 'KM', name: 'Khoai + miến', times: 1, qty: 1, amount: 9_000 }])
    expect(r.priced.promoDiscount).toBe(18_000)
    expect(r.notes).toEqual(['Chương trình CT-KM hết hạn mức, còn giảm 2 sản phẩm (phần còn lại giá thường)'])
    expect(draftLines(r.priced).map((l) => [l.promoDiscount, l.promoQty, l.combo?.[0]?.times])).toEqual([[9_000, 1, 1], [9_000, 1, 1]])
  })

  it('còn 1, bộ cần 2 đơn vị → không giữ bộ nào: dòng giá thường, chương trình không áp', () => {
    const r = applyPromoLimits(priced(tabOf(1, 1), core(1)), lim(1))
    expect(r.priced.lines.map((l) => [l.promoDiscount, l.policyRef, l.combo, l.promoQty])).toEqual([[0, undefined, undefined, undefined], [0, undefined, undefined, undefined]])
    expect(r.dropped).toEqual(['CT-KM'])
    expect(r.priced.policyRefs).toBeUndefined()
  })
})

describe('NT-BH-144 B4 — lý do bộ chưa thành hiện cùng bộ đã áp', () => {
  it('explain Core nối "Thiếu … để thành bộ …" → bảng khuyến mại nhận nguyên câu', () => {
    const why = 'Combo Khoai + miến × 1: −18.000 · Thiếu 1 gói Miến để thành bộ Khoai + miến (2)'
    expect(coreOutcome(core(1, why), bySku).applied).toEqual([{ key: 'CT-KM', explain: why }])
  })
})
