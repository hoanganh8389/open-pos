// [2026-11-25 Võ Hoàng] Màn "Kiểm tra gửi thuế" — luật hiển thị lấy y trang cũ (assets/js/pos-viettel-tax.js) (đóng góp)
import type { EinvoiceStatusRow } from '@/api/backofficeWp'
import type { SheetCell } from '@/shared/excel'

const ERROR_STATES = ['error', 'issue_error', 'cqt_error', 'validate_error']
const norm = (v: unknown) => String(v ?? '').toLowerCase()
const flag = (v: unknown) => Number(v ?? 0) === 1

export function stateLabel(state: unknown): string {
  const n = norm(state)
  if (n === 'done') return 'Thành công'
  if (n === 'issued') return 'Đã phát hành'
  if (n === 'pending' || n === 'processing') return 'Đang xử lý'
  if (n === 'blocked') return 'Chờ kế toán'
  if (n === 'unsent') return 'Chưa gửi'
  // Phần hàng trả lại vốn không nằm trên hoá đơn thuế → không phải làm gì.
  if (n === 'skipped') return 'Không cần gửi'
  if (ERROR_STATES.includes(n)) return 'Lỗi'
  return n || 'Chưa rõ'
}

export type Tone = 'ok' | 'warn' | 'error' | 'muted'

export function stateTone(state: unknown): Tone {
  const n = norm(state)
  if (n === 'done') return 'ok'
  if (['issued', 'pending', 'processing', 'blocked'].includes(n)) return 'warn'
  if (ERROR_STATES.includes(n)) return 'error'
  return 'muted'
}

export const TONE_CLASS: Record<Tone, string> = {
  ok: 'text-success',
  warn: 'text-warning',
  error: 'text-destructive',
  muted: 'text-muted-foreground',
}

/** Câu lỗi dễ hiểu cho quầy (đổi mã lỗi Viettel / mạng thành lời). */
export function friendlyError(item: Pick<EinvoiceStatusRow, 'invoice_state' | 'error_message'>, override = ''): string {
  const state = norm(item.invoice_state)
  const raw = String(override || item.error_message || '').trim()
  const text = raw.toLowerCase()
  if (!raw) {
    if (state === 'skipped') return 'Phần hàng trả lại vốn không khai thuế — không cần điều chỉnh.'
    if (state === 'blocked') return 'Cần kiểm tra trạng thái hóa đơn gốc.'
    if (ERROR_STATES.includes(state)) return 'Gửi hóa đơn chưa thành công. Vui lòng kiểm tra và gửi lại.'
    return '-'
  }
  if (text.includes('validate_adjusted_replace_invoice') || text.includes('chưa được cqt chấp nhận')) return 'Hóa đơn gốc chưa được CQT chấp nhận.'
  if (text.includes('invoice_null') || text.includes('không tìm thấy hóa đơn')) return 'Không tìm thấy hóa đơn gốc trên Viettel.'
  if (text.includes('tax_code') || text.includes('mã số thuế') || text.includes('tax code')) return 'Thông tin mã số thuế chưa hợp lệ.'
  if (text.includes('thuế suất') || text.includes('taxpercentage') || text.includes('tax_percentage')) return 'Một số sản phẩm chưa có thuế suất hợp lệ.'
  if (text.includes('curl') || text.includes('tls') || text.includes('ssl') || text.includes('unexpected eof')) return 'Không kết nối được Viettel. Vui lòng thử lại sau hoặc báo quản lý.'
  if (text.includes('timeout') || text.includes('timed out') || text.includes('quá thời gian')) return 'Viettel phản hồi quá chậm. Vui lòng thử lại sau.'
  if (text.includes('401') || text.includes('unauthorized') || text.includes('basic auth')) return 'Tài khoản kết nối Viettel chưa hợp lệ. Vui lòng báo quản lý.'
  if (text.includes('duplicate') || text.includes('đã tồn tại') || text.includes('đã phát hành trước')) return 'Hóa đơn có thể đã được phát hành. Vui lòng kiểm tra trước khi gửi lại.'
  if (text.includes('http 500') || text.includes('http 502') || text.includes('http 503')) return 'Hệ thống Viettel đang gặp sự cố. Vui lòng thử lại sau.'
  if (text.includes('http 403') || text.includes('forbidden')) return 'Tài khoản chưa được phép thực hiện thao tác này. Vui lòng báo quản lý.'
  if (text.includes('http 400') || /\b[A-Z][A-Z0-9_]{3,}\b/.test(raw)) return 'Dữ liệu hóa đơn chưa hợp lệ. Vui lòng kiểm tra lại.'
  return raw
}

/** Đơn có hàng mã Z (toàn đơn hoặc sót vài dòng) → không gửi được, cần xem lại. */
export const isPromoOnlyRow = (i: EinvoiceStatusRow) => flag(i.has_promo_item) || flag(i.is_promo_only) || flag(i.is_promo_split_ticket)
/** Toàn bộ đơn là mã Z — khác với "lọt vài dòng mã Z". */
export const isPromoOnlySale = (i: EinvoiceStatusRow) => flag(i.is_promo_only) || flag(i.is_promo_split_ticket)

export function promoBlockShortLabel(i: EinvoiceStatusRow): string {
  if (!isPromoOnlyRow(i)) return ''
  return isPromoOnlySale(i) ? 'Đơn mã Z — không gửi thuế' : 'Có mã Z — cần xem lại đơn'
}

export function promoBlockMessage(i: EinvoiceStatusRow): string {
  if (!isPromoOnlyRow(i)) return ''
  if (isPromoOnlySale(i)) return 'Đơn toàn hàng mã Z — không phát hành hoá đơn thuế cho phiếu này.'
  const skus = (i.promo_skus ?? []).slice(0, 3).join(', ')
  return `Phát hiện mã hàng đuôi Z trong đơn${skus ? ` (${skus})` : ''} — hàng mã Z phải ở phiếu tách riêng, cần xem lại đơn trước khi gửi.`
}

/** Cột Lỗi: đơn mã Z thì nói thẳng, còn lại câu lỗi dễ hiểu. */
export const errorText = (i: EinvoiceStatusRow) => (isPromoOnlyRow(i) ? promoBlockShortLabel(i) : friendlyError(i))

/** Cột Ghi chú — quan hệ giữa các chứng từ (điều chỉnh cho đơn nào, bill Z nào). */
export function rowNote(i: EinvoiceStatusRow): string {
  if (i.document_type === 'return_adjustment') return i.sale_code ? `Điều chỉnh cho đơn bán ${i.sale_code}` : 'Điều chỉnh giảm do khách trả hàng'
  if (i.promo_split_code) return `Có bill Z xử lý nội bộ: ${i.promo_split_code}`
  return ''
}

export function ageText(i: EinvoiceStatusRow): string {
  if (i.document_type === 'return_adjustment') return '-'
  return flag(i.contains_under24_main_item) ? 'Có SP dưới 24 tháng' : 'Chỉ SP trên 24 tháng'
}

/** Đã phát hành + có số hoá đơn → xem được PDF / gửi email. */
export const canViewPdf = (i: EinvoiceStatusRow) => i.document_type !== 'return_adjustment' && i.invoice_state === 'done' && !!i.invoice_no

/** Dải tổng hợp: đúng ba con số — thành công · chưa gửi · gửi thất bại (phiếu điều chỉnh đang chờ tính là chưa gửi). */
export function taxSummary(items: readonly EinvoiceStatusRow[]): { thanhCong: number; chuaGui: number; thatBai: number } {
  const sum = { thanhCong: 0, chuaGui: 0, thatBai: 0 }
  for (const i of items) {
    const st = norm(i.invoice_state)
    if (st === 'done' || st === 'issued') sum.thanhCong++
    else if (ERROR_STATES.includes(st)) sum.thatBai++
    else sum.chuaGui++
  }
  return sum
}

export type SummaryFilter = '' | 'ok' | 'todo' | 'failed'

/** Bấm chip tổng hợp để lọc nhanh các dòng cùng nhóm (lọc trên máy, không gọi lại máy chủ). */
export function matchSummary(i: EinvoiceStatusRow, f: SummaryFilter): boolean {
  if (!f) return true
  const st = norm(i.invoice_state)
  const ok = st === 'done' || st === 'issued'
  const failed = ERROR_STATES.includes(st)
  return f === 'ok' ? ok : f === 'failed' ? failed : !ok && !failed
}

export const rowTime = (i: EinvoiceStatusRow) => String(i.updated_at || i.created_at || '-')

export function taxSheetRows(items: readonly EinvoiceStatusRow[]): SheetCell[][] {
  return [
    ['STT', 'Loại chứng từ', 'Mã chứng từ', 'Thời gian', 'Trạng thái', 'Số hoá đơn', 'Ghi chú', 'Nhóm tuổi sữa', 'Lỗi'],
    ...items.map((i, n): SheetCell[] => [
      n + 1, i.document_type_label || 'Hóa đơn bán', i.local_ledger_code || '-', rowTime(i), stateLabel(i.invoice_state), i.invoice_no || '',
      rowNote(i), ageText(i), errorText(i),
    ]),
  ]
}

/** Email: bỏ trống, bỏ trùng; trả danh sách hợp lệ hoặc câu báo lỗi (như modal "Gửi email" của màn cũ). */
export function cleanEmails(raw: readonly string[]): { emails: string[]; error?: string } {
  const emails = [...new Set(raw.map((s) => s.trim()).filter(Boolean))]
  if (!emails.length) return { emails, error: 'Nhập ít nhất 1 email.' }
  const bad = emails.filter((e) => !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e))
  return bad.length ? { emails, error: `Email không hợp lệ: ${bad.join(', ')}` } : { emails }
}

/** Nút của hộp chi tiết chứng từ — đúng điều kiện x-show của trang cũ (pos-viettel-tax.php, hộp ledgerDetail). */
export function detailActions(i: EinvoiceStatusRow) {
  const sale = i.document_type !== 'return_adjustment'
  const done = i.invoice_state === 'done'
  const issued = sale && done && !!i.invoice_no
  const noNumber = sale && !done && !i.invoice_no && !isPromoOnlyRow(i)
  return {
    pdf: issued,
    email: issued,
    replacement: issued,
    invoiceDate: issued,
    resend: sale && !done,
    recover: noNumber,
    compensate: noNumber,
    logs: sale,
    adjust: !sale,
    adjustmentPdf: !sale && done,
  }
}

/** Nhãn nút mở phiếu điều chỉnh hoàn hàng theo trạng thái (như trang cũ). */
export function returnActionLabel(i: Pick<EinvoiceStatusRow, 'invoice_state'>): string {
  if (i.invoice_state === 'done') return 'Xem chi tiết'
  if (i.invoice_state === 'error') return 'Kiểm tra & gửi lại'
  if (i.invoice_state === 'blocked') return 'Kiểm tra hóa đơn gốc'
  return 'Xem preview'
}
