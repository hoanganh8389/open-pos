import { describe, expect, it } from 'vitest'
import type { Order, OrderDraft, Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { buildReceipt, renderReceiptHtml } from '@/core/receipt'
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

const bundle = { code: 'BO-BI-THIT', name: 'Bí đỏ + thịt 500 g', times: 1, discount: 40_000, lines: [{ lineKey: 'bi', qty: 1, amount: 10_000 }, { lineKey: 'thit', qty: 500, amount: 30_000 }] }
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
    expect(comboLinesOf(res.applied)).toEqual({ bi: [{ ...combo, qty: 1, amount: 10_000 }], thit: [{ ...combo, qty: 500, amount: 30_000 }] })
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
    expect(a.find((l) => l.lineId === 'bi')).toMatchObject({ promoDiscount: 10_000, combo: [{ ...combo, qty: 1, amount: 10_000 }] })
    expect(a.find((l) => l.lineId === 'thit')).toMatchObject({ promoDiscount: 30_000, combo: [{ ...combo, qty: 500, amount: 30_000 }] })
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
    expect(o.lines.find((l) => l.lineId === 'bi')?.combo).toEqual([{ ...combo, qty: 1, amount: 10_000 }])
    expect(o.lines.find((l) => l.lineId === 'sua')).not.toHaveProperty('combo')
    expect(o.total).toBe(230_000)
  })
})

// [2026-12-26 Võ Hoàng] NGHIEM-THU — NT-BH-144 chốt 26/12: bill nhóm theo bộ — dòng tên bộ, từng hàng của bộ in như dòng thường (SL / CK phần của bộ),
//   cuối nhóm "Giá lẻ … - giảm …"; phần dư in dòng thường; thuế theo thuế suất trên Tổng thanh toán. Chỉ đổi cách in — tổng, giảm giá, thuế, thanh toán giữ nguyên (LUẬT I-0) (đóng góp)
describe('NT-BH-144 · bill gom bộ combo (chốt 26/12)', () => {
  /** Dòng đơn như máy chủ trả: thuế tách từ thành tiền (giá gồm thuế). */
  const line = (lineId: string, name: string, unitName: string, unitQty: number, unitPrice: number, promoDiscount: number, taxRate: number, extra: object = {}, unitRatio = 1) => {
    const total = Math.round(unitPrice * unitQty) - promoDiscount
    const net = Math.round(total / (1 + taxRate / 100))
    return { lineId, productId: lineId, sku: lineId, unitName, unitQty, clientUnitPrice: unitPrice, name, unitRatio, unitPrice, taxRate, amount: net, taxAmount: total - net, promoDiscount, promotions: [], ...extra }
  }
  const order = (lines: Order['lines']): Order => {
    const total = lines.reduce((t, l) => t + l.amount + l.taxAmount, 0)
    return {
      id: 'o1', code: 'HD2612000001', status: 'completed', businessDate: '2026-12-26', createdAt: new Date(2026, 11, 26, 9, 0, 0).toISOString(),
      customer: { id: '', name: 'Khách lẻ', phone: '' }, lines,
      subtotal: lines.reduce((t, l) => t + l.amount, 0), taxTotal: lines.reduce((t, l) => t + l.taxAmount, 0), total,
      payment: { mode: 'cash', cashGiven: total, change: 0 },
      flags: { oversold: false, promoMismatch: false }, promotions: [], mirror: { status: 'pending' },
    }
  }
  const ctx = { store: { name: 'Shop 1' }, cashier: 'A' }
  const strip = (o: Order): Order => ({ ...o, lines: o.lines.map((l) => omit(l, 'combo')) })
  const vnd = (s: string) => Number(s.replace(/\./g, ''))
  /** Khách trả theo bill: cộng cột Thành tiền (hàng trong bộ in giá gốc) trừ "giảm" ở dòng cuối mỗi nhóm. */
  const paid = (m: ReturnType<typeof buildReceipt>) => m.items.reduce((t, i) => (i.kind === 'note' ? t - vnd(i.name.split('giảm ')[1]!) : t + vnd(i.total)), 0)
  const rows = (m: ReturnType<typeof buildReceipt>) => m.items.map((i) => (i.kind ? [i.kind, i.name] : [i.name, i.qty, i.price, i.discount, i.total]))

  // Giỏ thử TEST-BILL-COMBO-2612 (CN02): 2 R1A 100.000 + R1Q 20.000 + R1Q2 15.000, thuế 8 %. Core: bộ A (R1A + R1Q) giá 100.000 giảm 20.000
  //   (R1A 16.667 · R1Q 3.333), bộ B (R1A + R1Q2) giá 99.000 giảm 16.000 (R1A 13.914 · R1Q2 2.086) — số thật evaluate trả 26/12.
  const A = { key: 'TEST-BILL-COMBO-2612', code: 'A', name: 'Combo A (X + Y)', times: 1 }
  const B = { key: 'TEST-BILL-COMBO-2612', code: 'B', name: 'Combo B (X + Z)', times: 1 }
  const cart = (r1aQty = 2) => order([
    line('R1A', 'Sữa thử R1 A', 'Hộp', r1aQty, 100_000, 30_581, 8, { combo: [{ ...A, qty: 1, amount: 16_667 }, { ...B, qty: 1, amount: 13_914 }] }),
    line('R1Q', 'Quà thử R1 Q', 'Hộp', 1, 20_000, 3_333, 8, { combo: [{ ...A, qty: 1, amount: 3_333 }] }),
    line('R1Q2', 'Quà thử R1 Q2', 'Hộp', 1, 15_000, 2_086, 8, { combo: [{ ...B, qty: 1, amount: 2_086 }] }),
  ])

  const groups = [
    ['head', 'Combo A (X + Y)'],
    ['Sữa thử R1 A', '1', '', '', '100.000'],
    ['Quà thử R1 Q', '1', '', '', '20.000'],
    ['note', 'Giá lẻ 120.000 - giảm 20.000'],
    ['head', 'Combo B (X + Z)'],
    ['Sữa thử R1 A', '1', '', '', '100.000'],
    ['Quà thử R1 Q2', '1', '', '', '15.000'],
    ['note', 'Giá lẻ 115.000 - giảm 16.000'],
  ]

  it('ví dụ chốt 26/12: dòng tên bộ (như khai, không "× 1"), hàng của bộ chỉ tên / SL / giá gốc; 2 R1A tách một hộp mỗi bộ', () => {
    const m = buildReceipt(cart(), ctx)
    expect(rows(m)).toEqual(groups)
    expect(m.items.filter((i) => !i.kind).every((i) => i.inBundle && i.unit === 'Hộp')).toBe(true)
    // ot-chuong: bill không có dòng \"Số lượng mặt hàng\" (NT-BH-113).
    expect(m.summary.map((r) => [r.label, r.value])).toEqual([
      ['Tổng tiền hàng', '235.000'],
      ['Tổng giảm giá', '-36.000'],
      ['Thuế GTGT 8%', '14.742'],
      ['TỔNG THANH TOÁN', '199.000'],
    ])
    const html = renderReceiptHtml(m)
    expect(html).not.toContain('Combo Combo')
    expect(html).toContain('<tr class="r-head"><td colspan="5"><div class="r-clip">Combo A (X + Y)</div></td></tr>') // một dòng, dài thì "…"
    expect(html).toContain('R1A · Hộp')
    expect(html).toContain('<td class="r-in"><div>Sữa thử R1 A</div><div class="r-sub">R1A · Hộp</div></td><td>1</td><td></td><td></td><td>100.000</td>')
    expect(html).toContain('Giá lẻ 120.000 - giảm 20.000')
  })

  it('LUẬT I-0: tổng, giảm giá, thuế, thanh toán giống hệt đơn không ghi combo; cộng cột Thành tiền − giảm của các nhóm = TỔNG THANH TOÁN', () => {
    for (const o of [cart(), cart(3)]) {
      const a = buildReceipt(o, ctx)
      const b = buildReceipt(strip(o), ctx)
      expect(a.summary).toEqual(b.summary)
      expect(a.payment).toEqual(b.payment)
      expect(paid(a)).toBe(o.total)
      expect(paid(b)).toBe(o.total)
    }
  })

  it('phần dư: 3 R1A, 2 vào bộ → còn 1 R1A in dòng thường giá lẻ, đặt sau các bộ của dòng', () => {
    const m = buildReceipt(cart(3), ctx)
    expect(rows(m)).toEqual([...groups, ['Sữa thử R1 A', '1', '100.000', '0', '100.000']])
    expect(m.items.at(-1)).not.toHaveProperty('inBundle')
    expect(m.summary.find((r) => r.label === 'TỔNG THANH TOÁN')?.value).toBe('299.000')
  })

  it('dòng tách hai bộ, thành tiền dòng lệch phần bộ (giảm khác 1.000 trên dòng): phần lệch dồn vào phần cuối, cộng các phần = thành tiền dòng', () => {
    const o = cart()
    const l0 = o.lines[0]!
    o.lines[0] = { ...l0, amount: l0.amount - 926, taxAmount: l0.taxAmount - 74 }
    o.total -= 1_000
    o.taxTotal -= 74
    const m = buildReceipt(o, ctx)
    expect(rows(m)[5]).toEqual(['Sữa thử R1 A', '1', '', '', '100.000'])
    expect(rows(m)[7]).toEqual(['note', 'Giá lẻ 115.000 - giảm 17.000'])
    expect(paid(m)).toBe(o.total)
  })

  it('bộ lặp 2 lần + hàng cân: tên bộ "× 2", SL hàng = SL một bộ × 2, giá lẻ / giảm của cả nhóm; dòng ngoài bộ in như cũ', () => {
    const bt = { key: 'CT-COMBO', code: 'BO-BI-THIT', name: 'Bí đỏ + thịt 500 g', times: 2 }
    const o = order([
      line('bi', 'Bí đỏ', 'Quả', 2, 60_000, 20_000, 0, { combo: [{ ...bt, qty: 2, amount: 20_000 }] }),
      line('thit', 'Thịt ba chỉ', 'Kg', 1, 360_000, 60_000, 0, { combo: [{ ...bt, qty: 1000, amount: 60_000 }] }, 1000),
      line('sua', 'Sữa', 'Hộp', 1, 30_000, 0, 0),
    ])
    expect(rows(buildReceipt(o, ctx))).toEqual([
      ['head', 'Bí đỏ + thịt 500 g × 2'],
      ['Bí đỏ', '2', '', '', '120.000'],
      ['Thịt ba chỉ', '1', '', '', '360.000'],
      ['note', 'Giá lẻ 480.000 - giảm 80.000'],
      ['Sữa', '1', '30.000', '0', '30.000'],
    ])
  })

  it('đơn cũ: không combo, hoặc combo thiếu tiền giảm (đơn 25/12) → in từng dòng như cũ, chỉ đổi khối thuế', () => {
    const old = cart().lines.map((l) => ({ ...l, combo: l.combo?.map((c) => omit(c, 'amount')) }))
    for (const o of [strip(cart()), order(old)]) {
      const m = buildReceipt(o, ctx)
      expect(rows(m)).toEqual([
        ['Sữa thử R1 A', '2', '100.000', '30.581', '169.419'],
        ['Quà thử R1 Q', '1', '20.000', '3.333', '16.667'],
        ['Quà thử R1 Q2', '1', '15.000', '2.086', '12.914'],
      ])
      expect(m.items.every((i) => !('kind' in i) && !('inBundle' in i))).toBe(true)
      expect(renderReceiptHtml(m)).not.toContain('r-head')
    }
  })

  it('in lại từ màn Đơn hàng: đơn đọc lại từ máy chủ (JSON) in y như lúc bán', () => {
    const o = cart()
    const again = JSON.parse(JSON.stringify(o)) as Order
    expect(renderReceiptHtml(buildReceipt(again, ctx))).toBe(renderReceiptHtml(buildReceipt(o, ctx)))
  })

  it('đơn dự phòng (mất mạng): giỏ → Core → dòng đơn → đơn tại máy → bill gom bộ, tổng như đơn', () => {
    const pricedA = priceTab(tab, coreOutcome(res, bySku).outcome, bySku, coreOutcome(res, bySku).refs)
    const draft = {
      id: 'o-local', businessDate: '2026-12-26', customer: { kind: 'walk-in' }, lines: draftLines(pricedA),
      payment: { mode: 'cash', cashGiven: 230_000 }, promotionSelections: [], policyRefs: pricedA.policyRefs,
    } as unknown as OrderDraft
    const o = buildLocalOrder(draft, pricedA)
    const m = buildReceipt(o, ctx)
    expect(rows(m)).toEqual([
      ['head', 'Bí đỏ + thịt 500 g'],
      ['Bí đỏ', '1', '', '', '60.000'],
      ['Thịt ba chỉ', '0,5', '', '', '180.000'],
      ['note', 'Giá lẻ 240.000 - giảm 40.000'],
      ['Sữa', '1', '30.000', '0', '30.000'],
    ])
    expect(m.summary.find((r) => r.label === 'TỔNG THANH TOÁN')?.value).toBe('230.000')
    expect(buildReceipt(strip(o), ctx).summary).toEqual(m.summary)
  })

  it('tên bộ có ký tự đặc biệt được thoát', () => {
    const o = cart()
    o.lines = o.lines.map((l) => ({ ...l, combo: l.combo?.map((c) => ({ ...c, name: 'Bí <hành>' })) }))
    const html = renderReceiptHtml(buildReceipt(o, ctx))
    expect(html).toContain('Bí &lt;hành&gt;')
    expect(html).not.toContain('Bí <hành>')
  })
})
