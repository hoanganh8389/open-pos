import { describe, expect, it } from 'vitest'
import { formatVnd, parseVnd, toVnd } from './money'

describe('money', () => {
  it('làm tròn về đồng', () => {
    expect(toVnd(41666.6)).toBe(41667)
    expect(() => toVnd(Number.NaN)).toThrow()
  })

  it('định dạng kiểu Việt Nam', () => {
    expect(formatVnd(1234567)).toBe('1.234.567')
    expect(formatVnd(0)).toBe('0')
  })

  it('đọc lại số người dùng gõ', () => {
    expect(parseVnd('1.234.567')).toBe(1234567)
    expect(parseVnd('1,234,567đ')).toBe(1234567)
    expect(parseVnd('abc')).toBeNull()
  })
})

// [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: định dạng số lượng tới 3 chữ số lẻ (đóng góp)
describe('formatQty', () => {
  it('vi-VN, tối đa 3 chữ số lẻ, bỏ số 0 thừa', async () => {
    const { formatQty } = await import('./money')
    expect([formatQty(2), formatQty(0.3), formatQty(1.25), formatQty(0.155), formatQty(1234.5), formatQty(0.1 + 0.2)]).toEqual(['2', '0,3', '1,25', '0,155', '1.234,5', '0,3'])
  })
})
