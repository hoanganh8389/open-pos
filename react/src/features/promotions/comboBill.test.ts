import { describe, expect, it } from 'vitest'
import type { Order, OrderDraft, Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { buildReceipt, comboLabels, renderReceiptHtml } from '@/core/receipt'
import { buildLocalOrder } from '@/features/fallback/localOrder'
import { comboLinesOf, coreOutcome, type CoreEvaluate } from './corePromotions'
import { draftLines, priceTab } from './pricing'

// [2026-12-25 Võ Hoàng] NGHIEM-THU — NT-BH-144: bill in "Combo <tên> × n" + bản chụp đơn ghi dòng thuộc bộ nào (lines[].combo). Không đổi tiền (đóng góp)

const product = (sku: string, name: string, unitName: string) => ({ id: sku, sku, name, unitName, taxRate: 0, price: 0 }) as unknown as Product
const products = new Map([
  ['BI', product('BI', 'Bí đỏ', 'Quả')],
  ['THIT', product('THIT', 'Thịt ba chỉ', 'Gam')],
  ['HANH', product('HANH', 'Hành', 'Gam')],
  ['SUA', product('SUA', 'Sữa', 'Hộp')],
])
const bySku = (sku: string) => products.get(sku)

// V1 phiếu NT-BH-144: 1 bí 60.000 + 0,5 kg thịt (360.000 / kg) — bộ 200.000, giảm 40.000 (bí 10.000 · thịt 30.000).
const tab = {
  id: 'tab-1', no: 1, note: '',
  lines: [
    { lineId: 'bi', product: products.get('BI'), unit: 'Quả', ratio: 1, unitPrice: 60_000, qty: 1 },
    { lineId: 'thit', product: products.get('THIT'), unit: 'Kg', ratio: 1000, unitPrice: 360_000, qty: 0.5 },
    { lineId: 'sua', product: products.get('SUA'), unit: 'Hộp', ratio: 1, unitPrice: 30_000, qty: 1 },
  ],
} as unknown as InvoiceTab

const bundle = { code: 'BO-BI-THIT', name: 'Bí đỏ + thịt 500 g', times: 1, discount: 40_000, lines: [{ lineKey: 'bi', qty: 1 }, { lineKey: 'thit', qty: 500 }] }
const res: CoreEvaluate = {
  applied: [{
    policyRef: { key: 'CT-COMBO', version: 2, hash: 'hc' }, explain: 'Combo Bí đỏ + thịt 500 g × 1: −40.000',
    ruleContract: 'sale.promo.combo@2', result: { detail: { bundles: [bundle] } },
  }],
  skipped: [],
  policyRefs: [{ key: 'CT-COMBO', version: 2, hash: 'hc', policyId: 'ban-hang:sale_programs:9' }],
  gifts: [],
  discounts: [
    { lineKey: 'bi', sku: 'BI', qty: 1, amount: 10_000, policyRef: { key: 'CT-COMBO', version: 2, line: 'discount' } },
    { lineKey: 'thit', sku: 'THIT', qty: 500, amount: 30_000, policyRef: { key: 'CT-COMBO', version: 2, line: 'discount' } },
  ],
}
/** Cùng kết quả, Core cũ / khuôn khác: không có chi tiết bộ. */
const plain: CoreEvaluate = { ...res, applied: [{ policyRef: res.applied[0]!.policyRef, explain: 'Giảm 40.000' }] }

/** Bỏ một khoá (so hai bản giống hệt ngoài trường đó). */
const omit = <T extends object>(o: T, k: string) => Object.fromEntries(Object.entries(o).filter(([x]) => x !== k)) as T

const combo = { key: 'CT-COMBO', code: 'BO-BI-THIT', name: 'Bí đỏ + thịt 500 g', times: 1 }

describe('NT-BH-144 · bộ combo từ kết quả Core', () => {
  it('detail.bundles của combo@2 → bộ theo dòng (mã chương trình + mã bộ + tên + số bộ + SL dòng thuộc bộ)', () => {
    expect(comboLinesOf(res.applied)).toEqual({ bi: [{ ...combo, qty: 1 }], thit: [{ ...combo, qty: 500 }] })
  })

  it('khuôn khác / thiếu chi tiết / chương trình không có dòng trên đơn → không có bộ', () => {
    expect(comboLinesOf(plain.applied)).toEqual({})
    expect(comboLinesOf([{ ...res.applied[0]!, ruleContract: 'sale.promo.pool_combo@3' }])).toEqual({})
    expect(comboLinesOf([{ ...res.applied[0]!, result: { detail: { bundles: [{ code: 'X', times: 0, lines: [] }] } } }])).toEqual({})
    expect(comboLinesOf(res.applied, new Set(['CT-KHAC']))).toEqual({})
  })

  it('một dòng góp vào hai bộ (V6): dòng mang cả hai', () => {
    const two = [{ ...res.applied[0]!, result: { detail: { bundles: [
      bundle,
      { code: 'BO-BI-HANH', name: 'Bí đỏ + hành 200 g', times: 1, discount: 5_000, lines: [{ lineKey: 'bi', qty: 1 }, { lineKey: 'hanh', qty: 200 }] },
    ] } } }]
    expect(comboLinesOf(two).bi?.map((c) => c.code)).toEqual(['BO-BI-THIT', 'BO-BI-HANH'])
  })
})

describe('NT-BH-144 · dòng đơn gửi máy chủ mang combo, tiền không đổi', () => {
  const withCombo = coreOutcome(res, bySku)
  const without = coreOutcome(plain, bySku)
  const pricedA = priceTab(tab, withCombo.outcome, bySku, withCombo.refs)
  const pricedB = priceTab(tab, without.outcome, bySku, without.refs)

  it('tổng, tiền giảm, policyRefs giống hệt khi không có chi tiết bộ', () => {
    expect(pricedA.totals).toEqual(pricedB.totals)
    expect(pricedA.promoDiscount).toBe(40_000)
    expect(pricedA.policyRefs).toEqual(pricedB.policyRefs)
    expect(pricedA.lines.map((l) => [l.lineId, l.promoDiscount])).toEqual(pricedB.lines.map((l) => [l.lineId, l.promoDiscount]))
  })

  it('dòng thuộc bộ gửi `combo`; dòng ngoài bộ và đơn không có bộ: không có trường', () => {
    const a = draftLines(pricedA)
    expect(a.find((l) => l.lineId === 'bi')).toMatchObject({ promoDiscount: 10_000, combo: [{ ...combo, qty: 1 }] })
    expect(a.find((l) => l.lineId === 'thit')).toMatchObject({ promoDiscount: 30_000, combo: [{ ...combo, qty: 500 }] })
    expect(a.find((l) => l.lineId === 'sua')).not.toHaveProperty('combo')
    const b = draftLines(pricedB)
    expect(b.every((l) => !('combo' in l))).toBe(true)
    // Bỏ trường combo thì hai bản dòng đơn giống hệt.
    expect(a.map((l) => omit(l, 'combo'))).toEqual(b)
  })

  it('đơn dự phòng (mất mạng) giữ combo trên dòng để in bill', () => {
    const draft = {
      id: 'o-local', businessDate: '2026-12-25', customer: { kind: 'walk-in' }, lines: draftLines(pricedA),
      payment: { mode: 'cash', cashGiven: 230_000 }, promotionSelections: [], policyRefs: pricedA.policyRefs,
    } as unknown as OrderDraft
    const o = buildLocalOrder(draft, pricedA)
    expect(o.lines.find((l) => l.lineId === 'bi')?.combo).toEqual([{ ...combo, qty: 1 }])
    expect(o.lines.find((l) => l.lineId === 'sua')).not.toHaveProperty('combo')
    expect(o.total).toBe(230_000)
  })
})

describe('NT-BH-144 · bill in dòng combo', () => {
  const line = (lineId: string, sku: string, name: string, unitName: string, unitQty: number, unitPrice: number, promoDiscount: number, extra = {}) => ({
    lineId, productId: sku, sku, unitName, unitQty, clientUnitPrice: unitPrice, name, unitRatio: 1, unitPrice, taxRate: 0,
    amount: Math.round(unitPrice * unitQty) - promoDiscount, taxAmount: 0, promoDiscount, promotions: [], ...extra,
  })
  const base: Order = {
    id: 'o1', code: 'HD2612000001', status: 'completed', businessDate: '2026-12-25', createdAt: new Date(2026, 11, 25, 9, 0, 0).toISOString(),
    customer: { id: '', name: 'Khách lẻ', phone: '' },
    lines: [
      line('bi', 'BI', 'Bí đỏ', 'Quả', 1, 60_000, 10_000, { combo: [{ ...combo, qty: 1 }] }),
      line('thit', 'THIT', 'Thịt ba chỉ', 'Kg', 0.5, 360_000, 30_000, { combo: [{ ...combo, qty: 500 }] }),
      line('sua', 'SUA', 'Sữa', 'Hộp', 1, 30_000, 0),
    ],
    subtotal: 230_000, taxTotal: 0, total: 230_000,
    payment: { mode: 'cash', cashGiven: 230_000, change: 0 },
    flags: { oversold: false, promoMismatch: false }, promotions: [], mirror: { status: 'pending' },
  }
  const ctx = { store: { name: 'Shop 1' }, cashier: 'A' }
  const strip = (o: Order): Order => ({ ...o, lines: o.lines.map((l) => omit(l, 'combo')) })

  it('V1: một dòng "Combo Bí đỏ + thịt 500 g × 1" dưới dòng cuối của bộ; không in mã bộ như mặt hàng', () => {
    const m = buildReceipt(base, ctx)
    expect(m.items.map((i) => i.combos)).toEqual([undefined, ['Combo Bí đỏ + thịt 500 g × 1'], undefined])
    expect(m.items.map((i) => i.sku)).toEqual(['BI', 'THIT', 'SUA'])
    const html = renderReceiptHtml(m)
    expect(html.match(/Combo Bí đỏ \+ thịt 500 g × 1/g)).toHaveLength(1)
    expect(html.indexOf('Combo Bí đỏ')).toBeGreaterThan(html.indexOf('Thịt ba chỉ'))
    expect(html.indexOf('Combo Bí đỏ')).toBeLessThan(html.indexOf('Sữa'))
    expect(html).not.toContain('BO-BI-THIT')
  })

  it('tiền trên bill giống hệt đơn không ghi combo (cột CK, tổng, thanh toán)', () => {
    const a = buildReceipt(base, ctx)
    const b = buildReceipt(strip(base), ctx)
    expect(a.summary).toEqual(b.summary)
    expect(a.payment).toEqual(b.payment)
    expect(a.items.map((i) => omit(i, 'combos'))).toEqual(b.items)
    expect(a.items[1]).toMatchObject({ qty: '0,5', discount: '30.000', total: '150.000' })
  })

  it('đơn cũ / không combo: bill như cũ, không có khoá combos, HTML không có dòng combo', () => {
    const m = buildReceipt(strip(base), ctx)
    expect(m.items.every((i) => !('combos' in i))).toBe(true)
    expect(renderReceiptHtml(m)).not.toContain('r-combo"')
  })

  it('hai bộ, bộ 2 lần; tên có ký tự đặc biệt được thoát', () => {
    const o: Order = {
      ...base,
      lines: [
        line('bi', 'BI', 'Bí đỏ', 'Quả', 2, 60_000, 14_286, { combo: [{ ...combo, qty: 1 }, { key: 'CT-COMBO', code: 'BO-BI-HANH', name: 'Bí <hành>', times: 1, qty: 1 }] }),
        line('thit', 'THIT', 'Thịt ba chỉ', 'Kg', 1, 360_000, 60_000, { combo: [{ ...combo, times: 2, qty: 1000 }] }),
        line('hanh', 'HANH', 'Hành', 'Kg', 0.2, 50_000, 714, { combo: [{ key: 'CT-COMBO', code: 'BO-BI-HANH', name: 'Bí <hành>', times: 1, qty: 200 }] }),
      ],
    }
    expect([...comboLabels(o.lines).entries()]).toEqual([[1, ['Combo Bí đỏ + thịt 500 g × 2']], [2, ['Combo Bí <hành> × 1']]])
    const html = renderReceiptHtml(buildReceipt(o, ctx))
    expect(html).toContain('Combo Bí &lt;hành&gt; × 1')
    expect(html).not.toContain('Bí <hành>')
  })
})
