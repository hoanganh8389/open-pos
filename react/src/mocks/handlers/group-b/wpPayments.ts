// [2026-11-25 Võ Hoàng] Giả REST WP của ba màn thay trang cũ: giao dịch thanh toán, kiểm tra gửi thuế, cấu hình QR và bill (đóng góp)
import { HttpResponse, http } from 'msw'
import type { EinvoiceStatusRow, PaymentTransaction, QrBank, QrConfig } from '@/api/backofficeWp'
import { wpRestUrl } from '@/api/wpRest'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_Payment_Transactions_Gateway, TGS_POS_Einvoice_Rest, TGS_POS_Qr_Config_Gateway).
// Khuôn REST của WP: thành công trả thẳng đối tượng; lỗi { code, message, data: { status, details } }. Chạy WP thật thì để
// `wpBackoffice` trong VITE_API_REAL.

const wpError = (status: number, code: string, message: string, details?: unknown) =>
  HttpResponse.json({ code, message, data: { status, ...(details === undefined ? {} : { details }) } }, { status })

// ── Giao dịch VietinBank: 57 giao dịch giả mỗi khoảng ngày, mới nhất trước ─────────────────────────────────────────────
const TXN_COUNT = 57

function fakeTransaction(day: string, n: number): PaymentTransaction {
  const [y, m, d] = day.split('-')
  const minutes = 21 * 60 - n * 9
  const hh = String(Math.floor(minutes / 60)).padStart(2, '0')
  const mm = String(minutes % 60).padStart(2, '0')
  return {
    id: `TXN${y}${m}${d}${String(n).padStart(4, '0')}`,
    tranTime: `${d}/${m}/${y} ${hh}:${mm}:00`,
    amount: String(50_000 + ((n * 37_000) % 900_000)),
    transactionNumber: `FT${y}${m}${d}${String(9000 + n)}`,
    reqCardName: n % 4 === 0 ? 'NGUYEN VAN A' : 'TRAN THI B',
    reqCardNo: `9704******${String(1000 + n).slice(-4)}`,
    virtualAccount: `TGS${String(n).padStart(6, '0')}`,
    branchInfoName: 'CN Hà Nội',
    terminalInfoName: 'Thế Giới Sữa (giả)',
    methodInfoName: 'VietQR',
    transactionDescription: `TT QR 26002BT${String(10000 + n)} TGSSHOP2`,
    status: n % 13 === 5 ? '68' : '00',
  }
}

// ── Danh sách gửi thuế: vài chứng từ đủ trạng thái ─────────────────────────────────────────────────────────────────────
function taxRows(day: string): EinvoiceStatusRow[] {
  const at = (h: string) => `${day} ${h}`
  const base = { document_type: 'sale' as const, document_type_label: 'Hóa đơn bán', contains_under24_main_item: 0, is_promo_only: 0, is_promo_split_ticket: 0, has_promo_item: 0, promo_skus: [] as string[], promo_split_code: '', error_message: '', invoice_no: '', replaced_from_no: '', total_before_tax: 0, total_tax_amount: 0, total_after_tax: 0 }
  return [
    { ...base, row_key: 'sale:9101', sale_ledger_id: 9101, local_ledger_code: '26002BT10101', sale_code: '26002BT10101', invoice_state: 'done', invoice_no: 'C26MPT00123', total_before_tax: 185185, total_tax_amount: 14815, total_after_tax: 200000, updated_at: at('09:12:00'), created_at: at('09:10:00') },
    { ...base, row_key: 'sale:9102', sale_ledger_id: 9102, local_ledger_code: '26002BT10102', sale_code: '26002BT10102', invoice_state: 'done', invoice_no: 'C26MPT00124', promo_split_code: '26002BT10102Z', contains_under24_main_item: 1, updated_at: at('10:01:00'), created_at: at('10:00:00') },
    { ...base, row_key: 'sale:9103', sale_ledger_id: 9103, local_ledger_code: '26002BT10103', sale_code: '26002BT10103', invoice_state: 'unsent', updated_at: at('11:30:00'), created_at: at('11:30:00') },
    { ...base, row_key: 'sale:9104', sale_ledger_id: 9104, local_ledger_code: '26002BT10104', sale_code: '26002BT10104', invoice_state: 'cqt_error', invoice_no: 'C26MPT00125', error_message: 'Đã phát hành nhưng gửi cơ quan thuế lỗi — cần gửi lại.', updated_at: at('13:05:00'), created_at: at('13:04:00') },
    { ...base, row_key: 'sale:9105', sale_ledger_id: 9105, local_ledger_code: '26002BT10105', sale_code: '26002BT10105', invoice_state: 'issue_error', error_message: 'cURL error 28: Operation timed out', updated_at: at('14:20:00'), created_at: at('14:19:00') },
    { ...base, row_key: 'return:77', queue_id: 77, return_ledger_id: 8801, sale_ledger_id: 9101, local_ledger_code: 'PHH-85075817', sale_code: '26002BT10101', document_type: 'return_adjustment', document_type_label: 'Điều chỉnh giảm', invoice_state: 'blocked', updated_at: at('15:00:00'), created_at: at('15:00:00') },
  ]
}

/** Gửi email đa địa chỉ đã nhận (test đọc). */
export const sentPortalEmails: { saleLedgerId: number; emails: string[] }[] = []

// ── Cấu hình QR ────────────────────────────────────────────────────────────────────────────────────────────────────────
const BANKS: QrBank[] = [
  { bin: '970415', code: 'ICB', name: 'VietinBank' },
  { bin: '970436', code: 'VCB', name: 'Vietcombank' },
  { bin: '970418', code: 'BIDV', name: 'BIDV' },
]
const EMPTY_QR: QrConfig = {
  qr_image_url: '', bill_image_url: '', bill_shop_name: '', bill_address: '', bill_phone: '', bank_bin: '', bank_code: '', bank_name: '',
  account_number: '', account_holder: '', submitter_name: '', submitter_role: '', contact_phone: '', shop_note: '', submitted_by_name: '',
  submitted_at: '', submit_count: 0,
}
let qr: QrConfig = { ...EMPTY_QR }

export function resetWpPaymentsMock() {
  qr = { ...EMPTY_QR }
  sentPortalEmails.length = 0
}

function qrMissing(c: QrConfig): Record<string, string> {
  const m: Record<string, string> = {}
  if (!c.qr_image_url) m.qr_image = 'Ảnh mã QR'
  if (!c.bill_image_url) m.bill_image = 'Ảnh phiếu bán hàng'
  if (!c.submitter_name) m.submitter_name = 'Họ tên người điền'
  if (!c.contact_phone) m.contact_phone = 'Số điện thoại người điền'
  if (!c.submitter_role) m.submitter_role = 'Chức vụ tại cửa hàng'
  return m
}

const qrState = () => {
  const missing = qrMissing(qr)
  return { config: qr, missing, configured: Object.keys(missing).length === 0, bankAccounts: { ok: true, count: 1, message: '' }, canEdit: true, banks: BANKS, shopName: 'Shop thử (giả)' }
}

const str = (fd: FormData, k: string) => (typeof fd.get(k) === 'string' ? String(fd.get(k)).trim() : '')

export const wpPaymentsHandlers = [
  http.get(wpRestUrl('/payments/transactions'), ({ request }) => {
    const u = new URL(request.url)
    const from = u.searchParams.get('from') ?? ''
    const to = u.searchParams.get('to') ?? ''
    const page = Number(u.searchParams.get('page') ?? 0)
    const size = Number(u.searchParams.get('size') ?? 50)
    if (!/^\d{4}-\d{2}-\d{2}$/.test(from) || !/^\d{4}-\d{2}-\d{2}$/.test(to)) return wpError(422, 'invalid_date', 'Ngày phải theo định dạng dd/MM/yyyy hoặc yyyy-MM-dd.')
    if (from > to) return wpError(422, 'invalid_range', '"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".')
    if (size > 100 || size < 1) return wpError(400, 'rest_invalid_param', 'Tham số không hợp lệ: size')
    const all = Array.from({ length: TXN_COUNT }, (_, n) => fakeTransaction(to, n))
    return HttpResponse.json({ rows: all.slice(page * size, page * size + size), total: TXN_COUNT, page, size })
  }),

  http.get(wpRestUrl('/einvoice/statuses'), ({ request }) => {
    const u = new URL(request.url)
    const to = u.searchParams.get('to') || new Date().toISOString().slice(0, 10)
    const items = taxRows(to)
    return HttpResponse.json({ items, age_counts: { all: items.length, under24: 1, over24: items.length - 1 }, status_counts: { all: items.length } })
  }),

  http.get(wpRestUrl('/einvoice/:id/pdf'), ({ params }) => {
    const row = taxRows('2026-01-01').find((r) => r.sale_ledger_id === Number(params.id) && r.document_type === 'sale')
    if (!row) return wpError(404, 'einvoice_failed', 'Không tìm thấy hóa đơn Viettel của đơn này.', { message: 'Không tìm thấy hóa đơn Viettel của đơn này.' })
    if (row.invoice_state !== 'done') return wpError(400, 'einvoice_failed', 'Chỉ xem PDF cho hóa đơn đã gửi CQT thành công.', { message: 'Chỉ xem PDF cho hóa đơn đã gửi CQT thành công.' })
    return HttpResponse.json({ message: 'Đã lấy file PDF hóa đơn thành công.', sale_ledger_id: row.sale_ledger_id, invoice_no: row.invoice_no, file_name: `0101234567-${row.invoice_no}.pdf`, mime_type: 'application/pdf', file_bytes_base64: btoa('%PDF-1.4\n% gia\n') })
  }),

  http.post(wpRestUrl('/einvoice/:id/email-portal'), async ({ request, params }) => {
    const b = (await request.json().catch(() => null)) as { emails?: string[] } | null
    const emails = (b?.emails ?? []).filter((e) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e))
    if (!emails.length) return wpError(422, 'invalid', 'Nhập ít nhất 1 email hợp lệ.', { field: 'emails' })
    sentPortalEmails.push({ saleLedgerId: Number(params.id), emails })
    return HttpResponse.json({ message: `Đã gửi hóa đơn tới ${emails.join(', ')}.` })
  }),

  http.get(wpRestUrl('/qr-config'), () => HttpResponse.json(qrState())),

  http.post(wpRestUrl('/qr-config'), async ({ request }) => {
    const fd = await request.formData()
    const next: QrConfig = { ...qr }
    for (const k of ['submitter_name', 'contact_phone', 'submitter_role', 'bill_shop_name', 'bill_address', 'bill_phone', 'account_number', 'account_holder', 'shop_note'] as const) next[k] = str(fd, k)
    const bank = BANKS.find((x) => x.bin === str(fd, 'bank_pick'))
    next.bank_bin = bank?.bin ?? ''
    next.bank_code = bank?.code ?? ''
    next.bank_name = bank?.name ?? ''
    for (const [field, key] of [['qr_image', 'qr_image_url'], ['bill_image', 'bill_image_url']] as const) {
      const f = fd.get(field)
      if (f && typeof f !== 'string') next[key] = `https://example.invalid/uploads/${encodeURIComponent(f.name)}`
    }
    const missing = Object.values(qrMissing(next)).map((s) => s.toLowerCase())
    if (missing.length) return wpError(422, 'missing', `Còn thiếu: ${missing.join(', ')}.`)
    if (str(fd, 'confirm') !== '1') return wpError(422, 'not_confirmed', 'Vui lòng tích vào ô cam kết các thông tin trên là đúng.')
    next.submitted_by_name = 'Nhân viên giả'
    next.submitted_at = '2026-11-25 09:00:00'
    next.submit_count = (qr.submit_count ?? 0) + 1
    qr = next
    return HttpResponse.json({ message: 'Đã gửi đủ thông tin. Cảm ơn cửa hàng!', qr_image_url: qr.qr_image_url, bill_image_url: qr.bill_image_url, submitted_by: qr.submitter_name, submitted_at: '09:00 25/11/2026', ...qrState() })
  }),
]
