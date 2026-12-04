import { describe, expect, it } from 'vitest'
import { daysSince, isReturnLate, policyMainSkus, requiredGiftReturns, returnDeadline, sameTaxCode, type GiftRuleLine } from './returns'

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

// NT-BH-038: quà khuyến mại Core (policyKey, không promotionId) trả theo hàng chính — cùng luật máy chủ (module pos).
describe('NT-BH-038 — quà khuyến mại Core', () => {
  const lines = [
    { lineId: 'l1', sku: 'SUA', isGift: false, soldQty: 2, returnedQty: 0 },
    { lineId: 'l2', sku: 'TA', isGift: false, soldQty: 1, returnedQty: 0 },
    { lineId: 'g1', sku: 'SUA', isGift: true, policyKey: 'KM-THU-QUA-CN02', soldQty: 1, returnedQty: 0 },
  ]
  const mains = (k: string) => (k === 'KM-THU-QUA-CN02' ? ['SUA'] : null)

  it('trả hết hàng chính → tự điền quà; trả hàng ngoài chương trình → không', () => {
    expect([...requiredGiftReturns(lines, new Map([['l1', 2]]), () => null, mains)]).toEqual([['g1', 1]])
    expect([...requiredGiftReturns(lines, new Map([['l2', 1]]), () => null, mains)]).toEqual([])
  })

  it('chưa đọc được chương trình → mọi dòng không phải quà là hàng chính (như máy chủ)', () => {
    expect([...requiredGiftReturns(lines, new Map([['l2', 1]]), () => null)]).toEqual([['g1', 1]])
  })

  it('policyMainSkus theo khuôn', () => {
    expect(policyMainSkus({ ruleContract: 'sale.promo.buy_x_get_y@1', params: { buy: { sku: 'SUA', qty: 2 } } })).toEqual(['SUA'])
    expect(policyMainSkus({ ruleContract: 'sale.program.gift@1', params: { sku: 'SUA', buyQty: 2 } })).toEqual(['SUA'])
    expect(policyMainSkus({ ruleContract: 'sale.promo.order_gift@1', params: { skus: [] } })).toBeNull()
    expect(policyMainSkus({ ruleContract: 'sale.promo.tiered@1', params: { skus: ['SUA'] } })).toBeNull()
    expect(policyMainSkus(undefined)).toBeNull()
  })
})

// [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C11): quà ngoài CTKM (giftKey tay:…) — trả hết hàng mua của đơn thì trả kèm hết quà tay (đóng góp).
describe('quà tay trả kèm (NT-BH-087)', () => {
  const lines: GiftRuleLine[] = [
    { lineId: 'a', sku: 'A', isGift: false, soldQty: 1, returnedQty: 0 },
    { lineId: 'c', sku: 'C', isGift: false, soldQty: 2, returnedQty: 0 },
    { lineId: 'm1', sku: 'Q', isGift: true, giftKey: 'tay:m1', soldQty: 1, returnedQty: 0 },
    { lineId: 'm2', sku: 'R', isGift: true, giftKey: 'tay:m2', soldQty: 2, returnedQty: 0 },
    { lineId: 'p', sku: 'B', isGift: true, promotionId: 7, soldQty: 1, returnedQty: 0 },
  ]
  it('còn giữ hàng mua nào thì không đòi quà tay; trả hết mọi dòng mua thì đòi hết quà tay', () => {
    expect(requiredGiftReturns(lines, new Map([['a', 1], ['c', 1]]), () => ['A']).has('m1')).toBe(false)
    const all = requiredGiftReturns(lines, new Map([['a', 1], ['c', 2]]), () => ['A'])
    expect([all.get('m1'), all.get('m2'), all.get('p')]).toEqual([1, 2, 1])
  })
  it('quà tay đã trả một phần ở phiếu trước: chỉ đòi phần còn giữ', () => {
    const prev = lines.map((l) => (l.lineId === 'm2' ? { ...l, returnedQty: 1 } : l))
    expect(requiredGiftReturns(prev, new Map([['a', 1], ['c', 2]]), () => null).get('m2')).toBe(1)
  })
})
