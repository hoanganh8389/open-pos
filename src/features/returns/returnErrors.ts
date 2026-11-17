// Câu dễ hiểu cho lỗi trả / đổi hàng của module pos bên kế toán (NT-BH-024). Mã ở đây đã bỏ tiền tố POS_ (toApiErrorBody);
// details là các khoá còn lại cạnh `reason` (taxCode, lineId, sku, branchCode…).

export type ReturnCondition = 'good' | 'bad'

export const CONDITION_LABEL: Record<ReturnCondition, string> = { good: 'Nguyên vẹn', bad: 'Lỗi – hết hạn' }

/** Câu báo đơn đã xuất hoá đơn cho MST: máy bán không trả / đổi, chuyển kế toán. */
export const taxInvoiceNotice = (taxCode: string) => `Đơn đã xuất hoá đơn MST ${taxCode} — chuyển kế toán lập phiếu trả.`

const field = (details: unknown, key: string): string | undefined => {
  const v = details && typeof details === 'object' && !Array.isArray(details) ? (details as Record<string, unknown>)[key] : undefined
  return typeof v === 'string' && v ? v : undefined
}

/** Câu cho mã lỗi trả hàng; mã khác → null (giữ câu sẵn có). `nameOf` đổi mã hàng ra tên. */
export function returnErrorMessage(code: string, details: unknown, nameOf: (sku: string) => string = (s) => s): string | null {
  switch (code) {
    case 'RETURN_TAX_INVOICE': {
      const tax = field(details, 'taxCode')
      return tax ? taxInvoiceNotice(tax) : 'Đơn đã xuất hoá đơn có MST — chuyển kế toán lập phiếu trả.'
    }
    case 'RETURN_LOYALTY_GIFT': {
      const sku = field(details, 'sku')
      return `${sku ? `${nameOf(sku)}: ` : ''}quà đổi bằng điểm không trả được — bỏ dòng quà khỏi phiếu.`
    }
    case 'RETURN_NO_BAD_WAREHOUSE':
      return 'Cửa hàng chưa có kho hàng trả lại cho hàng lỗi / hết hạn — báo kế toán chọn kho ở Cài đặt bán hàng, hoặc chọn "Nguyên vẹn".'
    case 'RETURN_CONDITION':
      return 'Mỗi dòng chỉ chọn một tình trạng — phần hàng lỗi lập phiếu hoàn riêng.'
    default:
      return null
  }
}
