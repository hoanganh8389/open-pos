import { lineNet, lineNetExact, type CartLineAmountInput } from './cart'
import { roundMoneyVnd, toVnd, type Vnd } from './money'

// Giá bán là GIÁ NIÊM YẾT ĐÃ GỒM THUẾ, như POS hiện tại (tgs_pos class-tgs-pos-global-products.php: giá lấy từ
// bảng giá website, giá chưa thuế = giá / (1 + thuế suất)). Thuế tách ngược từ thành tiền của dòng:
//   tiền chưa thuế = làm tròn(thành tiền / (1 + thuế suất)),  tiền thuế = thành tiền − tiền chưa thuế.
// Nhờ vậy khách luôn trả đúng giá trên kệ. Lưu giá chưa thuế rồi cộng thuế thì ~5–9% giá tròn nghìn không ra
// đúng được (đo trên dữ liệu thật 29/10: 374 / 7.532 mã).
//
// Đã đối chiếu với code PHP đang chạy (spike 1, 02/11/2026, scripts/spike-thue): trên 3.000 dòng mẫu từ giá thật,
// số khách trả + tiền hàng / tiền thuế khớp từng đồng với TGS_POS_Money (số sổ sách mà bridge gửi kế toán).
// Số khai HOÁ ĐƠN thì dựng khác (đơn giá 2 số lẻ × SL), xem einvoiceLineAmounts. Client và fake API cùng gọi các hàm này.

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

// [2026-12-25 Võ Hoàng] G8 — tách chưa thuế như kế toán khi hoàn hàng (returns.ts: roundMoney(tiền hoàn ÷ (1 + thuế suất))), nửa xa số 0 (đóng góp)
export function netFromGrossCore(gross: number, taxRate: number): number {
  return roundMoneyVnd(gross / (1 + taxRate / 100))
}

export function lineAmounts(line: TaxedLineInput): LineAmounts {
  const gross = lineNet(line) // thành tiền sau giảm giá tay, giá đã gồm thuế
  // Tách thuế từ thành tiền chưa làm tròn, như POS cũ: chỉ khác số đã làm tròn khi giảm % ra nửa đồng.
  const net = line.taxRate === null ? gross : toVnd(lineNetExact(line) / (1 + line.taxRate / 100))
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

/** Số chữ số thập phân của đơn giá gửi Viettel (TGS_Viettel_Invoice_Flow_Service::UNIT_PRICE_DECIMALS). */
export const EINVOICE_UNIT_PRICE_DECIMALS = 2

/** Số khai trên hoá đơn điện tử cho một dòng. `unitPrice` có thể lẻ; ba cột tiền luôn là số nguyên đồng. */
export type EinvoiceLineAmounts = { unitPrice: number; net: Vnd; tax: Vnd; gross: Vnd }

// round(x, n) của PHP: làm tròn nửa xa số 0, có bước "làm tròn trước" để 1,005 ra 1,01 chứ không phải 1,00.
function phpRound(value: number, decimals: number): number {
  const f = 10 ** decimals
  return Math.round(Number((Math.abs(value) * f).toPrecision(15))) / f * Math.sign(value)
}

/**
 * Port của TGS_Viettel_Invoice_Flow_Service::api_line_amounts (tgs-viettel-invoice), cấu hình đang chạy:
 * đơn giá 2 số lẻ, tiền dòng tròn đồng (yêu cầu kế toán 08/09/2026).
 *
 *   đơn giá   = làm tròn(thành tiền sau giảm / (1 + thuế suất) / SL, 2 số lẻ)
 *   chưa thuế = làm tròn đồng(đơn giá × SL)
 *   gồm thuế  = số khách trả (neo vào bill)
 *   thuế      = gồm thuế − chưa thuế
 *
 * Vì dựng lại từ đơn giá đã làm tròn, tiền chưa thuế trên hoá đơn có thể lệch ±1đ so với số sổ sách của lineAmounts
 * (khoảng 2% dòng, gần như chỉ dòng SL ≥ 6) — POS cũ cũng vậy. Thuế 0% / KCT: không có chỗ dồn phần lệch nên đơn giá
 * làm tròn LÊN, hoá đơn không bao giờ khai thấp hơn số đã thu.
 */
export function einvoiceLineAmounts(line: TaxedLineInput): EinvoiceLineAmounts {
  const paid = lineNet(line)
  const rate = line.taxRate ?? 0
  const unit = line.qty > 0 ? lineNetExact(line) / (1 + Math.max(rate, 0) / 100) / line.qty : 0
  const f = 10 ** EINVOICE_UNIT_PRICE_DECIMALS
  if (rate <= 0) {
    const unitPrice = Math.ceil(phpRound(Math.max(unit, 0) * f, 6)) / f
    const net = Math.max(0, toVnd(unitPrice * line.qty))
    return { unitPrice, net, tax: 0, gross: net }
  }
  const unitPrice = phpRound(Math.max(unit, 0), EINVOICE_UNIT_PRICE_DECIMALS)
  const net = Math.max(0, toVnd(unitPrice * line.qty))
  const gross = Math.max(paid, net)
  return { unitPrice, net, tax: gross - net, gross }
}
