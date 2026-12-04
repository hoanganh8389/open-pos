// [2026-12-04 01:35 PM Võ Hoàng] NGHIEM-THU — NT-BH-087: quà tay / giảm tay / hạ quà bắt lý do — giỏ, dựng đơn, kiểm trước thanh toán (đóng góp)
import { describe, expect, it } from 'vitest'
import { requiredGiftReturns } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import {
  activeTab,
  addManualGift,
  addProduct,
  cleanReason,
  initialCart,
  removeManualGift,
  setDiscount,
  setGiftQty,
  setManualGiftQty,
  startExchange,
  upgradeLine,
  type CartProduct,
  type InvoiceTab,
} from './cartLogic'
import { buildDraft, classifyFailure, giftEntitlementsOf, missingReason, precheck } from '@/features/checkout/checkout'
import { draftLines, priceTab, selectionsOf, type PricedTab } from '@/features/promotions/pricing'
import { buildLocalOrder } from '@/features/fallback/localOrder'

const NOW = Date.UTC(2026, 11, 4, 6, 0, 0)
const sua: CartProduct = { id: '237', sku: 'SUA500', name: 'Hộp sữa 500', unitName: 'Hộp', price: 500_000, taxRate: 8, units: [{ unit: 'Hộp', ratio: 1, price: 500_000, isDefault: true }] }
const binh: CartProduct = { id: '900', sku: 'BINH01', name: 'Bình giữ nhiệt', unitName: 'Cái', price: 120_000, taxRate: 10, sendTax: false, units: [{ unit: 'Cái', ratio: 1, price: 120_000, isDefault: true }] }
const ctx = { shiftId: 'ca-1', promotionsVersion: 'v1', minTotal: 0, businessDate: '2026-12-04', giftWarehouse: 'KKM01' }
const noProduct = () => undefined

function cartWithSua() {
  const s = addProduct(initialCart(NOW), sua, NOW)
  return { s, lineId: activeTab(s).lines[0]!.lineId }
}

describe('giảm tay bắt lý do (C5 / C7)', () => {
  it('lý do 1–200 ký tự sau khi bỏ khoảng trắng', () => {
    expect(cleanReason('  khách VIP ')).toBe('khách VIP')
    expect(cleanReason('   ')).toBeNull()
    expect(cleanReason('x'.repeat(201))).toBeNull()
    expect(cleanReason('x'.repeat(200))).toHaveLength(200)
  })

  it('có lý do thì giảm được và mang lý do; thiếu lý do / giá trị sai thì không đổi', () => {
    const { s, lineId } = cartWithSua()
    expect(setDiscount(s, lineId, { kind: 'amount', value: 50_000 }, NOW)).toBe(s)
    expect(setDiscount(s, lineId, { kind: 'amount', value: 50_000 }, NOW, '  ')).toBe(s)
    expect(setDiscount(s, lineId, { kind: 'percent', value: 120 }, NOW, 'VIP')).toBe(s)
    expect(setDiscount(s, lineId, { kind: 'amount', value: 600_000 }, NOW, 'VIP')).toBe(s)
    const d = setDiscount(s, lineId, { kind: 'amount', value: 50_000 }, NOW, ' khách VIP ')
    expect(activeTab(d).lines[0]).toMatchObject({ manualDiscount: { kind: 'amount', value: 50_000 }, manualReason: 'khách VIP' })
    // Bỏ giảm thì bỏ cả lý do.
    const cleared = activeTab(setDiscount(d, lineId, undefined, NOW)).lines[0]!
    expect(cleared.manualDiscount).toBeUndefined()
    expect(cleared.manualReason).toBeUndefined()
  })

  it('nạp lại giỏ từ IndexedDB: giữ giảm tay + lý do; giảm tay không lý do (bản cũ) thì bỏ', () => {
    const { s, lineId } = cartWithSua()
    const line = activeTab(setDiscount(s, lineId, { kind: 'percent', value: 10 }, NOW, 'khách VIP')).lines[0]!
    expect(upgradeLine(line)).toMatchObject({ manualDiscount: { kind: 'percent', value: 10 }, manualReason: 'khách VIP' })
    const old = { ...line }
    delete old.manualReason
    expect(upgradeLine(old).manualDiscount).toBeUndefined()
  })

  it('dòng giảm tay không áp khuyến mại, không cộng dồn với hàng quét thêm; đơn gửi manualDiscount + manualReason, doanh thu sau giảm', () => {
    const { s, lineId } = cartWithSua()
    const d = setDiscount(s, lineId, { kind: 'amount', value: 50_000 }, NOW, 'khách VIP')
    const more = addProduct(d, sua, NOW)
    expect(activeTab(more).lines).toHaveLength(2)
    const tab = activeTab(d)
    const priced = priceTab(tab, { gifts: [], lineDiscounts: { [lineId]: 9_999 } } as never, noProduct)
    expect(priced.lines[0]).toMatchObject({ promoDiscount: 0, manualReason: 'khách VIP' })
    expect(priced.totals.total).toBe(450_000)
    expect(draftLines(priced)[0]).toMatchObject({ manualDiscount: { kind: 'amount', value: 50_000 }, manualReason: 'khách VIP', clientUnitPrice: 500_000 })
    // Đường không có bảng tính (không khuyến mại) cũng gửi lý do.
    expect(buildDraft(tab, ctx, { mode: 'cash', cashGiven: 450_000 }).lines[0]).toMatchObject({ manualReason: 'khách VIP' })
  })
})

describe('quà ngoài CTKM (C1 / C5 / C8 / C9)', () => {
  it('thêm bắt lý do; không thêm trên hoá đơn đổi hàng; sửa SL, xoá được', () => {
    const { s } = cartWithSua()
    const tabId = activeTab(s).id
    expect(addManualGift(s, tabId, binh, undefined, 1, '', NOW)).toBe(s)
    expect(addManualGift(s, tabId, binh, undefined, 0, 'khai trương', NOW)).toBe(s)
    const g = addManualGift(s, tabId, binh, undefined, 1, 'khai trương', NOW)
    const gift = activeTab(g).manualGifts![0]!
    expect(gift).toMatchObject({ unit: 'Cái', ratio: 1, listPrice: 120_000, qty: 1, reason: 'khai trương' })
    // Không lẫn vào hàng bán: dòng bán giữ nguyên, quét thêm bình (bán) là dòng bán riêng.
    expect(activeTab(g).lines).toHaveLength(1)
    expect(activeTab(addProduct(g, binh, NOW)).lines).toHaveLength(2)
    expect(activeTab(addProduct(g, binh, NOW)).manualGifts).toHaveLength(1)
    const q = setManualGiftQty(g, tabId, gift.lineId, 3, NOW)
    expect(activeTab(q).manualGifts![0]!.qty).toBe(3)
    expect(setManualGiftQty(g, tabId, gift.lineId, 0, NOW)).toBe(g)
    expect(activeTab(removeManualGift(q, tabId, gift.lineId, NOW)).manualGifts).toBeUndefined()
    const ex = startExchange(s, { returnDraft: {} as never, credit: 0, orderCode: 'X' }, NOW)
    expect(addManualGift(ex, activeTab(ex).id, binh, undefined, 1, 'khai trương', NOW)).toBe(ex)
  })

  it('dòng đơn đúng khuôn: isGift, giftKey tay:<lineId>, không policyRef / promotionId, manualReason, giá niêm yết, kho quà; tiền quà 0', () => {
    const { s } = cartWithSua()
    const g = addManualGift(s, activeTab(s).id, binh, undefined, 2, 'khai trương', NOW)
    const tab = activeTab(g)
    const gl = tab.manualGifts![0]!
    const priced = priceTab(tab, null, noProduct)
    expect(priced.totals.total).toBe(500_000)
    const line = draftLines(priced, 'KKM01').find((l) => l.sku === 'BINH01')!
    expect(line).toEqual({
      lineId: gl.lineId, productId: '900', sku: 'BINH01', unitName: 'Cái', unitQty: 2, clientUnitPrice: 120_000,
      manualReason: 'khai trương', isGift: true, giftKey: `tay:${gl.lineId}`, warehouseCode: 'KKM01',
    })
    // Không lên giftEntitlements (không chương trình).
    expect(giftEntitlementsOf(priced)).toEqual([])
    const d = buildDraft(tab, ctx, { mode: 'cash', cashGiven: 500_000 }, priced)
    expect(d.clientTotal).toBe(500_000)
    // Bán dự phòng: dòng quà tay 0đ.
    const local = buildLocalOrder(d, priced, new Date(NOW))
    const all = [...local.lines, ...(local.zBill?.lines ?? [])]
    expect(all.find((l) => l.sku === 'BINH01')).toMatchObject({ isGift: true, unitPrice: 0, clientUnitPrice: 0, amount: 0, taxAmount: 0, giftKey: `tay:${gl.lineId}` })
    expect(local.total).toBe(500_000)
  })
})

/** Hoá đơn Core có 1 suất quà 3 bình (chương trình CT-TANG). */
function coreTab(giftQty?: number, reason?: string | null): { tab: InvoiceTab; priced: PricedTab } {
  const { s } = cartWithSua()
  const id = activeTab(s).id
  const key = 'core:CT-TANG:BINH01'
  const t = giftQty === undefined ? s : setGiftQty(s, id, key, giftQty, NOW, reason)
  const tab = activeTab(t)
  const outcome = { gifts: [{ key, promoId: 0, promoName: 'Tặng bình', productId: 0, sku: 'BINH01', name: 'Bình', unitName: 'Cái', unitRatio: 1, qty: 3, entitled: 3, scope: 'line' }], lineDiscounts: {} }
  const core = { lines: {}, gifts: { [key]: { key: 'CT-TANG', version: 2, line: 'gift' as const } }, policyRefs: [{ key: 'CT-TANG', version: 2, hash: 'h' }] }
  return { tab, priced: priceTab(tab, outcome as never, noProduct, core) }
}

describe('hạ quà chương trình bắt lý do (C6)', () => {
  it('hạ 3 → 1 có lý do: dòng quà 1, giftEntitlements mang lý do; số hạ quà Core không gửi trong promotionSelections', () => {
    const { tab, priced } = coreTab(1, 'quầy hết hàng lành')
    expect(priced.lines.find((l) => l.gift)!.qty).toBe(1)
    expect(giftEntitlementsOf(priced, tab.giftReason)).toEqual([{ policyKey: 'CT-TANG', sku: 'BINH01', entitled: 3, given: 1, reason: 'quầy hết hàng lành' }])
    expect(buildDraft(tab, ctx, { mode: 'credit' }, priced).giftEntitlements).toEqual([{ policyKey: 'CT-TANG', sku: 'BINH01', entitled: 3, given: 1, reason: 'quầy hết hàng lành' }])
    expect(selectionsOf(tab)).toEqual([])
    expect(missingReason(tab, priced)).toBeNull()
  })

  it('hạ mà chưa có lý do → chặn thanh toán; đủ mức thì không cần lý do, không gửi reason', () => {
    const { tab, priced } = coreTab(0)
    expect(priced.lines.find((l) => l.gift)!.qty).toBe(0)
    expect(precheck(tab, ctx, priced)).toMatch(/hạ quà chương trình mà chưa nhập lý do/)
    const full = coreTab()
    expect(precheck(full.tab, ctx, full.priced)).toBeNull()
    expect(giftEntitlementsOf(full.priced)).toEqual([{ policyKey: 'CT-TANG', sku: 'BINH01', entitled: 3, given: 3 }])
  })

  it('nâng lại đủ mức (reason null) thì bỏ lý do đã lưu', () => {
    const { s } = cartWithSua()
    const id = activeTab(s).id
    const lowered = setGiftQty(s, id, 'k', 1, NOW, 'thiếu hàng')
    expect(activeTab(lowered).giftReason).toEqual({ k: 'thiếu hàng' })
    const back = setGiftQty(lowered, id, 'k', 3, NOW, null)
    expect(activeTab(back).giftReason).toBeUndefined()
    // Không truyền lý do = giữ lý do cũ (máy tự kẹp mức).
    expect(activeTab(setGiftQty(lowered, id, 'k', 2, NOW)).giftReason).toEqual({ k: 'thiếu hàng' })
  })

  it('tồn quà tự cắt (không phải thu ngân hạ) → không chặn, máy tự ghi lý do', () => {
    const { tab } = coreTab()
    const priced: PricedTab = {
      lines: [{ lineId: 'g', productId: '900', sku: 'BINH01', name: 'Bình', unitName: 'Cái', unitRatio: 1, unitPrice: 0, qty: 1, taxRate: 0, sendTax: false, promoDiscount: 0, policyRef: { key: 'CT-TANG', version: 2, line: 'gift' }, gift: { key: 'core:CT-TANG:BINH01', promotionId: 0, promoName: 'x', entitled: 3, cut: 'stock' } }],
      totals: { subtotal: 0, tax: 0, total: 0, untaxedSkus: [] },
      promoDiscount: 0,
    }
    expect(missingReason(tab, priced)).toBeNull()
    expect(giftEntitlementsOf(priced)[0]).toMatchObject({ given: 1, entitled: 3, reason: 'Tồn quà không đủ' })
  })
})

describe('kiểm trước thanh toán + lỗi máy chủ', () => {
  it('dòng giảm tay / quà tay thiếu lý do (dữ liệu lỗi) → chặn', () => {
    const { s, lineId } = cartWithSua()
    const tab = activeTab(s)
    const bad: InvoiceTab = { ...tab, lines: [{ ...tab.lines[0]!, lineId, manualDiscount: { kind: 'amount', value: 1000 } }] }
    expect(precheck(bad, ctx)).toMatch(/giảm tay chưa có lý do/)
    const g = activeTab(addManualGift(s, tab.id, binh, undefined, 1, 'ok', NOW))
    expect(missingReason({ ...g, manualGifts: [{ ...g.manualGifts![0]!, reason: ' ' }] })).toMatch(/Quà ngoài CTKM chưa có lý do/)
  })

  it('POS_MANUAL_DISCOUNT / thiếu lý do → câu tiếng Việt', () => {
    const noRight = classifyFailure(new ApiError(422, { code: 'MANUAL_DISCOUNT', message: 'manual discount not allowed' }))
    expect(noRight).toMatchObject({ kind: 'rejected', code: 'MANUAL_DISCOUNT' })
    expect(noRight.message).toMatch(/chưa được kế toán chọn tặng quà \/ giảm ngoài chương trình/)
    const noReason = classifyFailure(new ApiError(422, { code: 'VALIDATION_ERROR', message: 'invalid', details: { field: 'lines[0].manualReason' } }))
    expect(noReason.message).toMatch(/thiếu lý do/)
  })
})

describe('trả hàng: quà tay trả kèm khi trả hết hàng mua (C11)', () => {
  const lines = [
    { lineId: 'a', sku: 'SUA500', isGift: false, soldQty: 2, returnedQty: 0 },
    { lineId: 'm', sku: 'BINH01', isGift: true, giftKey: 'tay:m', soldQty: 1, returnedQty: 0 },
  ]
  it('trả 1/2 hộp sữa: giữ quà tay; trả hết: phải trả kèm quà tay', () => {
    expect(requiredGiftReturns(lines, new Map([['a', 1]]), () => null).size).toBe(0)
    expect([...requiredGiftReturns(lines, new Map([['a', 2]]), () => null)]).toEqual([['m', 1]])
    // Lần trước đã trả 1 hộp, lần này trả nốt → trả quà tay.
    const prev = [{ ...lines[0]!, returnedQty: 1 }, lines[1]!]
    expect(requiredGiftReturns(prev, new Map([['a', 1]]), () => null).get('m')).toBe(1)
  })
})
