import { lineNet, type CartLineAmountInput } from './cart'
import { toVnd, type Vnd } from './money'

// Thuế GTGT TẠM TÍNH theo từng dòng: tiền thuế = làm tròn(thành tiền chưa thuế × thuế suất).
// Chưa phải luật chốt: cách làm tròn (theo dòng hay theo hoá đơn) phải khớp từng đồng với
// TGS_Viettel_Invoice_Flow_Service — spike 1 ở docs 09 GĐ0. Client và fake API cùng gọi hàm này
// nên đổi luật chỉ sửa một chỗ.

export type TaxedLineInput = CartLineAmountInput & {
  /** Thuế suất %, 0 = KCT / 0%, null = mặt hàng chưa khai thuế (không bán được). */
  taxRate: number | null
}

export type LineAmounts = { net: Vnd; tax: Vnd; gross: Vnd }

export function lineTax(net: Vnd, taxRate: number): Vnd {
  return toVnd((net * taxRate) / 100)
}

export function lineAmounts(line: TaxedLineInput): LineAmounts {
  const net = lineNet(line)
  const tax = line.taxRate === null ? 0 : lineTax(net, line.taxRate)
  return { net, tax, gross: net + tax }
}

export type CartTotals = { subtotal: Vnd; tax: Vnd; total: Vnd; untaxedSkus: string[] }

export function cartTotals(lines: readonly (TaxedLineInput & { sku: string })[]): CartTotals {
  const totals: CartTotals = { subtotal: 0, tax: 0, total: 0, untaxedSkus: [] }
  for (const line of lines) {
    const a = lineAmounts(line)
    totals.subtotal += a.net
    totals.tax += a.tax
    totals.total += a.gross
    if (line.taxRate === null) totals.untaxedSkus.push(line.sku)
  }
  return totals
}

/** Giá một đơn vị đã gồm thuế, để hiển thị (giá niêm yết). */
export function unitPriceWithTax(price: Vnd, taxRate: number | null): Vnd {
  return taxRate === null ? price : price + lineTax(price, taxRate)
}
