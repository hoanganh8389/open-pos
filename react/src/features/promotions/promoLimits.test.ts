// [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5 / D6 / D8) — hạn mức số lượng quà / hàng được giảm trên máy bán (đóng góp).
import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { ApiError, apiUrl } from '@/api/client'
import { fetchPromoLimits } from '@/api/hooks'
import { classifyFailure, giftEntitlementsOf, isLoweredGift, missingReason } from '@/features/checkout/checkout'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { server } from '@/mocks/node'
import { draftLines, pricedTotals, type PricedLine, type PricedTab } from './pricing'
import { applyPromoLimits, isPromoLimitError, LIMIT_REASON, normalizeLimits, promoLimitErrorMessage, promoLimitNote, type PromoLimit } from './promoLimits'

const ref = (key: string, line: 'gift' | 'discount') => ({ key, version: 1, line })

function sale(lineId: string, qty: number, promoDiscount: number, key?: string, unitRatio = 1): PricedLine {
  return {
    lineId, productId: lineId, sku: `SKU-${lineId}`, name: `Hàng ${lineId}`, unitName: 'Hộp', unitRatio, unitPrice: 100_000, qty, taxRate: 8, sendTax: true,
    promoDiscount, ...(key ? { policyRef: ref(key, 'discount') } : {}),
  }
}

function gift(key: string, sku: string, qty: number, entitled = qty): PricedLine {
  return {
    lineId: `t1:core:${key}:${sku}`, productId: sku, sku, name: `Quà ${sku}`, unitName: 'Bình', unitRatio: 1, unitPrice: 0, qty, taxRate: 0, sendTax: true,
    promoDiscount: 0, policyRef: ref(key, 'gift'), gift: { key: `core:${key}:${sku}`, promotionId: 0, promoName: key, entitled },
  }
}

function tab(lines: PricedLine[], keys: string[]): PricedTab {
  return { lines, totals: pricedTotals(lines), promoDiscount: lines.reduce((t, l) => t + l.promoDiscount, 0), policyRefs: keys.map((key) => ({ key, version: 1, hash: `h-${key}` })) }
}

const lim = (policyKey: string, giftLeft: number | null, discLeft: number | null): PromoLimit => ({ policyKey, gift: { remaining: giftLeft }, discountQty: { remaining: discLeft } })

describe('kẹp quà theo hạn mức số lượng', () => {
  it('quà vượt phần còn lại → hạ về phần còn lại, câu "còn tặng N", lý do tự ghi "Hết hạn mức chương trình"', () => {
    const p = tab([sale('a', 2, 0), gift('KM-SUA', 'BINH', 3)], ['KM-SUA'])
    const r = applyPromoLimits(p, [lim('KM-SUA', 2, null)])
    const g = r.priced.lines.find((l) => l.gift)!
    expect(g.qty).toBe(2)
    expect(g.gift?.limitCut).toBe(true)
    expect(r.notes).toEqual(['Chương trình KM-SUA hết hạn mức, còn tặng 2'])
    expect(promoLimitNote(r.notes)).toBe('Chương trình KM-SUA hết hạn mức, còn tặng 2.')
    expect(giftEntitlementsOf(r.priced)).toEqual([{ policyKey: 'KM-SUA', sku: 'BINH', entitled: 3, given: 2, reason: LIMIT_REASON }])
    // Thu ngân không phải nhập lý do — máy tự ghi.
    expect(isLoweredGift(g)).toBe(false)
    expect(missingReason({ lines: [], manualGifts: [], giftReason: {} } as unknown as InvoiceTab, r.priced)).toBeNull()
    expect(r.priced.policyRefs?.map((x) => x.key)).toEqual(['KM-SUA'])
  })

  it('cộng dồn mọi dòng quà của cùng chương trình: còn 3, hai dòng 2 + 2 → 2 + 1', () => {
    const p = tab([gift('KM-SUA', 'BINH', 2), gift('KM-SUA', 'COC', 2)], ['KM-SUA'])
    const r = applyPromoLimits(p, [lim('KM-SUA', 3, null)])
    expect(r.priced.lines.map((l) => l.qty)).toEqual([2, 1])
    expect(r.priced.lines[0]!.gift?.limitCut).toBeUndefined()
    expect(r.priced.lines[1]!.gift?.limitCut).toBe(true)
    expect(r.notes).toEqual(['Chương trình KM-SUA hết hạn mức, còn tặng 3'])
  })

  it('quà còn 0, chương trình còn dòng giảm → dòng quà về 0 (không gửi), kèm lý do; chương trình vẫn áp', () => {
    const p = tab([sale('a', 1, 10_000, 'KM-AB'), gift('KM-AB', 'BINH', 1)], ['KM-AB'])
    const r = applyPromoLimits(p, [lim('KM-AB', 0, null)])
    const g = r.priced.lines.find((l) => l.gift)!
    expect(g.qty).toBe(0)
    expect(draftLines(r.priced).some((l) => l.isGift)).toBe(false)
    expect(giftEntitlementsOf(r.priced)).toEqual([{ policyKey: 'KM-AB', sku: 'BINH', entitled: 1, given: 0, reason: LIMIT_REASON }])
    expect(r.priced.policyRefs?.map((x) => x.key)).toEqual(['KM-AB'])
    expect(r.dropped).toEqual([])
  })

  it('chương trình chỉ có quà, còn 0 → không áp: bỏ dòng quà và bản chương trình', () => {
    const p = tab([sale('a', 2, 0), gift('KM-SUA', 'BINH', 2)], ['KM-SUA'])
    const r = applyPromoLimits(p, [lim('KM-SUA', 0, 5)])
    expect(r.priced.lines.some((l) => l.gift)).toBe(false)
    expect(r.priced.policyRefs).toBeUndefined()
    expect(r.dropped).toEqual(['KM-SUA'])
    expect(r.notes).toEqual(['Chương trình KM-SUA hết hạn mức, không áp cho đơn này'])
    expect(giftEntitlementsOf(r.priced)).toEqual([])
  })
})

describe('kẹp hàng được giảm theo hạn mức số lượng', () => {
  it('còn 3 đơn vị gốc, dòng 5 → promoQty 3, tiền giảm chia theo tỷ lệ (VND nguyên đồng)', () => {
    const p = tab([sale('a', 5, 50_001, 'KM-GIAM')], ['KM-GIAM'])
    const r = applyPromoLimits(p, [lim('KM-GIAM', null, 3)])
    const l = r.priced.lines[0]!
    expect(l.promoQty).toBe(3)
    expect(l.promoDiscount).toBe(30_001) // 50.001 × 3 / 5 = 30.000,6 → 30.001
    expect(Number.isInteger(l.promoDiscount)).toBe(true)
    expect(r.priced.promoDiscount).toBe(30_001)
    expect(r.priced.totals.total).toBe(pricedTotals(r.priced.lines).total)
    expect(draftLines(r.priced)[0]).toMatchObject({ promoQty: 3, promoDiscount: 30_001, policyRef: { key: 'KM-GIAM' } })
    expect(r.notes).toEqual(['Chương trình KM-GIAM hết hạn mức, còn giảm 3 sản phẩm (phần còn lại giá thường)'])
  })

  it('tính theo đơn vị gốc: dòng 2 thùng × 12, còn 18 → promoQty 18', () => {
    const p = tab([sale('a', 2, 24_000, 'KM-GIAM', 12)], ['KM-GIAM'])
    const l = applyPromoLimits(p, [lim('KM-GIAM', null, 18)]).priced.lines[0]!
    expect(l.promoQty).toBe(18)
    expect(l.promoDiscount).toBe(18_000)
  })

  it('cộng dồn các dòng: còn 4, dòng 3 + dòng 3 → dòng 1 giữ nguyên (không promoQty), dòng 2 promoQty 1', () => {
    const p = tab([sale('a', 3, 30_000, 'KM-GIAM'), sale('b', 3, 30_000, 'KM-GIAM')], ['KM-GIAM'])
    const [a, b] = applyPromoLimits(p, [lim('KM-GIAM', null, 4)]).priced.lines
    expect(a!.promoQty).toBeUndefined()
    expect(a!.promoDiscount).toBe(30_000)
    expect(b!.promoQty).toBe(1)
    expect(b!.promoDiscount).toBe(10_000)
    const draft = draftLines({ ...p, lines: [a!, b!] })
    expect('promoQty' in draft[0]!).toBe(false)
  })

  it('còn 0 → dòng không giảm, không mang chương trình; chương trình không còn dòng thì không áp', () => {
    const p = tab([{ ...sale('a', 2, 20_000, 'KM-GIAM'), lots: { promoLots: [{ lotNo: 'L1', expDate: null, qty: 2 }], lotPlan: [{ lotNo: 'L1', expDate: null, qty: 2 }] } }], ['KM-GIAM'])
    const r = applyPromoLimits(p, [lim('KM-GIAM', null, 0)])
    const l = r.priced.lines[0]!
    expect(l.promoDiscount).toBe(0)
    expect(l.policyRef).toBeUndefined()
    expect(l.lots).toBeUndefined()
    expect(l.promoQty).toBeUndefined()
    expect(draftLines(r.priced)[0]).not.toHaveProperty('policyRef')
    expect(r.priced.policyRefs).toBeUndefined()
    expect(r.priced.totals.total).toBe(200_000)
    expect(r.notes).toEqual(['Chương trình KM-GIAM hết hạn mức, không áp cho đơn này'])
  })

  it('giảm một phần theo lô: lô được giảm cắt theo phần còn lại', () => {
    const p = tab([{ ...sale('a', 3, 30_000, 'KM-GIAM'), lots: { promoLots: [{ lotNo: 'L1', expDate: null, qty: 2 }, { lotNo: 'L2', expDate: null, qty: 1 }], lotPlan: [{ lotNo: 'L1', expDate: null, qty: 3 }] } }], ['KM-GIAM'])
    const l = applyPromoLimits(p, [lim('KM-GIAM', null, 2)]).priced.lines[0]!
    expect(l.lots?.promoLots).toEqual([{ lotNo: 'L1', expDate: null, qty: 2 }])
  })
})

describe('không giới hạn / không liên quan', () => {
  it('null = không giới hạn; chương trình không có trong danh sách; danh sách rỗng → giữ nguyên', () => {
    const p = tab([sale('a', 5, 50_000, 'KM-GIAM'), gift('KM-SUA', 'BINH', 3)], ['KM-GIAM', 'KM-SUA'])
    expect(applyPromoLimits(p, [lim('KM-GIAM', null, null), lim('KM-SUA', null, null)]).priced).toBe(p)
    expect(applyPromoLimits(p, [lim('KM-KHAC', 0, 0)]).priced).toBe(p)
    expect(applyPromoLimits(p, []).priced).toBe(p)
    expect(applyPromoLimits(p, undefined).notes).toEqual([])
  })

  it('đọc phản hồi: bỏ dòng hỏng, số âm về 0, thiếu ô = không giới hạn', () => {
    expect(normalizeLimits([{ policyKey: 'A', gift: { remaining: -1 }, discountQty: {} }, { gift: { remaining: 1 } }, null])).toEqual([lim('A', 0, null)])
    expect(normalizeLimits(undefined)).toEqual([])
  })
})

describe('lỗi POS_PROMO_QUOTA hạn mức số lượng', () => {
  it('câu tiếng Việt theo loại hạn mức; lỗi hết lượt cũ giữ câu cũ', () => {
    expect(promoLimitErrorMessage('PROMO_QUOTA', { policyKey: 'KM-SUA', kind: 'gift', remaining: 2 })).toContain('Chương trình KM-SUA chỉ còn tặng 2 quà')
    expect(promoLimitErrorMessage('PROMO_QUOTA', [{ policyKey: 'KM-GIAM', kind: 'discountQty', remaining: 0 }])).toContain('Chương trình KM-GIAM đã hết hạn mức hàng được giảm')
    expect(promoLimitErrorMessage('PROMO_QUOTA', [{ key: 'KM-BAC', quota: 2, used: 2 }])).toBeNull()
    expect(promoLimitErrorMessage('OUT_OF_STOCK', { policyKey: 'A', kind: 'gift', remaining: 0 })).toBeNull()
    expect(isPromoLimitError('PROMO_QUOTA', { policyKey: 'A', kind: 'gift', remaining: 0 })).toBe(true)
    expect(isPromoLimitError('PROMO_QUOTA', [{ key: 'KM-BAC', quota: 2, used: 2 }])).toBe(false)
  })

  it('classifyFailure: mã PROMO_QUOTA (đã bỏ tiền tố POS_) với details hạn mức số lượng → câu hạn mức', () => {
    const f = classifyFailure(new ApiError(422, { code: 'PROMO_QUOTA', message: 'x', details: { policyKey: 'KM-SUA', kind: 'gift', remaining: 1 } }))
    expect(f).toMatchObject({ kind: 'rejected', code: 'PROMO_QUOTA' })
    expect(f.message).toContain('KM-SUA chỉ còn tặng 1 quà')
    expect(f.message).toContain('tải lại hạn mức')
    const old = classifyFailure(new ApiError(400, { code: 'PROMO_QUOTA', message: 'x', details: [{ key: 'KM-BAC', quota: 2, used: 2 }] }))
    expect(old.message).toContain('đã hết lượt ở cửa hàng')
  })
})

describe('tải hạn mức GET /pos/promo/limits', () => {
  beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
  afterAll(() => server.close())
  beforeEach(() => localStorage.clear())
  afterEach(() => server.resetHandlers())

  it('máy chủ cũ (404) → không hạn mức', async () => {
    server.use(http.get(apiUrl('/pos/promo/limits'), () => HttpResponse.json({ ok: false, error: { code: 'NOT_FOUND', message: 'Không có' } }, { status: 404 })))
    expect(await fetchPromoLimits('CN01')).toEqual([])
  })

  it('tải được thì lưu; mất mạng → dùng số lưu gần nhất (D8); chưa lưu thì báo lỗi', async () => {
    server.use(http.get(apiUrl('/pos/promo/limits'), () => HttpResponse.json({ ok: true, data: { items: [lim('KM-SUA', 2, null)] } })))
    expect(await fetchPromoLimits('CN01')).toEqual([lim('KM-SUA', 2, null)])
    server.use(http.get(apiUrl('/pos/promo/limits'), () => HttpResponse.error()))
    expect(await fetchPromoLimits('CN01')).toEqual([lim('KM-SUA', 2, null)])
    await expect(fetchPromoLimits('CN02')).rejects.toBeTruthy()
  })
})
