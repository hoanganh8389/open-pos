import { describe, expect, it } from 'vitest'
import { ApiError } from '@/api/client'
import { addProduct, activeTab, initialCart, setCustomer, setDiscount, setShip, shipCollectAmount, type CartProduct } from '@/features/cart/cartLogic'
import { buildDraft, classifyFailure, giftEntitlementsOf, localBusinessDate, precheck, quickCashAmounts } from './checkout'
import type { PricedTab } from '@/features/promotions/pricing'

const NOW = Date.UTC(2026, 9, 31, 2, 0, 0)
const biomil: CartProduct = { id: '237', sku: '100021001', name: 'Biomil Plus 1 400g', unitName: 'Lon', price: 325000, taxRate: 8, units: [{ unit: 'Lon', ratio: 1, price: 325000, isDefault: true }] }
const ctx = { shiftId: 'ca-1', reservedCode: '26001BT10000', promotionsVersion: 'v1', minTotal: 1000, businessDate: '2026-10-31' }

describe('kiểm trước khi thanh toán', () => {
  it('giỏ trống, mã chưa khai thuế, dưới mức tối thiểu', () => {
    expect(precheck(activeTab(initialCart(NOW)), ctx)).toBe('Giỏ hàng trống.')
    const untaxed = addProduct(initialCart(NOW), { ...biomil, taxRate: null }, NOW)
    expect(precheck(activeTab(untaxed), ctx)).toMatch(/chưa khai thuế/)
    const cheap = addProduct(initialCart(NOW), { ...biomil, price: 500, units: [{ unit: 'Lon', ratio: 1, price: 500, isDefault: true }] }, NOW)
    expect(precheck(activeTab(cheap), ctx)).toBe('Tổng đơn phải từ 1.000đ.')
    expect(precheck(activeTab(addProduct(initialCart(NOW), biomil, NOW)), ctx)).toBeNull()
  })
})

describe('dựng đơn gửi server', () => {
  it('id đơn = id tab, giá niêm yết từng dòng, tổng gồm thuế; không có giảm tay (NT-BH-022)', () => {
    let s = addProduct(initialCart(NOW), biomil, NOW, 2)
    s = setDiscount(s, activeTab(s).lines[0]!.lineId, { kind: 'amount', value: 2000 }, NOW)
    const tab = activeTab(s)
    const d = buildDraft(tab, ctx, { mode: 'cash', cashGiven: 700000 })
    expect(d.id).toBe(tab.id)
    expect(d.reservedCode).toBe('26001BT10000')
    expect(d.lines[0]).toMatchObject({ sku: '100021001', unitQty: 2, clientUnitPrice: 325000 })
    expect(d.lines[0]!.manualDiscount).toBeUndefined()
    expect(d.clientTotal).toBe(650000)
  })

  it('không có số phiếu giữ trước thì không gửi trường reservedCode', () => {
    const tab = activeTab(addProduct(initialCart(NOW), biomil, NOW))
    expect('reservedCode' in buildDraft(tab, { ...ctx, reservedCode: undefined }, { mode: 'credit' })).toBe(false)
  })

  it('khách: lẻ / khách đã có (partnerId) / khách mới (SĐT + tên)', () => {
    const base = addProduct(initialCart(NOW), biomil, NOW)
    const pay = { mode: 'credit' } as const
    expect(buildDraft(activeTab(base), ctx, pay).customer).toEqual({ retail: true })
    const old = setCustomer(base, { id: 'kh-0001', name: 'A', phone: '0909000001' }, NOW)
    expect(buildDraft(activeTab(old), ctx, pay).customer).toEqual({ partnerId: 'kh-0001' })
    const fresh = setCustomer(base, { name: 'Khách mới', phone: '0909000009' }, NOW)
    expect(buildDraft(activeTab(fresh), ctx, pay).customer).toEqual({ phone: '0909000009', name: 'Khách mới' })
  })

  it('kênh bán (NT-BH-031): chưa chọn → gửi kênh đầu của bootstrap; đã chọn → gửi mã đã chọn', () => {
    const tab = activeTab(addProduct(initialCart(NOW), biomil, NOW))
    const pay = { mode: 'credit' } as const
    expect(buildDraft(tab, { ...ctx, saleSource: 'ZALO' }, pay).saleSource).toBe('ZALO')
    expect(buildDraft({ ...tab, saleSource: 'TMDT_SHOPEE' }, { ...ctx, saleSource: 'ZALO' }, pay).saleSource).toBe('TMDT_SHOPEE')
    expect('saleSource' in buildDraft(tab, ctx, pay)).toBe(false)
  })

  it('ngày bán theo giờ máy', () => {
    expect(localBusinessDate(new Date(2026, 9, 31, 23, 30))).toBe('2026-10-31')
  })
})

describe('mệnh giá gợi ý', () => {
  it('đúng số tiền rồi làm tròn lên, không trùng', () => {
    expect(quickCashAmounts(648000)).toEqual([648000, 650000, 700000, 800000, 1000000])
    expect(quickCashAmounts(500000)).toEqual([500000, 600000])
  })
})

describe('phân loại lỗi', () => {
  it('lỗi nghiệp vụ → rejected, ghi rõ mã còn bao nhiêu', () => {
    const err = new ApiError(409, { code: 'OUT_OF_STOCK', message: 'x', details: [{ sku: '100021001', available: 1 }] })
    const f = classifyFailure(err, () => 'Biomil')
    expect(f.kind).toBe('rejected')
    expect(f.message).toMatch(/Biomil còn 1/)
  })

  it('kế toán chặn bán quá tồn (POS_STOCK_SHORT → STOCK_SHORT) → rejected, nêu tên hàng, cần / tồn', () => {
    const err = new ApiError(422, { code: 'STOCK_SHORT', message: 'x', details: [{ sku: '11005100103', need: 7, have: 5 }] })
    const f = classifyFailure(err, () => 'Sữa hộp 110ml')
    expect(f.kind).toBe('rejected')
    expect(f.message).toBe('Không đủ tồn: Sữa hộp 110ml cần 7, tồn 5. Giảm số lượng hoặc bỏ dòng rồi thanh toán lại.')
  })

  it('lỗi mạng / server / đang xử lý → uncertain', () => {
    expect(classifyFailure(new ApiError(0, { code: 'NETWORK_ERROR', message: '' })).kind).toBe('uncertain')
    expect(classifyFailure(new ApiError(503, { code: 'SOURCE_A_UNAVAILABLE', message: '' })).kind).toBe('uncertain')
    expect(classifyFailure(new ApiError(409, { code: 'IN_PROGRESS', message: '' })).kind).toBe('uncertain')
    expect(classifyFailure(new Error('?')).kind).toBe('uncertain')
  })
})

// [2026-12-04 Võ Hoàng] NT-BH-085 K7 (đóng góp)
describe('giftEntitlementsOf — quà chương trình cho và thực tặng', () => {
  const line = (sku: string, qty: number, entitled: number, key = 'KM-A', giftKey = 'g1') => ({
    lineId: `${giftKey}-${sku}`, productId: sku, sku, name: sku, unitName: 'Hộp', unitPrice: 0, qty, taxRate: 0, sendTax: true, promoDiscount: 0,
    policyRef: { key, version: 1 }, gift: { key: giftKey, promotionId: 1, promoName: key, entitled },
  })
  it('CT cho 10, thu ngân hạ còn 8; hạ về 0 vẫn gửi; quà đổi điểm bỏ; gộp theo chương trình × mã', () => {
    const priced = { lines: [
      line('QUA1', 8, 10), line('QUA2', 0, 2, 'KM-A', 'g2'), line('QUA1', 1, 1, 'KM-A', 'g3'),
      { ...line('DIEM', 1, 1, 'KM-A', 'lp:R1') },
      { lineId: 'x', productId: 'S', sku: 'S', name: 'S', unitName: 'Hộp', unitPrice: 1000, qty: 1, taxRate: 0, sendTax: true, promoDiscount: 0 },
    ], totals: { total: 0 }, promoDiscount: 0 } as unknown as PricedTab
    expect(giftEntitlementsOf(priced)).toEqual([
      { policyKey: 'KM-A', sku: 'QUA1', entitled: 11, given: 9 },
      { policyKey: 'KM-A', sku: 'QUA2', entitled: 2, given: 0 },
    ])
    expect(giftEntitlementsOf(undefined)).toEqual([])
  })
})

// [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: tiền ship thu hộ gửi kèm đơn (đóng góp)
describe('tiền ship thu hộ (NT-BH-111)', () => {
  const base = addProduct(initialCart(NOW), biomil, NOW)
  const pay = { mode: 'cash', cashGiven: 400000 } as const
  it('khách trả ship + công tắc bật → shipCollect, không đổi clientTotal', () => {
    const s = setShip(base, activeTab(base).id, { payer: 'customer', amount: 30000 }, NOW)
    const d = buildDraft(activeTab(s), { ...ctx, shipCollect: true }, pay)
    expect(d.shipCollect).toEqual({ amount: 30000 })
    expect(d.clientTotal).toBe(325000)
  })
  it('shop trả ship / công tắc tắt / đổi hàng / số 0 → không gửi', () => {
    const shop = setShip(base, activeTab(base).id, { payer: 'shop', amount: 30000 }, NOW)
    expect('shipCollect' in buildDraft(activeTab(shop), { ...ctx, shipCollect: true }, pay)).toBe(false)
    const cust = setShip(base, activeTab(base).id, { payer: 'customer', amount: 30000 }, NOW)
    expect('shipCollect' in buildDraft(activeTab(cust), ctx, pay)).toBe(false)
    const ex = { ...activeTab(cust), exchange: { returnDraft: {} as never, credit: 1000, orderCode: 'X' } }
    expect(shipCollectAmount(ex, true)).toBe(0)
    const zero = setShip(base, activeTab(base).id, { payer: 'customer', amount: 0 }, NOW)
    expect('shipCollect' in buildDraft(activeTab(zero), { ...ctx, shipCollect: true }, pay)).toBe(false)
  })
  it('bỏ ship (undefined) xoá khỏi tab', () => {
    const s = setShip(base, activeTab(base).id, { payer: 'customer', amount: 30000 }, NOW)
    expect(activeTab(setShip(s, activeTab(s).id, undefined, NOW)).ship).toBeUndefined()
  })
})
