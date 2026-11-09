import { describe, expect, it } from 'vitest'
import { daysSince, isReturnLate, requiredGiftReturns, returnDeadline, sameTaxCode, type GiftRuleLine } from './returns'

describe('luật hoàn / đổi hàng (#22)', () => {
  it('hạn đổi trả: 3 ngày tính theo ngày bán', () => {
    expect(daysSince('2026-11-01', '2026-11-04')).toBe(3)
    expect(returnDeadline('2026-11-30', 3)).toBe('2026-12-03')
    expect(isReturnLate('2026-11-01', '2026-11-04', 3)).toBe(false)
    expect(isReturnLate('2026-11-01', '2026-11-05', 3)).toBe(true)
  })

  it('cùng MST: chuẩn hoá gạch / khoảng trắng; thiếu MST thì không coi là cùng', () => {
    expect(sameTaxCode('0101234567-001', '0101234567001')).toBe(true)
    expect(sameTaxCode('0101234567', '0109999999')).toBe(false)
    expect(sameTaxCode('', '')).toBe(false)
  })

  // Mua 2 A tặng 1 B (lặp): bán 4 A + 2 B.
  const lines: GiftRuleLine[] = [
    { lineId: 'a', sku: 'A', isGift: false, soldQty: 4, returnedQty: 0 },
    { lineId: 'b', sku: 'B', isGift: true, promotionId: 7, soldQty: 2, returnedQty: 0 },
  ]
  const skus = () => ['A']

  it('trả 1 A (giữ 3 A → còn 1 suất) → phải trả 1 B', () => {
    expect([...requiredGiftReturns(lines, new Map([['a', 1]]), skus)]).toEqual([['b', 1]])
  })

  it('trả 2 A (giữ 2 A → còn 1 suất) → 1 B; trả hết 4 A → trả cả 2 B', () => {
    expect(requiredGiftReturns(lines, new Map([['a', 2]]), skus).get('b')).toBe(1)
    expect(requiredGiftReturns(lines, new Map([['a', 4]]), skus).get('b')).toBe(2)
  })

  it('đã tự chọn trả quà đủ thì không đòi thêm; không trả hàng chính thì không đòi quà', () => {
    expect(requiredGiftReturns(lines, new Map([['a', 1], ['b', 1]]), skus).size).toBe(0)
    expect(requiredGiftReturns(lines, new Map(), skus).size).toBe(0)
  })

  it('lần hoàn trước đã trả 1 B: lần này trả thêm 2 A (giữ 1 A → 0 suất) → trả nốt 1 B', () => {
    const prev = [{ ...lines[0]!, returnedQty: 1 }, { ...lines[1]!, returnedQty: 1 }]
    expect(requiredGiftReturns(prev, new Map([['a', 2]]), skus).get('b')).toBe(1)
  })
})
