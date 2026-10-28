import { describe, expect, it } from 'vitest'
import { foldVietnamese, matchesAllWords } from './text'

describe('foldVietnamese', () => {
  it('bỏ dấu, đổi đ, gộp khoảng trắng', () => {
    expect(foldVietnamese('  Sữa  Bột ĐẶC biệt ')).toBe('sua bot dac biet')
  })

  it('khớp mọi từ, không cần đúng thứ tự', () => {
    expect(matchesAllWords('Kun XX Mì DD Phô mai Hoàng Kim 57gx24', 'pho mai kun')).toBe(true)
    expect(matchesAllWords('Kun XX Mì DD Phô mai Hoàng Kim 57gx24', 'pho bo')).toBe(false)
  })
})
