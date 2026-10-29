import { describe, expect, it } from 'vitest'
import { cartTotals, lineAmounts, unitPriceWithTax } from './tax'

// Số liệu thật: giá chưa thuế từ WP, thuế suất từ phần mềm kế toán (tenant tgs).
describe('thuế tạm tính theo dòng', () => {
  it('giá chưa thuế + 8% ra đúng giá niêm yết', () => {
    expect(unitPriceWithTax(300926, 8)).toBe(325000) // Biomil Plus 1 400g
    expect(unitPriceWithTax(601852, 8)).toBe(650000)
  })

  it('tách tiền hàng, thuế, tổng theo dòng', () => {
    expect(lineAmounts({ unitPrice: 300926, qty: 2, taxRate: 8 })).toEqual({ net: 601852, tax: 48148, gross: 650000 })
    expect(lineAmounts({ unitPrice: 10000, qty: 1, taxRate: 0 })).toEqual({ net: 10000, tax: 0, gross: 10000 })
  })

  it('tổng giỏ và báo mã chưa khai thuế', () => {
    const t = cartTotals([
      { sku: 'A', unitPrice: 300926, qty: 1, taxRate: 8 },
      { sku: 'B', unitPrice: 50000, qty: 1, taxRate: 5 },
      { sku: 'C', unitPrice: 1000, qty: 1, taxRate: null },
    ])
    expect(t).toEqual({ subtotal: 351926, tax: 26574, total: 378500, untaxedSkus: ['C'] })
  })
})
