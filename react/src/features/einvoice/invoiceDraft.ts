// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: hằng + hàm của hộp "Thông tin hoá đơn (nháp)" (InvoiceDraftDialog) (đóng góp)
import type { CartCustomer, TabInvoiceDraft } from '@/features/cart/cartLogic'

export const INVOICE_DRAFT_HINT = 'Thông tin hoá đơn (nháp) — kế toán phát hành'

export type InvoiceDraftValues = Record<keyof TabInvoiceDraft, string>

/** Giá trị mở hộp: nháp đã ghi; chưa có thì lấy sẵn từ khách đang chọn (MST, công ty, địa chỉ, email, tên). */
export function invoiceDraftValues(draft: TabInvoiceDraft | undefined, customer: CartCustomer | undefined): InvoiceDraftValues {
  const src: TabInvoiceDraft = draft ?? { taxCode: customer?.taxCode, companyName: customer?.companyName, address: customer?.address, email: customer?.email, name: customer?.name }
  return { taxCode: src.taxCode ?? '', companyName: src.companyName ?? '', address: src.address ?? '', email: src.email ?? '', name: src.name ?? '' }
}

/** Một dòng tóm tắt nháp (tiêu đề nút). */
export function invoiceDraftSummary(d: TabInvoiceDraft | undefined): string {
  if (!d) return ''
  return [d.taxCode && `MST ${d.taxCode}`, d.companyName ?? d.name, d.address, d.email].filter(Boolean).join(' · ')
}

