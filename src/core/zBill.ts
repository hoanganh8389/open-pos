/**
 * Tách bill Z, đúng luật POS cũ (tgs_pos TGS_POS_Order_Handler::split_products_by_promo_sku và đoạn "should_split"):
 *
 *   - Dòng ứng viên bill Z: mặt hàng KHÔNG gửi lên thuế (ô Gửi lên thuế = false; Nội bộ luôn thế).
 *     Căn cứ duy nhất là ô này: không đọc chữ cuối mã, không đọc biến thể, không đọc tên
 *     (tgs_shop_management/docs/ma-hang-so-va-bien-the.md).
 *   - Chỉ tách khi TOÀN BỘ ứng viên cộng lại bằng 0đ. Có dòng không gửi thuế mà thu tiền thì không tách gì cả: phiếu
 *     thu đã dựng theo tổng đơn, tách tiền sang phiếu khác là lệch. Dòng đó ở lại bill chính và bị loại khỏi hoá đơn
 *     thuế bằng cờ `sendTax = false`.
 *   - Quà sữa dưới 24 tháng cũng sang bill Z ở POS cũ: cần cờ tuổi hàng từ danh mục, chưa có ở đây.
 *
 * Mã bill Z = mã đơn + 'Z' là quy ước MÃ PHIẾU (promo_split_code_suffix), không phải mã hàng.
 */
export type ZSplitLine = { amount: number; taxAmount: number; sendTax?: boolean }

export function splitZBill<L extends ZSplitLine>(lines: readonly L[]): { main: L[]; z: L[] } {
  const z = lines.filter((l) => l.sendTax === false)
  const money = z.reduce((t, l) => t + l.amount + l.taxAmount, 0)
  if (!z.length || money > 0) return { main: [...lines], z: [] }
  return { main: lines.filter((l) => !z.includes(l)), z }
}

export const zBillCode = (orderCode: string) => `${orderCode}Z`
