// Câu dễ hiểu cho lỗi trả / đổi hàng của module pos bên kế toán (NT-BH-024, NT-BH-030). Mã ở đây đã bỏ tiền tố POS_ (toApiErrorBody);
// details là các khoá còn lại cạnh `reason` (taxCode, lineId, sku, branchCode…).

export type ReturnCondition = 'good' | 'bad'

export const CONDITION_LABEL: Record<ReturnCondition, string> = { good: 'Nguyên vẹn', bad: 'Lỗi – hết hạn' }

/** Câu báo đơn đã xuất hoá đơn cho MST: máy bán không trả / đổi, chuyển kế toán. */
export const taxInvoiceNotice = (taxCode: string) => `Đơn đã xuất hoá đơn MST ${taxCode} — chuyển kế toán lập phiếu trả.`

/** NT-BH-070: câu khi cửa hàng này không nhận trả / đổi hàng của shop khác (cùng câu với máy chủ). */
export const crossShopOffNotice = (orderBranch?: string, orderBranchName?: string) => {
  const shop = orderBranch ? (orderBranchName && orderBranchName !== orderBranch ? `${orderBranch} (${orderBranchName})` : orderBranch) : 'cửa hàng khác'
  return `Đơn mua ở ${shop} — cửa hàng này không nhận trả / đổi hàng của cửa hàng khác, mời khách ra ${orderBranch ?? 'cửa hàng đã bán'} hoặc bấm "Gửi yêu cầu trả / đổi khác shop" chờ kế toán trưởng duyệt.`
}

const field = (details: unknown, key: string): string | undefined => {
  const v = details && typeof details === 'object' && !Array.isArray(details) ? (details as Record<string, unknown>)[key] : undefined
  return typeof v === 'string' && v ? v : undefined
}

/** Câu cho mã lỗi trả hàng; mã khác → null (giữ câu sẵn có). `nameOf` đổi mã hàng ra tên. */
/** NT-BH-077: câu báo đổi / hoàn hàng lúc mất kết nối kế toán. */
export const OFFLINE_RETURN = 'Mất kết nối kế toán: đổi / hoàn hàng chờ kế toán kết nối lại (chế độ dự phòng không lập phiếu hoàn).'

export function returnErrorMessage(code: string, details: unknown, nameOf: (sku: string) => string = (s) => s): string | null {
  switch (code) {
    // [2026-12-01 02:00 PM Võ Hoàng] NT-BH-077: mất kết nối kế toán — đổi / hoàn hàng không lập ở chế độ dự phòng (đóng góp)
    case 'NETWORK_ERROR':
      return OFFLINE_RETURN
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
    // NT-BH-030: trả khác shop chỉ khi cùng MST; quá hạn đi yêu cầu trả quá hạn có duyệt.
    // NT-BH-070: công tắc trả / đổi khác shop ở Cài đặt bán hàng (BH17) — shop này không nhận → nêu shop bán gốc.
    case 'RETURN_OTHER_SHOP': {
      const cause = field(details, 'cause')
      if (cause === 'CROSS_SHOP_OFF') return crossShopOffNotice(field(details, 'orderBranch'), field(details, 'orderBranchName'))
      return cause === 'TAX_CODE_MISSING'
        ? 'Đơn của shop khác mà chưa khai MST chi nhánh — chỉ hoàn khác shop khi hai shop cùng mã số thuế.'
        : 'Đơn của shop khác mã số thuế — khách mang về hoàn ở shop cùng MST.'
    }
    case 'RETURN_EXPIRED':
      return 'Quá hạn đổi trả: gửi yêu cầu trả quá hạn, chờ kế toán trưởng duyệt rồi mới hoàn.'
    case 'RETURN_APPROVAL_STATE': {
      const status = field(details, 'status')
      if (status === 'rejected') return `Yêu cầu trả quá hạn bị từ chối${field(details, 'rejectReason') ? `: ${field(details, 'rejectReason')}` : ''}.`
      if (status === 'pending') return 'Yêu cầu trả quá hạn chưa được duyệt — chờ kế toán trưởng duyệt.'
      if (status === 'used') return 'Yêu cầu trả quá hạn đã dùng cho phiếu hoàn khác.'
      if (status === 'approved') return 'Đơn đã có yêu cầu trả quá hạn được duyệt — hoàn tất phiếu theo yêu cầu đó.'
      if (status === 'not_late') return 'Đơn còn trong hạn đổi trả — hoàn luôn, không cần duyệt.'
      return null
    }
    case 'RETURN_APPROVAL_MISMATCH':
      return 'Phiếu hoàn khác dòng / số lượng / tình trạng đã duyệt — hoàn đúng nội dung đã duyệt hoặc gửi yêu cầu mới.'
    default:
      return null
  }
}
