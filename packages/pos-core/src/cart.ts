import { toVnd, type Vnd } from './money'

// Tổng giỏ trước thuế và khuyến mãi. Thuế và KM tính ở module riêng khi port xong
// (spike 1 và 3 ở docs 09 GĐ0): phải khớp từng đồng với PHP nên chưa viết ở đây.

export type CartLineAmountInput = {
  unitPrice: Vnd
  qty: number
  manualDiscount?: { kind: 'amount'; value: Vnd } | { kind: 'percent'; value: number }
}

export function lineGross(line: CartLineAmountInput): Vnd {
  return toVnd(line.unitPrice * line.qty)
}

export function lineDiscount(line: CartLineAmountInput): Vnd {
  const d = line.manualDiscount
  if (!d) return 0
  const gross = lineGross(line)
  const value = d.kind === 'amount' ? d.value : toVnd((gross * d.value) / 100)
  return Math.min(Math.max(value, 0), gross)
}

export function lineNet(line: CartLineAmountInput): Vnd {
  return lineGross(line) - lineDiscount(line)
}

export function cartSubtotal(lines: readonly CartLineAmountInput[]): Vnd {
  return lines.reduce((sum, line) => sum + lineNet(line), 0)
}
