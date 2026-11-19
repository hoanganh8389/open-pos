import { describe, expect, it } from 'vitest'
import { RETAIL_BUYER_LABEL, buyerDisplayName, classifyReviewItem, isBuyerError, isPlaceholderBuyerName, previewBuyerName, taxBuyerRequirement } from './einvoice'

// NT-BH-034: luật người mua + phân loại dòng gửi thuế làm y POS cũ (pos-tax-lookup.js, pos-payment.js applyItemReviewData).

describe('taxBuyerRequirement', () => {
  it('không mã: không đòi gì; email gõ sai thì báo ô email', () => {
    expect(taxBuyerRequirement({}).field).toBe('')
    expect(taxBuyerRequirement({ name: 'Khách lẻ' }).field).toBe('')
    expect(taxBuyerRequirement({ email: 'x@' }).field).toBe('email')
  })
  it('mã 10 / 12 / 13 số nhận; 11 số → taxCode', () => {
    const full = { name: 'Nguyễn An', address: '1 Phố', email: 'a@b.vn' }
    for (const taxCode of ['0101234567', '001099012345', '0101234567001', '0101234567-001']) expect(taxBuyerRequirement({ ...full, taxCode }).field).toBe('')
    expect(taxBuyerRequirement({ ...full, taxCode: '01012345678' }).field).toBe('taxCode')
  })
  it('có mã: tên trống / "Khách lẻ" → name; thiếu địa chỉ → address (xét trước email)', () => {
    expect(taxBuyerRequirement({ taxCode: '0101234567', address: 'x' }).field).toBe('name')
    expect(taxBuyerRequirement({ taxCode: '0101234567', name: 'Khách lẻ', address: 'x' })).toMatchObject({ field: 'name', message: expect.stringContaining(RETAIL_BUYER_LABEL) })
    expect(taxBuyerRequirement({ taxCode: '001099012345', name: 'An' }).field).toBe('address')
  })
  it('CCCD 12 số: bắt buộc email đúng định dạng; doanh nghiệp: email tuỳ chọn nhưng gõ thì phải đúng', () => {
    expect(taxBuyerRequirement({ taxCode: '001099012345', name: 'An', address: 'x' })).toMatchObject({ field: 'email', message: expect.stringContaining('căn cước') })
    expect(taxBuyerRequirement({ taxCode: '001099012345', name: 'An', address: 'x', email: 'sai' }).field).toBe('email')
    expect(taxBuyerRequirement({ taxCode: '0101234567', name: 'An', address: 'x' }).field).toBe('')
    expect(taxBuyerRequirement({ taxCode: '0101234567', name: 'An', address: 'x', email: 'sai@' }).field).toBe('email')
  })
})

describe('tên người mua', () => {
  it('nhãn nội bộ → "Bán cho người tiêu dùng"; có mã mà tên là nhãn → nhắc', () => {
    expect(isPlaceholderBuyerName('khach  vang lai')).toBe(true)
    expect(buyerDisplayName('')).toBe(RETAIL_BUYER_LABEL)
    expect(buyerDisplayName('Chị Lan')).toBe('Chị Lan')
    expect(previewBuyerName('Khách lẻ', '0101234567')).toMatch(/Chưa nhập tên/)
    expect(previewBuyerName('Khách lẻ', '')).toBe(RETAIL_BUYER_LABEL)
  })
  it('lỗi người mua của Viettel', () => {
    expect(isBuyerError('Mã số thuế người mua không hợp lệ')).toBe(true)
    expect(isBuyerError('BUYER_TAX_CODE invalid')).toBe(true)
    expect(isBuyerError('Lỗi mạng')).toBe(false)
  })
})

describe('classifyReviewItem — dòng gửi thuế', () => {
  const ctx = { hasUnder24Main: true, under24MainSkus: ['SUA1'], under24MainProductIds: [11] }
  it('mã Z / Nội bộ: bỏ, khoá', () => {
    expect(classifyReviewItem({ price: 0, is_no_tax: true }, ctx)).toEqual({ excluded: true, lockedOff: true, lockedOn: false, lockReason: 'z' })
  })
  it('quà kèm sữa dưới 24 tháng (theo mã / id cha): bỏ, khoá, không bật lại', () => {
    expect(classifyReviewItem({ price: 0, is_gift: true, gift_scope: 'line', gift_parent_sku: 'SUA1', gift_parent_resolution: 'buy_sku' }, ctx).lockReason).toBe('under24')
    expect(classifyReviewItem({ price: 0, is_gift: true, gift_scope: 'line', gift_parent_product_id: 11, gift_parent_resolution: 'parent_product_id' }, ctx).lockedOff).toBe(true)
    // Cha chưa xác định → không khoá theo dòng.
    expect(classifyReviewItem({ price: 0, is_gift: true, gift_scope: 'line', gift_parent_sku: 'SUA1' }, ctx).lockedOff).toBe(false)
  })
  it('quà cấp đơn khi đơn có hàng dưới 24 tháng: bỏ, khoá; đơn không có → bật / tắt được', () => {
    expect(classifyReviewItem({ price: 0, is_gift: true, gift_scope: 'order' }, ctx)).toMatchObject({ excluded: true, lockedOff: true, lockReason: 'under24_order_gift' })
    expect(classifyReviewItem({ price: 0, is_gift: true, gift_scope: 'order' }, { ...ctx, hasUnder24Main: false })).toMatchObject({ excluded: false, lockedOff: false, lockedOn: false })
  })
  it('dòng 0đ khác: bật / tắt, mặc định theo cờ đã lưu; dòng có tiền: luôn gửi', () => {
    expect(classifyReviewItem({ price: 0, is_under24_promo_danger: true }, ctx)).toMatchObject({ excluded: true, lockedOff: false })
    expect(classifyReviewItem({ price: 50_000, price_after_discount: 45_000 }, ctx)).toEqual({ excluded: false, lockedOff: false, lockedOn: true, lockReason: 'paid' })
    expect(classifyReviewItem({ price: 50_000, price_after_discount: 0, is_gift: true }, { ...ctx, hasUnder24Main: false }).lockedOn).toBe(false)
  })
})
