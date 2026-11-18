import { describe, expect, it } from 'vitest'
import { ApiError } from '@/api/client'
import { addProduct, activeTab, initialCart, setCustomer, setDiscount, type CartProduct } from '@/features/cart/cartLogic'
import { buildDraft, classifyFailure, localBusinessDate, precheck, quickCashAmounts } from './checkout'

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
