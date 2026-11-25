// [2026-11-25 Võ Hoàng] API WP của ba màn thay trang cũ: giao dịch thanh toán, kiểm tra gửi thuế, cấu hình QR và bill (đóng góp)
import type { components } from './schema'
import { wpRest } from './wpRest'

// REST tgs_pos (namespace tgs-pos/v1), kiểu sinh từ openapi/pos.yaml (`npm run gen:api`):
//   GET  /payments/transactions          — TGS_POS_Payment_Transactions_Gateway (lõi chung với AJAX tgs_pos_vtb_list_transactions)
//   GET  /einvoice/statuses · {id}/pdf · POST {id}/email-portal — TGS_POS_Einvoice_Rest (chạy handler AJAX của tgs-viettel-invoice)
//   GET / POST /qr-config               — TGS_POS_Qr_Config_Gateway (lõi chung với modal #tgs-qr-config của màn cũ)
// Màn hình gọi qua hook ở api/hooks/wpBackoffice.ts.

type S = components['schemas']
export type PaymentTransaction = S['WpPaymentTransaction']
export type PaymentTransactionsPage = S['WpPaymentTransactionsPage']
export type EinvoiceStatusRow = S['WpEinvoiceStatusRow']
export type EinvoiceStatusList = S['WpEinvoiceStatusList']
export type EinvoicePdf = S['WpEinvoicePdf']
export type QrConfigState = S['WpQrConfigState']
export type QrConfig = S['WpQrConfig']
export type QrBank = S['WpQrBank']
export type QrConfigSaveResult = S['WpQrConfigSaveResult']

export type PaymentQuery = { from: string; to: string; page: number; size: number }
export type EinvoiceStatusQuery = { from: string; to: string }

export const backofficeWp = {
  paymentTransactions: (q: PaymentQuery, signal?: AbortSignal) =>
    wpRest<PaymentTransactionsPage>('/payments/transactions', { query: q, signal }),

  einvoiceStatuses: (q: EinvoiceStatusQuery, signal?: AbortSignal) =>
    wpRest<EinvoiceStatusList>('/einvoice/statuses', { query: q, signal }),
  einvoicePdf: (saleLedgerId: number) => wpRest<EinvoicePdf>(`/einvoice/${saleLedgerId}/pdf`),
  einvoiceEmailPortal: (saleLedgerId: number, emails: string[]) =>
    wpRest<{ message?: string; invoice_no?: string }>(`/einvoice/${saleLedgerId}/email-portal`, { method: 'POST', body: { emails } }),

  qrConfig: (signal?: AbortSignal) => wpRest<QrConfigState>('/qr-config', { signal }),
  /** Multipart, cùng tên ô như modal cũ (qr_image, bill_image, submitter_name…, confirm=1). */
  saveQrConfig: (form: FormData) => wpRest<QrConfigSaveResult>('/qr-config', { method: 'POST', form }),
}
