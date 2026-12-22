// [2026-12-18 Võ Hoàng] NT-BH-133: chương trình bắt buộc thông tin khách — máy bán chặn thanh toán khi khách thiếu (đóng góp)
import { describe, expect, it } from 'vitest'
import { coreOutcome, type CoreEvaluate } from './corePromotions'
import { khachBatBuocText, khachThieuCtkm, khachThieuMessage } from './khachBatBuoc'

describe('NT-BH-133 — thông tin khách bắt buộc', () => {
  const applied = [{ key: 'KM1', explain: '', requireCustomer: ['phone', 'taxCode', 'cccd'] }, { key: 'KM2', explain: '' }]
  it('Khách lẻ thiếu mọi trường bắt buộc; chương trình không yêu cầu thì bỏ qua; trường lạ bỏ qua', () => {
    expect(khachThieuCtkm(undefined, applied)).toEqual([{ key: 'KM1', missing: ['phone', 'taxCode'] }])
  })
  it('khách thiếu MST (ô trắng) → còn thiếu; đủ thì cho qua', () => {
    expect(khachThieuCtkm({ name: 'An', phone: '0901234567', taxCode: '  ' }, applied)).toEqual([{ key: 'KM1', missing: ['taxCode'] }])
    expect(khachThieuCtkm({ name: 'An', phone: '0901234567', taxCode: '0101234567' }, applied)).toEqual([])
  })
  it('ngày sinh lấy theo hồ sơ khách (null = thiếu)', () => {
    expect(khachThieuCtkm({ name: 'An', phone: '0901234567', birthday: null }, [{ key: 'SN', requireCustomer: ['birthday'] }])).toEqual([{ key: 'SN', missing: ['birthday'] }])
  })
  it('câu báo và chữ hiện ở khung Khuyến mãi', () => {
    expect(khachThieuMessage([{ key: 'KM1', missing: ['phone', 'taxCode'] }])).toContain('KM1 cần SĐT, MST')
    expect(khachBatBuocText(['phone', 'email'])).toBe('SĐT, Email')
  })
  it('coreOutcome giữ requireCustomer của chương trình đã áp', () => {
    const r: CoreEvaluate = {
      applied: [{ policyRef: { key: 'KM1', version: 1, hash: 'h' }, explain: 'giảm', requireCustomer: ['phone'] }],
      skipped: [], policyRefs: [{ key: 'KM1', version: 1, hash: 'h', policyId: 'p' }], gifts: [],
      discounts: [{ lineKey: 'l1', sku: 'A', qty: 1, amount: 1000, policyRef: { key: 'KM1', version: 1, line: 'discount' } }],
    }
    expect(coreOutcome(r, () => undefined).applied).toEqual([{ key: 'KM1', explain: 'giảm', requireCustomer: ['phone'] }])
  })
})
