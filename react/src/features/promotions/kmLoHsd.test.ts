// [2026-11-29 02:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-064: dòng giảm theo lô / HSD — lô Core trả đi nguyên lên dòng đơn; thu ngân không chọn lô (đóng góp)
import { describe, expect, it } from 'vitest'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { coreOutcome, type CoreEvaluate } from './corePromotions'
import { draftLines, priceTab } from './pricing'

const product = (sku: string) => ({ id: sku, sku, name: sku, unitName: 'Lon', taxRate: 8, price: 0 }) as unknown as Product
const products = new Map([['SUA400', product('SUA400')], ['SUA900', product('SUA900')]])
const tab = {
  id: 'tab-64', no: 1, note: '',
  lines: [
    { lineId: 'l1', product: products.get('SUA400'), unit: 'Lon', ratio: 1, unitPrice: 100_000, qty: 3 },
    { lineId: 'l2', product: products.get('SUA900'), unit: 'Lon', ratio: 1, unitPrice: 200_000, qty: 1 },
  ],
} as unknown as InvoiceTab
const L1 = { lotNo: 'L1', expDate: '2026-12-05', qty: 1 }
const L2 = { lotNo: 'L2', expDate: '2027-06-01', qty: 2 }
const res: CoreEvaluate = {
  applied: [{ policyRef: { key: 'KM-CAN-DATE', version: 1, hash: 'h' }, explain: 'HSD còn ≤ 30 ngày giảm 20 %' }, { policyRef: { key: 'KM-900', version: 1, hash: 'h9' }, explain: 'SUA900 giảm 10.000' }],
  skipped: [],
  policyRefs: [{ key: 'KM-CAN-DATE', version: 1, hash: 'h', policyId: 'p1' }, { key: 'KM-900', version: 1, hash: 'h9', policyId: 'p2' }],
  gifts: [],
  discounts: [
    { lineKey: 'l1', sku: 'SUA400', qty: 1, amount: 20_000, lots: [L1], plan: [L1, L2], policyRef: { key: 'KM-CAN-DATE', version: 1, line: 'discount' } },
    { lineKey: 'l2', sku: 'SUA900', qty: 1, amount: 10_000, policyRef: { key: 'KM-900', version: 1, line: 'discount' } },
  ],
}

describe('NT-BH-064 — khuyến mại theo lô trên máy bán', () => {
  it('dòng giảm theo lô mang promoLots + lotPlan lên đơn; dòng giảm thường không có lô', () => {
    const { outcome, refs } = coreOutcome(res, (sku) => products.get(sku))
    expect(refs.lots).toEqual({ l1: { promoLots: [L1], lotPlan: [L1, L2] } })
    const draft = draftLines(priceTab(tab, outcome, (sku) => products.get(sku), refs))
    expect(draft.find((l) => l.lineId === 'l1')).toMatchObject({ promoDiscount: 20_000, promoLots: [L1], lotPlan: [L1, L2] })
    expect(draft.find((l) => l.lineId === 'l2')).not.toHaveProperty('lotPlan')
  })

  it('dòng giảm tay (thu ngân giảm) → không gửi lô theo chương trình', () => {
    const t = { ...tab, lines: [{ ...tab.lines[0]!, manualDiscount: { kind: 'amount', value: 5_000 } }] } as unknown as InvoiceTab
    const { outcome, refs } = coreOutcome(res, (sku) => products.get(sku))
    const draft = draftLines(priceTab(t, outcome, (sku) => products.get(sku), refs))
    expect(draft[0]).not.toHaveProperty('promoLots')
  })
})
