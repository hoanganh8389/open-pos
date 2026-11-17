import { describe, expect, it } from 'vitest'
import { ApiError } from '@/api/client'
import { classifyFailure } from './checkout'
import { checkPromoQuota, exhaustedPromos, promoQuotaMessage } from './promoQuota'

// Kế toán NT-BH-025: chương trình khuyến mại có hạn mức lượt ở cửa hàng.
describe('hạn mức lượt khuyến mại', () => {
  it('chỉ chương trình của đơn mà còn 0 lượt là hết', () => {
    const items = [{ key: 'KM-BAC', quota: 2, used: 2, left: 0 }, { key: 'KM-KHAC', quota: 5, used: 5, left: 0 }, { key: 'KM-CON', quota: 3, used: 1, left: 2 }]
    expect(exhaustedPromos(['KM-BAC', 'KM-CON'], items).map((x) => x.key)).toEqual(['KM-BAC'])
  })

  it('hỏi trước khi thanh toán: hết lượt → câu chặn; còn lượt / không có khuyến mại → không chặn; mất mạng → không chặn', async () => {
    const full = async () => ({ items: [{ key: 'KM-BAC', quota: 2, used: 2, left: 0 }] })
    expect(await checkPromoQuota(['KM-BAC', 'KM-BAC'], full)).toBe(promoQuotaMessage([{ key: 'KM-BAC', quota: 2, used: 2 }]))
    expect(await checkPromoQuota(['KM-BAC'], async () => ({ items: [{ key: 'KM-BAC', quota: 2, used: 1, left: 1 }] }))).toBeNull()
    let asked = false
    expect(await checkPromoQuota([], async () => { asked = true; return { items: [] } })).toBeNull()
    expect(asked).toBe(false)
    expect(await checkPromoQuota(['KM-BAC'], async () => { throw new Error('mất mạng') })).toBeNull()
  })

  it('máy chủ từ chối POS_PROMO_QUOTA (mã PROMO_QUOTA) → câu dễ hiểu cho thu ngân', () => {
    const err = new ApiError(400, { code: 'PROMO_QUOTA', message: 'x', details: [{ key: 'KM-BAC', quota: 2, used: 2 }] })
    const f = classifyFailure(err)
    expect(f).toMatchObject({ kind: 'rejected', code: 'PROMO_QUOTA' })
    expect(f.message).toContain('KM-BAC (đã dùng 2/2) đã hết lượt ở cửa hàng')
    expect(f.message).toContain('Bỏ khuyến mại đó khỏi đơn')
  })
})
