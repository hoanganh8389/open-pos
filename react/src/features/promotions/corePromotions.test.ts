import { describe, expect, it } from 'vitest'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { coreEvaluateBody, coreGiftKey, coreOutcome, promoChannel, promoClock, type CoreEvaluate } from './corePromotions'
import { draftLines, priceTab } from './pricing'

// NT-BH-003: khuyến mại do Core tính → dòng quà 0đ + tiền giảm theo dòng, mỗi dòng mang chương trình; đơn mang policyRefs (kèm băm).

const product = (sku: string, name: string, taxRate = 8) => ({ id: sku, sku, name, unitName: 'Hộp', taxRate, price: 0 }) as unknown as Product
const products = new Map([['SUA330', product('SUA330', 'Sữa 330')], ['SUA900', product('SUA900', 'Sữa 900')], ['QUA01', product('QUA01', 'Quà tặng')]])
const tab = {
  id: 'tab-1', no: 1, note: '',
  lines: [
    { lineId: 'l1', product: products.get('SUA330'), unit: 'Hộp', ratio: 1, unitPrice: 330_000, qty: 4 },
    { lineId: 'l2', product: products.get('SUA900'), unit: 'Lốc_2', ratio: 2, unitPrice: 1_800_000, qty: 1 },
    { lineId: 'l3', product: products.get('SUA330'), unit: 'Hộp', ratio: 1, unitPrice: 330_000, qty: 1, manualDiscount: { kind: 'amount', value: 10_000 } },
  ],
} as unknown as InvoiceTab

const res: CoreEvaluate = {
  applied: [
    { policyRef: { key: 'CT-SUA330', version: 1, hash: 'h1' }, explain: 'Mua 2 SUA330 tặng 1 QUA01: mua 4 → 2 lần → tặng 2 QUA01' },
    { policyRef: { key: 'CT-SUA900', version: 3, hash: 'h3' }, explain: 'SUA900 giảm 10 %' },
  ],
  skipped: [{ key: 'CT-KHAC', reason: 'cửa hàng CN01 đã hết hạn mức' }],
  policyRefs: [
    { key: 'CT-SUA330', version: 1, hash: 'h1', policyId: 'ban-hang:sale_programs:1' },
    { key: 'CT-SUA900', version: 3, hash: 'h3', policyId: 'ban-hang:sale_programs:2' },
  ],
  gifts: [{ sku: 'QUA01', qty: 2, policyRef: { key: 'CT-SUA330', version: 1, line: 'gift' } }],
  discounts: [{ lineKey: 'l2', sku: 'SUA900', qty: 2, amount: 180_000, policyRef: { key: 'CT-SUA900', version: 3, line: 'discount' } }],
}

describe('Khuyến mại do Core tính (NT-BH-003)', () => {
  it('thân gọi evaluate: quy về đơn vị nhỏ nhất, bỏ dòng giảm tay, kèm chi nhánh + kênh', () => {
    expect(coreEvaluateBody(tab, 'CN01', '2026-11-12', { time: '19:00', weekday: 5 })).toEqual({
      docDate: '2026-11-12', branchCode: 'CN01', channel: 'pos', at: { time: '19:00', weekday: 5 }, orderType: 'retail',
      lines: [{ lineKey: 'l1', sku: 'SUA330', qty: 4, price: 330_000 }, { lineKey: 'l2', sku: 'SUA900', qty: 2, price: 900_000 }],
    })
  })

  // [2026-11-29 01:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-065: kênh bán + loại kênh trong thân evaluate; đổi kênh → thân đổi (tính lại) (đóng góp)
  it('kênh bán: chưa chọn = kênh đầu danh sách kèm loại; đã chọn kênh online → gửi kênh + online; đổi kênh thì thân đổi', () => {
    const sources = [{ code: 'GAN_SHOP', kind: 'offline' as const }, { code: 'ZALO', kind: 'online' as const }]
    const at = { time: '19:00', weekday: 5 }
    const off = coreEvaluateBody(tab, 'CN01', '2026-11-12', at, undefined, sources)
    expect(off).toMatchObject({ channel: 'GAN_SHOP', channelKind: 'offline' })
    const on = coreEvaluateBody({ ...tab, saleSource: 'ZALO' } as InvoiceTab, 'CN01', '2026-11-12', at, undefined, sources)
    expect(on).toMatchObject({ channel: 'ZALO', channelKind: 'online' })
    expect(JSON.stringify(on)).not.toBe(JSON.stringify(off))
    expect(promoChannel({ saleSource: 'KENH_LA' }, sources)).toEqual({ channel: 'KENH_LA' })
    expect(promoChannel({}, undefined)).toEqual({ channel: 'pos' })
  })

  // NT-BH-049: quà lựa chọn — quà thu ngân đã chọn theo chương trình đi kèm thân evaluate.
  it('thân gọi evaluate kèm giftChoice khi đã chọn quà', () => {
    const t = { ...tab, promo: { selected: {}, coupons: [], cartSig: '', coreGiftChoice: { 'KM-QUA': ['Q2'] } } } as unknown as InvoiceTab
    expect(coreEvaluateBody(t, 'CN01', '2026-11-12', { time: '19:00', weekday: 5 })).toMatchObject({ orderType: 'retail', giftChoice: { 'KM-QUA': ['Q2'] } })
  })

  it('kết quả Core → dòng quà 0đ + tiền giảm; dòng đơn mang policyRef, đơn mang policyRefs của chương trình có dòng', () => {
    const { outcome, refs } = coreOutcome(res, (sku) => products.get(sku))
    expect(outcome.lineDiscounts).toEqual({ l2: 180_000 })
    expect(outcome.gifts.map((g) => [g.key, g.sku, g.qty, g.name])).toEqual([[coreGiftKey('CT-SUA330', 'QUA01'), 'QUA01', 2, 'Quà tặng']])
    const priced = priceTab(tab, outcome, (sku) => products.get(sku), refs)
    expect(priced.policyRefs).toEqual([{ key: 'CT-SUA330', version: 1, hash: 'h1' }, { key: 'CT-SUA900', version: 3, hash: 'h3' }])
    expect(priced.promoDiscount).toBe(180_000)
    expect(priced.totals.total).toBe(4 * 330_000 + 1_800_000 - 180_000 + 320_000)

    const draft = draftLines(priced)
    expect(draft.find((l) => l.lineId === 'l2')).toMatchObject({ promoDiscount: 180_000, policyRef: { key: 'CT-SUA900', version: 3, line: 'discount' } })
    expect(draft.find((l) => l.isGift)).toMatchObject({ sku: 'QUA01', unitQty: 2, clientUnitPrice: 0, policyRef: { key: 'CT-SUA330', version: 1, line: 'gift' } })
    // Dòng không theo chương trình / giảm tay: không có căn cứ, không có tiền giảm chương trình.
    expect(draft.find((l) => l.lineId === 'l1')).not.toHaveProperty('policyRef')
    expect(draft.find((l) => l.lineId === 'l3')).not.toHaveProperty('promoDiscount')
    // NT-BH-028: cửa hàng có kho quà (KKM) → chỉ dòng quà mang kho quà; không có thì như cũ.
    expect(draft.find((l) => l.isGift)).not.toHaveProperty('warehouseCode')
    const withWh = draftLines(priced, 'KHO01-KM')
    expect(withWh.find((l) => l.isGift)).toMatchObject({ warehouseCode: 'KHO01-KM' })
    expect(withWh.filter((l) => !l.isGift).every((l) => !('warehouseCode' in l))).toBe(true)
  })

  it('NT-BH-012: gửi khách + mã giảm giá; giờ / thứ theo máy (Chủ nhật = 7); dòng nhiều chương trình ghi chương trình giảm nhiều nhất', () => {
    const withCustomer = { ...tab, customer: { id: 'K1', name: 'A', phone: '0900000000', birthday: '1990-11-02', memberLevel: 'VANG' }, promo: { selected: {}, coupons: ['KM50K'] } } as unknown as InvoiceTab
    const b = coreEvaluateBody(withCustomer, 'CN01', '2026-11-12', { time: '09:05', weekday: 1 })
    expect(b.customer).toEqual({ birthday: '1990-11-02', memberLevel: 'VANG' })
    expect(b.coupons).toEqual(['KM50K'])
    expect(promoClock(new Date(2026, 10, 15, 8, 7)).weekday).toBe(7)
    expect(promoClock(new Date(2026, 10, 15, 8, 7)).time).toBe('08:07')
    const two = { ...res, discounts: [...res.discounts, { lineKey: 'l2', sku: 'SUA900', qty: 2, amount: 50_000, policyRef: { key: 'KM-TONG', version: 1, line: 'discount' as const } }] }
    const { outcome, refs } = coreOutcome(two, (sku) => products.get(sku))
    expect(outcome.lineDiscounts.l2).toBe(230_000)
    expect(refs.lines.l2).toEqual({ key: 'CT-SUA900', version: 3, line: 'discount' })
  })

  it('Core không trả gì (lỗi / hết hạn mức) → bán giá thường, không policyRefs', () => {
    const { outcome, refs } = coreOutcome({ ...res, applied: [], policyRefs: [], gifts: [], discounts: [] }, (sku) => products.get(sku))
    const priced = priceTab(tab, outcome, (sku) => products.get(sku), refs)
    expect(priced.policyRefs).toBeUndefined()
    expect(priced.promoDiscount).toBe(0)
  })
})
