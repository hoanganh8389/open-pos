import { describe, expect, it } from 'vitest'
import { cartSubtotal, lineDiscount, lineNet } from './cart'

describe('cart', () => {
  it('giảm theo % làm tròn về đồng', () => {
    expect(lineNet({ unitPrice: 12963, qty: 3, manualDiscount: { kind: 'percent', value: 10 } })).toBe(35000)
  })

  it('giảm không vượt quá thành tiền và không âm', () => {
    expect(lineDiscount({ unitPrice: 1000, qty: 1, manualDiscount: { kind: 'amount', value: 5000 } })).toBe(1000)
    expect(lineDiscount({ unitPrice: 1000, qty: 1, manualDiscount: { kind: 'amount', value: -5 } })).toBe(0)
  })

  it('cộng tổng giỏ', () => {
    expect(cartSubtotal([{ unitPrice: 41667, qty: 2 }, { unitPrice: 8333, qty: 1 }])).toBe(91667)
  })
})
