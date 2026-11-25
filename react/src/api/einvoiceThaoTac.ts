// [2026-11-25 Võ Hoàng] API thao tác của màn "Kiểm tra gửi thuế" (thay các nút của trang cũ pos-viettel-tax) (đóng góp)
import type { EinvoiceCustomerOverride, EinvoiceItem, EinvoiceReview } from './einvoice'
import type { EinvoicePdf } from './backofficeWp'
import type { components } from './schema'
import { wpRest } from './wpRest'

// REST tgs-pos/v1 (TGS_POS_Einvoice_Thao_Tac_Rest) — mỗi đường chạy ĐÚNG handler AJAX mà trang cũ gọi, trả nguyên `data`:
//   POST {id}/resend · {id}/danger-flags · {id}/recover-no · {id}/replacement · {id}/invoice-date
//   GET  {id}/logs · {id}/bill · return/{id}/bill · return/{id}/pdf · return-adjustment/{queueId} · book-close
//   POST return-adjustment/{queueId}/confirm
// Lỗi của handler → ApiError, `details` = nguyên `data` của AJAX (allow_manual, step, status...). Dev / test: fake trong
// src/mocks/handlers/group-b/wpEinvoiceThaoTac.ts.

type S = components['schemas']
export type EinvoiceActionResult = S['WpEinvoiceActionResult']
export type EinvoiceLogs = S['WpEinvoiceLogs']
export type EinvoiceLogRow = S['WpEinvoiceLogRow']
export type LedgerBill = S['WpLedgerBill']
export type LedgerBillItem = S['WpLedgerBillItem']
export type ReturnBill = S['WpReturnBill']
export type ReturnAdjustment = S['WpReturnAdjustment']
export type BookClose = S['WpBookClose']

/** Review của màn gửi lại: thêm phiếu tách mã Z (plugin trả kèm, màn bán không dùng). */
export type ResendReview = EinvoiceReview & {
  promo_split?: { sale_code?: string; items?: EinvoiceItem[] } | null
  is_promo_split_sale?: boolean
}

export type DangerFlag = { item_id: number; danger_flag: 0 | 1 }

const id = (n: number) => `/einvoice/${n}`

export const einvoiceThaoTac = {
  bookClose: (signal?: AbortSignal) => wpRest<BookClose>('/einvoice/book-close', { signal }),
  review: (saleLedgerId: number) => wpRest<ResendReview>(`${id(saleLedgerId)}/review`),
  dangerFlags: (saleLedgerId: number, flags: DangerFlag[]) =>
    wpRest<EinvoiceActionResult>(`${id(saleLedgerId)}/danger-flags`, { method: 'POST', body: { flags } }),
  resend: (saleLedgerId: number, customer: EinvoiceCustomerOverride, excludedItemIds: number[]) =>
    wpRest<EinvoiceActionResult>(`${id(saleLedgerId)}/resend`, { method: 'POST', body: { customer, excludedItemIds } }),
  recoverNo: (saleLedgerId: number, o: { manualInvoiceNo?: string; compensate?: boolean } = {}) =>
    wpRest<EinvoiceActionResult>(`${id(saleLedgerId)}/recover-no`, { method: 'POST', body: o }),
  replacement: (saleLedgerId: number, replacementInvoiceNo: string, password: string) =>
    wpRest<EinvoiceActionResult>(`${id(saleLedgerId)}/replacement`, { method: 'POST', body: { replacementInvoiceNo, password } }),
  invoiceDate: (saleLedgerId: number, invoiceDate: string, password: string) =>
    wpRest<EinvoiceActionResult>(`${id(saleLedgerId)}/invoice-date`, { method: 'POST', body: { invoiceDate, password } }),
  logs: (saleLedgerId: number) => wpRest<EinvoiceLogs>(`${id(saleLedgerId)}/logs`),
  bill: (saleLedgerId: number) => wpRest<LedgerBill>(`${id(saleLedgerId)}/bill`),
  returnBill: (returnLedgerId: number) => wpRest<ReturnBill>(`/einvoice/return/${returnLedgerId}/bill`),
  adjustmentPdf: (returnLedgerId: number) => wpRest<EinvoicePdf>(`/einvoice/return/${returnLedgerId}/pdf`),
  adjustmentPreview: (queueId: number) => wpRest<ReturnAdjustment>(`/einvoice/return-adjustment/${queueId}`),
  adjustmentConfirm: (queueId: number) => wpRest<ReturnAdjustment>(`/einvoice/return-adjustment/${queueId}/confirm`, { method: 'POST' }),
}
