// [2026-12-12 Võ Hoàng] NT-BH-121: quà Z theo chương trình BH18 — Core trả `z` trên quà → dòng quà gửi `zBill`, đơn dự phòng tách bill Z,
// đơn chỉ có quà Z bị chặn trước; thu ngân không thao tác gì (đóng góp)
import { describe, expect, it } from 'vitest'
import type { OrderDraft, Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { onlyZGifts, precheck } from '@/features/checkout/checkout'
import { buildLocalOrder } from '@/features/fallback/localOrder'
import { coreGiftKey, coreOutcome, type CoreEvaluate } from './corePromotions'
import { draftLines, priceTab } from './pricing'

const product = (sku: string, name: string, taxRate = 8) => ({ id: sku, sku, name, unitName: 'Hộp', taxRate, price: 0 }) as unknown as Product
const products = new Map([['SUA', product('SUA', 'Biomil')], ['BINH', product('BINH', 'Bình nước')], ['MUONG', product('MUONG', 'Muỗng')]])
const find = (sku: string) => products.get(sku)
const tabOf = (qty: number) => ({
  id: 'tab-z', no: 1, note: '',
  lines: qty ? [{ lineId: 'l1', product: products.get('SUA'), unit: 'Hộp', ratio: 1, unitPrice: 325_000, qty }] : [],
}) as unknown as InvoiceTab

// Mua 2 Biomil tặng 1 bình nước (tích Z) + 1 muỗng (không tích).
const res: CoreEvaluate = {
  applied: [{ policyRef: { key: 'CT-Z', version: 2, hash: 'hz' }, explain: 'Mua 2 SUA tặng 1 BINH + 1 MUONG' }],
  skipped: [],
  policyRefs: [{ key: 'CT-Z', version: 2, hash: 'hz', policyId: 'ban-hang:sale_programs:9' }],
  gifts: [
    { sku: 'BINH', qty: 1, z: true, policyRef: { key: 'CT-Z', version: 2, line: 'gift' } },
    { sku: 'MUONG', qty: 1, policyRef: { key: 'CT-Z', version: 2, line: 'gift' } },
  ],
  discounts: [],
}

describe('NT-BH-121 — quà Z theo chương trình (máy bán)', () => {
  it('quà Core trả z → dòng quà mang zBill khi gửi; quà không z và hàng mua không có zBill', () => {
    const { outcome, refs } = coreOutcome(res, find)
    expect(refs.zGifts).toEqual({ [coreGiftKey('CT-Z', 'BINH')]: true })
    const priced = priceTab(tabOf(2), outcome, find, refs)
    const draft = draftLines(priced)
    expect(draft.find((l) => l.sku === 'BINH')).toMatchObject({ isGift: true, zBill: true, clientUnitPrice: 0, policyRef: { key: 'CT-Z', line: 'gift' } })
    expect(draft.find((l) => l.sku === 'MUONG')).not.toHaveProperty('zBill')
    expect(draft.find((l) => l.sku === 'SUA')).not.toHaveProperty('zBill')
  })

  it('chương trình không tích Z → không có zGifts, đơn gửi như cũ', () => {
    const plain = { ...res, gifts: res.gifts.map((g) => ({ sku: g.sku, qty: g.qty, policyRef: g.policyRef })) }
    const { refs } = coreOutcome(plain, find)
    expect(refs).not.toHaveProperty('zGifts')
  })

  it('đơn dự phòng: quà Z sang bill Z (mã + Z), hàng mua + quà thường ở bill chính', () => {
    const { outcome, refs } = coreOutcome(res, find)
    const priced = priceTab(tabOf(2), outcome, find, refs)
    const draft = { id: 'tab-z', reservedCode: 'CN01BT10000', businessDate: '2026-12-12', payment: { mode: 'cash', cashGiven: 650_000 }, customer: { retail: true }, lines: draftLines(priced) } as unknown as OrderDraft
    const order = buildLocalOrder(draft, priced)
    expect(order.lines.map((l) => l.sku).sort()).toEqual(['MUONG', 'SUA'])
    expect(order.zBill?.code).toBe('CN01BT10000Z')
    expect(order.zBill?.lines.map((l) => [l.sku, l.unitQty, l.amount, l.sendTax])).toEqual([['BINH', 1, 0, false]])
    expect(order.total).toBe(650_000)
  })

  it('đơn chỉ có quà Z (không có hàng mua) → chặn trước khi thanh toán', () => {
    const { outcome, refs } = coreOutcome(res, find)
    const ok = priceTab(tabOf(2), outcome, find, refs)
    expect(onlyZGifts(ok)).toBe(false)
    // Hàng mua bị bớt hết nhưng kết quả Core cũ còn quà Z.
    const zOnly = { ...ok, lines: ok.lines.filter((l) => l.gift) }
    expect(onlyZGifts(zOnly)).toBe(true)
    const tab = { ...tabOf(2), lines: [{ ...tabOf(2).lines[0]!, qty: 2 }] } as InvoiceTab
    expect(precheck(tab, { minTotal: 0 }, { ...zOnly, totals: { ...ok.totals, total: 0, untaxedSkus: [] } })).toBe('Thêm hàng khách mua trước khi tặng quà Z.')
  })
})
