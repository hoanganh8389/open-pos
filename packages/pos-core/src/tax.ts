import { lineNet, type CartLineAmountInput } from './cart'
import { toVnd, type Vnd } from './money'

// Giá bán là GIÁ NIÊM YẾT ĐÃ GỒM THUẾ, như POS hiện tại (tgs_pos class-tgs-pos-global-products.php: giá lấy từ
// bảng giá website, giá chưa thuế = giá / (1 + thuế suất)). Thuế tách ngược từ thành tiền của dòng:
//   tiền chưa thuế = làm tròn(thành tiền / (1 + thuế suất)),  tiền thuế = thành tiền − tiền chưa thuế.
// Nhờ vậy khách luôn trả đúng giá trên kệ. Lưu giá chưa thuế rồi cộng thuế thì ~5–9% giá tròn nghìn không ra
// đúng được (đo trên dữ liệu thật 29/10: 374 / 7.532 mã).
//
// TẠM TÍNH: tách theo dòng hay theo hoá đơn, làm tròn mấy chữ số phải khớp từng đồng với
// TGS_Viettel_Invoice_Flow_Service — spike 1 ở docs 09 GĐ0. Client và fake API cùng gọi các hàm này.

export type TaxedLineInput = CartLineAmountInput & {
  /** Thuế suất %, 0 = KCT / 0%, null = mặt hàng chưa khai thuế (không bán được). */
  taxRate: number | null
}

/** gross: khách trả (gồm thuế); net: tiền hàng chưa thuế; tax: tiền thuế. Luôn net + tax = gross. */
export type LineAmounts = { gross: Vnd; net: Vnd; tax: Vnd }

/** Tiền chưa thuế tách từ một số tiền đã gồm thuế. */
export function netFromGross(gross: Vnd, taxRate: number): Vnd {
  return toVnd(gross / (1 + taxRate / 100))
}

export function lineAmounts(line: TaxedLineInput): LineAmounts {
  const gross = lineNet(line) // thành tiền sau giảm giá tay, giá đã gồm thuế
  const net = line.taxRate === null ? gross : netFromGross(gross, line.taxRate)
  return { gross, net, tax: gross - net }
}

export type CartTotals = { subtotal: Vnd; tax: Vnd; total: Vnd; untaxedSkus: string[] }

/** subtotal: tiền hàng chưa thuế; tax: tiền thuế; total: khách phải trả. */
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
