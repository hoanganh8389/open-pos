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
