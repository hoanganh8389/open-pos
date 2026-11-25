// [2026-11-25 Võ Hoàng] Màn "Quản lý giao dịch thanh toán" — luật hiển thị lấy y trang cũ (pos-vietinbank-transactions.js) (đóng góp)
import type { PaymentTransaction } from '@/api/backofficeWp'
import type { SheetCell } from '@/shared/excel'

export const PAGE_SIZES = [10, 20, 50, 100] as const

/** Trạng thái VietinBank: "00" = thành công, mã khác = thất bại (hiện mã lỗi). */
export function vtbStatus(raw: unknown): { label: string; tone: 'ok' | 'error' | 'none'; title?: string } {
  const code = String(raw ?? '').trim()
  if (code === '00') return { label: 'Thành công', tone: 'ok' }
  if (code === '') return { label: '', tone: 'none' }
  return { label: code, tone: 'error', title: `Mã lỗi: ${code}` }
}

/** Số tiền nguyên khuôn ngân hàng (chuỗi / số) → số; không đọc được → 0. */
export function amountOf(raw: unknown): number {
  const n = parseInt(String(raw ?? ''), 10)
  return Number.isFinite(n) ? n : 0
}

/** Cách màn cũ in số tiền: số dương → 1.234.567; còn lại in nguyên chữ ngân hàng trả. */
export function amountText(raw: unknown): string {
  const n = parseInt(String(raw ?? ''), 10)
  return !Number.isFinite(n) || n <= 0 ? String(raw ?? '') : n.toLocaleString('vi-VN')
}

/** Tổng tiền các dòng đang xem (chân bảng). */
export const pageTotal = (rows: readonly PaymentTransaction[]) => rows.reduce((s, r) => s + amountOf(r.amount), 0)

/** Trang chi tiết giao dịch trên cổng merchant VietinBank (nút "Chi tiết"). */
export function transactionDetailUrl(id: unknown): string {
  return `https://map.vietinbank.vn/trx-mgmt/ma/transaction-management/payment-transactions/${encodeURIComponent(String(id ?? ''))}`
}

export const pageCount = (total: number, size: number) => Math.max(1, Math.ceil(Math.max(0, total) / Math.max(1, size)))

/**
 * Nút phân trang như màn cũ: «  ‹  [1 …]  5 trang quanh trang đang xem  [… N]  ›  ». Trả số trang (đếm từ 0) hoặc 'gap'.
 * Chỉ một trang → rỗng (ẩn thanh phân trang). Khác màn cũ một chỗ: trang cuối luôn có nút (màn cũ để sót khi cửa sổ chạm trang cuối).
 */
export function pageWindow(current: number, total: number, size: number): (number | 'gap')[] {
  const pages = pageCount(total, size)
  if (total <= 0 || pages <= 1) return []
  const windowSize = 5
  let start = Math.max(0, current - Math.floor(windowSize / 2))
  const end = Math.min(pages - 1, start + windowSize - 1)
  start = Math.max(0, end - windowSize + 1)
  const out: (number | 'gap')[] = []
  if (start > 0) {
    out.push(0)
    if (start > 1) out.push('gap')
  }
  for (let p = start; p <= end; p++) out.push(p)
  if (end < pages - 1) {
    if (end < pages - 2) out.push('gap')
    out.push(pages - 1)
  }
  return out
}

const s = (v: unknown) => String(v ?? '')

/** Bảng Excel: đúng các cột của màn (STT + 11 cột, bỏ nút Chi tiết) + dòng tổng. */
export function transactionSheetRows(rows: readonly PaymentTransaction[]): SheetCell[][] {
  return [
    ['STT', 'Thời gian giao dịch', 'Số tiền', 'Mã giao dịch', 'Thông tin khách hàng', 'Số TK / Số thẻ', 'Mã định danh tài khoản', 'Tên Chi nhánh', 'Tên Điểm bán', 'Phương thức', 'Nội dung giao dịch', 'Trạng thái'],
    ...rows.map((r, i): SheetCell[] => [
      i + 1, s(r.tranTime), amountOf(r.amount), s(r.transactionNumber), s(r.reqCardName), s(r.reqCardNo), s(r.virtualAccount),
      s(r.branchInfoName), s(r.terminalInfoName), s(r.methodInfoName), s(r.transactionDescription), vtbStatus(r.status).label,
    ]),
    [rows.length, 'Tổng', pageTotal(rows), '', '', '', '', '', '', '', '', ''],
  ]
}
