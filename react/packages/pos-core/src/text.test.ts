import { describe, expect, it } from 'vitest'
import { foldVietnamese, isFullPhone, matchesAllWords, normalizePhone } from './text'

describe('foldVietnamese', () => {
  it('bỏ dấu, đổi đ, gộp khoảng trắng', () => {
    expect(foldVietnamese('  Sữa  Bột ĐẶC biệt ')).toBe('sua bot dac biet')
  })

  it('khớp mọi từ, không cần đúng thứ tự', () => {
    expect(matchesAllWords('Kun XX Mì DD Phô mai Hoàng Kim 57gx24', 'pho mai kun')).toBe(true)
    expect(matchesAllWords('Kun XX Mì DD Phô mai Hoàng Kim 57gx24', 'pho bo')).toBe(false)
  })
})

describe('normalizePhone', () => {
  it('bỏ ký tự ngăn, đổi +84 / 84 về 0', () => {
    expect(normalizePhone('0909 123.456')).toBe('0909123456')
    expect(normalizePhone('+84 909-123-456')).toBe('0909123456')
    expect(normalizePhone('84909123456')).toBe('0909123456')
    expect(normalizePhone('0909')).toBe('0909')
    expect(isFullPhone('0909123456')).toBe(true)
    expect(isFullPhone('090912345')).toBe(false)
  })
})
