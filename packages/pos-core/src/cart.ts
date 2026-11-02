import { toVnd, type Vnd } from './money'

// Thành tiền dòng theo giá niêm yết (đã gồm thuế), trừ giảm giá tay. Tách thuế ở tax.ts (tạm tính);
// khuyến mãi port sau (spike 3, docs 09 GĐ0).

export type CartLineAmountInput = {
  unitPrice: Vnd
  qty: number
  manualDiscount?: { kind: 'amount'; value: Vnd } | { kind: 'percent'; value: number }
}

export function lineGross(line: CartLineAmountInput): Vnd {
  return toVnd(line.unitPrice * line.qty)
}

/**
 * Thành tiền sau giảm giá CHƯA làm tròn. Giảm % ra số lẻ (5.500 giảm 7,5% = 5.087,5); POS cũ (TGS_POS_Money) làm tròn
 * thành tiền cuối và tách thuế từ chính số lẻ này, nên mọi số tiền của dòng đều đi từ đây.
 */
export function lineNetExact(line: CartLineAmountInput): number {
  const d = line.manualDiscount
  const gross = lineGross(line)
  if (!d) return gross
  const discount = d.kind === 'amount' ? d.value : (gross * d.value) / 100
  return gross - Math.min(Math.max(discount, 0), gross)
}

/** Khách trả cho dòng: làm tròn thành tiền, không làm tròn tiền giảm (5.087,5 → 5.088; làm tròn tiền giảm ra 5.087). */
export function lineNet(line: CartLineAmountInput): Vnd {
  return toVnd(lineNetExact(line))
}

export function lineDiscount(line: CartLineAmountInput): Vnd {
  return lineGross(line) - lineNet(line)
}

export function cartSubtotal(lines: readonly CartLineAmountInput[]): Vnd {
  return lines.reduce((sum, line) => sum + lineNet(line), 0)
}
