import { describe, expect, it } from 'vitest'
import { cartTotals, einvoiceLineAmounts, lineAmounts, netFromGross } from './tax'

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

  it('giảm %: làm tròn thành tiền, tách thuế từ số chưa làm tròn (như POS cũ)', () => {
    // 5.500 giảm 7,5% = 5.087,5 → khách trả 5.088 (làm tròn tiền giảm 413 thì ra 5.087)
    expect(lineAmounts({ unitPrice: 5500, qty: 1, taxRate: 8, manualDiscount: { kind: 'percent', value: 7.5 } })).toEqual({
      gross: 5088,
      net: 4711,
      tax: 377,
    })
    // 4.500 giảm 7,5% = 4.162,5 → trả 4.163; chưa thuế = 4.162,5 / 1,08 = 3.854,17 → 3.854 (không phải 4.163 / 1,08 → 3.855)
    expect(lineAmounts({ unitPrice: 4500, qty: 1, taxRate: 8, manualDiscount: { kind: 'percent', value: 7.5 } })).toEqual({
      gross: 4163,
      net: 3854,
      tax: 309,
    })
  })

  it('hoá đơn: đơn giá 2 số lẻ, chưa thuế dựng lại từ đơn giá, thuế dồn phần lệch', () => {
    // Hoá đơn mẫu kế toán đưa (tgs-viettel-invoice): SL 5 · 87.962,96 · 439.815 · 35.185 · 475.000
    expect(einvoiceLineAmounts({ unitPrice: 95000, qty: 5, taxRate: 8 })).toEqual({ unitPrice: 87962.96, net: 439815, tax: 35185, gross: 475000 })
    // 24 lon 205.000: sổ sách 4.555.556, hoá đơn 189.814,81 × 24 = 4.555.555,44 → 4.555.555
    expect(lineAmounts({ unitPrice: 205000, qty: 24, taxRate: 8 }).net).toBe(4555556)
    expect(einvoiceLineAmounts({ unitPrice: 205000, qty: 24, taxRate: 8 })).toEqual({ unitPrice: 189814.81, net: 4555555, tax: 364445, gross: 4920000 })
    // 0%: đơn giá làm tròn LÊN, 100.000 chia 3 → 33.333,34 → dòng 100.000
    expect(einvoiceLineAmounts({ unitPrice: 100000, qty: 3, taxRate: 0, manualDiscount: { kind: 'amount', value: 200000 } })).toEqual({
      unitPrice: 33333.34,
      net: 100000,
      tax: 0,
      gross: 100000,
    })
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
