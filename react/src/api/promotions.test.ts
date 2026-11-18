import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, computePromotions, uuidv7 } from '@tgs/pos-core'
import { buildPromoLookups, promoId, promoNow } from '@/features/promotions/promoLookups'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { submitOrder } from './orders'
import type { Bootstrap, OrderDraft, PromotionCatalog } from './types'

// Fake API tính lại khuyến mãi khi tạo đơn bằng CÙNG code với máy bán (D14).

let boot: Bootstrap
let catalog: PromotionCatalog

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
  catalog = await api.get<PromotionCatalog>('/pos/promotions')
})

const BIOMIL = '100021001' // 325.000đ / lon — chương trình quà 103
const BLEVIT = '100033020' // 122.000đ / hộp — chương trình đổi giá 101 (còn 110.000 từ 2 hộp)

/** Máy bán: tính khuyến mãi, tick các dòng `pick`, dựng đơn như checkout.ts. */
function draftWith(qty: number, pick: (rowKeys: string[], promoIds: number[]) => string[], tamperGift = false, sku = BIOMIL, coupons: string[] = []): OrderDraft {
  const p = db.productsBySku.get(sku)!
  const lineId = uuidv7()
  const lines = [{ key: lineId, productId: promoId(sku), sku, name: p.name, unitName: p.unitName, unitRatio: 1, unitPrice: p.price, qty }]
  const base = { policies: catalog.policies, lookups: buildPromoLookups(db.products, catalog, (s) => db.stock.get(s)), now: promoNow(), storeId: 2, lines, coupons }
  const first = computePromotions({ ...base, autoSelect: false })
  const keys = pick(
    first.rows.map((r) => r.rowKey),
    first.rows.map((r) => r.promoId),
  )
  const out = computePromotions({ ...base, selected: Object.fromEntries(keys.map((k) => [k, true as const])), autoSelect: false })
  const promo = out.lineDiscounts[lineId] ?? 0
  const gifts = out.gifts.filter((g) => g.qty > 0)
  const total = cartTotals([{ sku, unitPrice: p.price, qty, taxRate: p.taxRate, ...(promo ? { manualDiscount: { kind: 'amount' as const, value: promo } } : {}) }]).total
  return {
    id: uuidv7(),
    reservedCode: boot.reservedCodes.sale[0],
    businessDate: '2026-11-02',
    shiftId: boot.openShift!.id,
    exportReasonCode: 'XBA',
    customer: { retail: true },
    lines: [
      { lineId, productId: p.id, sku, unitName: p.unitName, unitQty: qty, clientUnitPrice: p.price },
      ...gifts.map((g) => ({
        lineId: uuidv7(),
        productId: g.sku,
        sku: g.sku,
        unitName: db.productsBySku.get(g.sku)!.unitName,
        unitQty: g.qty,
        clientUnitPrice: 0,
        isGift: true,
        giftKey: tamperGift ? 'khoa-sai' : g.key,
        promotionId: g.promoId,
      })),
    ],
    promotionSelections: [...keys.map((rowKey) => ({ kind: 'row' as const, rowKey })), ...coupons.map((code) => ({ kind: 'coupon' as const, code }))],
    payment: { mode: 'cash', cashGiven: total },
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
  }
}

describe('khuyến mãi khi tạo đơn (fake)', () => {
  it('chương trình đổi giá: dòng nhận tiền giảm, tổng khớp máy', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 101), false, BLEVIT)
    const { order } = await submitOrder(draft, uuidv7())
    expect(order.lines[0]).toMatchObject({ promoDiscount: 24000 }) // (122.000 − 110.000) × 2
    expect(order.total).toBe(244000 - 24000)
  })

  it('quà: dòng quà giá 0 được nhận, trừ tồn quà', async () => {
    const before = db.stock.get('100045001Z')!
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 103))
    const { order } = await submitOrder(draft, uuidv7())
    // Quà mã không gửi thuế (Nội bộ) nằm ở bill Z
    const gift = order.zBill!.lines.find((l) => l.isGift)!
    expect(gift).toMatchObject({ sku: '100045001Z', unitQty: 1, unitPrice: 0, amount: 0, promotionId: 103 })
    expect(db.stock.get('100045001Z')).toBe(before - 1)
  })

  it('quà khai sai suất → PRICE_CHANGED (khuyến mãi lệch máy)', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 103), true)
    await expect(submitOrder(draft, uuidv7())).rejects.toMatchObject({ code: 'PRICE_CHANGED' } satisfies Partial<ApiError>)
  })

  it('#20: dòng ghi tiền giảm theo từng chương trình, đơn lưu chương trình đã áp + nguồn bán mặc định', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 101), false, BLEVIT, ['TGS1LUOT'])
    const { order } = await submitOrder(draft, uuidv7())
    const line = order.lines[0]!
    expect(line.promotions.reduce((t, x) => t + x.amount, 0)).toBe(line.promoDiscount)
    expect(line.promotions.map((x) => x.promotionId).sort()).toEqual([101, 111])
    expect(order.promotions.map((x) => [x.promotionId, x.discount, x.viaCoupon])).toEqual(
      expect.arrayContaining([
        [101, 24000, false],
        [111, 10000, true],
      ]),
    )
    expect(order.saleSource).toBe(boot.saleSources[0]!.code)
  })

  it('quà: đơn ghi số quà của chương trình', async () => {
    const { order } = await submitOrder(draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 103)), uuidv7())
    expect(order.promotions).toEqual([expect.objectContaining({ promotionId: 103, discount: 0, giftQty: 1 })])
  })

  it('mã giới hạn lượt: server ghi lượt khi lưu đơn; quầy khác áp lượt cuối đã hết → chặn, nói rõ lý do', async () => {
    // Hai quầy cùng dựng đơn khi mã còn lượt (máy đều thấy áp được)
    const a = draftWith(1, () => [], false, BLEVIT, ['TGS1LUOT'])
    const b = draftWith(1, () => [], false, BLEVIT, ['TGS1LUOT'])
    await submitOrder(a, uuidv7())
    expect(db.promoUsage.get(111)?.total).toBe(1)
    await expect(submitOrder(b, uuidv7())).rejects.toMatchObject({ code: 'VALIDATION_ERROR', message: 'TGS1LUOT: Mã giảm giá đã hết lượt sử dụng' })
    // Danh sách chương trình tải lại thấy lượt đã dùng → máy báo hết lượt ngay lúc áp mã
    const fresh = await api.get<PromotionCatalog>('/pos/promotions')
    expect(fresh.policies.find((x) => x.id === 111)?.meta.total_used).toBe(1)
  })

  it('nguồn bán: lưu đúng mã đã chọn; mã lạ → chặn', async () => {
    const draft = { ...draftWith(1, () => [], false, BLEVIT), saleSource: boot.saleSources[3]!.code }
    expect((await submitOrder(draft, uuidv7())).order.saleSource).toBe(boot.saleSources[3]!.code)
    await expect(submitOrder({ ...draftWith(1, () => [], false, BLEVIT), saleSource: 'khong-co' }, uuidv7())).rejects.toMatchObject({ code: 'SALE_SOURCE' })
  })

  it('kênh bán (NT-BH-031): bootstrap trả 14 kênh của danh mục (mã + tên + loại); đơn lưu mã + tên kênh; máy cũ gửi tên vẫn nhận; mã lạ → POS_SALE_SOURCE', async () => {
    expect(boot.saleSources).toHaveLength(14)
    expect(boot.saleSources[0]).toEqual({ code: 'GAN_SHOP', name: 'Gần shop', kind: 'offline' })
    expect(boot.saleSources.map((s) => s.code)).toContain('TMDT_SHOPEE')
    const byName = await submitOrder({ ...draftWith(1, () => [], false, BLEVIT), saleSource: 'Zalo' }, uuidv7())
    expect(byName.order).toMatchObject({ saleSource: 'ZALO', saleSourceName: 'Zalo' })
    const none = await submitOrder(draftWith(1, () => [], false, BLEVIT), uuidv7())
    expect(none.order).toMatchObject({ saleSource: 'GAN_SHOP', saleSourceName: 'Gần shop' })
    await expect(submitOrder({ ...draftWith(1, () => [], false, BLEVIT), saleSource: 'KENH_LA' }, uuidv7())).rejects.toMatchObject({
      // Mã nghiệp vụ POS_SALE_SOURCE của kế toán → mã hợp đồng máy bán SALE_SOURCE (client bỏ tiền tố POS_).
      code: 'SALE_SOURCE', details: { field: 'saleSource' },
    })
  })
})

describe('tham chiếu chính sách theo đơn (PHASE-031)', () => {
  it('máy gửi đúng bản → đơn mang policyRefs (khoá, bản, băm), dòng quà mang policyRef, không cảnh báo', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 103))
    const p103 = catalog.policies.find((p) => p.id === 103)!
    draft.policyRefs = [{ key: p103.policyKey!, version: p103.policyVersion!, hash: p103.contentHash! }]
    const { order } = await submitOrder(draft, uuidv7())
    expect(order.policyRefs).toEqual([{ key: p103.policyKey, version: 1, hash: p103.contentHash }])
    expect(order.promotions[0]).toMatchObject({ policyKey: p103.policyKey, policyVersion: 1, contentHash: p103.contentHash })
    const gift = [...order.lines, ...(order.zBill?.lines ?? [])].find((l) => l.isGift)!
    expect(gift.policyRef).toEqual({ key: p103.policyKey, version: 1, line: 'gift' })
    expect(order.policyFindings).toBeUndefined()
  })

  it('dòng giảm giá mang policyRef "discount" của chương trình giảm', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 101), false, BLEVIT)
    const { order } = await submitOrder(draft, uuidv7())
    expect(order.lines[0]!.policyRef).toMatchObject({ version: 1, line: 'discount' })
  })

  it('máy bán bằng bản cũ (đã phát hành bản mới) → vẫn nhận đơn, POL-STALE-001', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 103))
    const p103 = catalog.policies.find((p) => p.id === 103)!
    draft.policyRefs = [{ key: p103.policyKey!, version: 1, hash: p103.contentHash! }]
    db.promoVersions.set(103, 2)
    const { order } = await submitOrder(draft, uuidv7())
    expect(order.status).toBe('completed')
    expect(order.policyRefs![0]!.version).toBe(2)
    expect(order.policyFindings?.map((f) => f.code)).toEqual(['POL-STALE-001'])
  })

  it('nguồn cũ không gửi tham chiếu → nhận như cũ, POL-REF-000', async () => {
    const draft = draftWith(2, (keys, ids) => keys.filter((_, i) => ids[i] === 103))
    const { order } = await submitOrder(draft, uuidv7())
    expect(order.policyFindings?.map((f) => f.code)).toEqual(['POL-REF-000'])
  })
})
