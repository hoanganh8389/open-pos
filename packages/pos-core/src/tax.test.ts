import { describe, expect, it } from 'vitest'
import { cartTotals, lineAmounts, netFromGross } from './tax'

// Số liệu thật: giá niêm yết từ WP, thuế suất từ phần mềm kế toán (tenant tgs).
describe('thuế tách ngược từ giá niêm yết (tạm tính theo dòng)', () => {
  it('giá chưa thuế khớp số WP đang lưu', () => {
    expect(netFromGross(325000, 8)).toBe(300926) // Biomil Plus 1 400g
    expect(netFromGross(650000, 8)).toBe(601852)
  })

  it('khách luôn trả đúng giá niêm yết, kể cả khi tách thuế lệch 1đ', () => {
    for (const rate of [0, 5, 8, 10]) {
      for (let price = 1000; price <= 2_000_000; price += 500) {
        const a = lineAmounts({ unitPrice: price, qty: 1, taxRate: rate })
        expect(a.gross).toBe(price)
        expect(a.net + a.tax).toBe(price)
      }
    }
  })

  it('tách theo thành tiền của dòng, sau giảm giá tay', () => {
    expect(lineAmounts({ unitPrice: 325000, qty: 2, taxRate: 8 })).toEqual({ gross: 650000, net: 601852, tax: 48148 })
    expect(lineAmounts({ unitPrice: 325000, qty: 2, taxRate: 8, manualDiscount: { kind: 'amount', value: 2000 } })).toEqual({
      gross: 648000,
      net: 600000,
      tax: 48000,
    })
    expect(lineAmounts({ unitPrice: 10000, qty: 1, taxRate: 0 })).toEqual({ gross: 10000, net: 10000, tax: 0 })
  })

  it('tổng giỏ và báo mã chưa khai thuế', () => {
    const t = cartTotals([
      { sku: 'A', unitPrice: 325000, qty: 1, taxRate: 8 },
      { sku: 'B', unitPrice: 52500, qty: 1, taxRate: 5 },
      { sku: 'C', unitPrice: 1000, qty: 1, taxRate: null },
    ])
    expect(t).toEqual({ subtotal: 300926 + 50000 + 1000, tax: 24074 + 2500, total: 378500, untaxedSkus: ['C'] })
  })
})
