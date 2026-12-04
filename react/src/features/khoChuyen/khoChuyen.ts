// [2026-11-25 Võ Hoàng] Hàm thuần dùng chung các màn kho: định dạng số / ngày, nhãn trạng thái, lọc nhật ký, dòng Excel (đóng góp)
import type { SheetCell } from '@/shared/excel'
import type { TransferLogRow, TransferReportRow, TransferRequestItem, TransferRequestRow, TransferTicket } from '@/api/khoChuyen'

/** Số lượng (DECIMAL 15,3 ở máy chủ): bỏ phần .000 như trang cũ. */
export function num(value: unknown): string {
  const n = Number(value ?? 0)
  return (Number.isFinite(n) ? n : 0).toLocaleString('vi-VN', { maximumFractionDigits: 3 })
}

/** Tiền như trang cũ: "1.250.000 đ". */
export function money(value: unknown): string {
  const n = Number(value ?? 0)
  return `${(Number.isFinite(n) ? n : 0).toLocaleString('vi-VN', { maximumFractionDigits: 0 })} đ`
}

/** Ngày ISO (giờ máy) cách hôm nay `days` ngày — trang phiếu chuyển kho mặc định lọc ±3 ngày quanh hôm nay. */
export function isoOffset(days: number, now = new Date()): string {
  const d = new Date(now)
  d.setDate(d.getDate() + days)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/** "2026-11-25" / "2026-11-25 10:00:00" → "25/11/2026"; khác khuôn thì giữ nguyên, trống → "—". */
export function dmy(value: unknown): string {
  const raw = String(value ?? '').trim()
  if (!raw) return '—'
  const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})/)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : raw
}

/** "2026-11-25 09:05:01" → "25/11/2026 (09:05:01)" như danh sách đề nghị cũ. */
export function dmyTime(value: unknown): string {
  const raw = String(value ?? '').trim()
  const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/)
  if (!m) return raw
  return `${m[3]}/${m[2]}/${m[1]} (${m[4] ?? '00'}:${m[5] ?? '00'}:${m[6] ?? '00'})`
}

export type Tone = 'warning' | 'success' | 'danger' | 'info' | 'muted'

/** Màu chữ của nhãn trạng thái theo tông máy chủ trả (state_tone của phiếu chuyển kho). */
export function toneClass(tone: string | undefined): string {
  switch (tone) {
    case 'warning':
      return 'border-warning/40 text-warning'
    case 'success':
      return 'border-success/40 text-success'
    case 'danger':
      return 'border-destructive/40 text-destructive'
    case 'info':
      return 'border-primary/40 text-primary'
    default:
      return 'text-muted-foreground'
  }
}

/** "Vĩnh Tường · Kho chính" + mã + vai trò — nơi đối ứng của phiếu. */
export function partnerText(t: Pick<TransferTicket, 'partner_name' | 'partner_code' | 'partner_role'>): string {
  return [t.partner_name, t.partner_code ? `mã ${t.partner_code}` : '', t.partner_role ?? ''].filter(Boolean).join(' · ')
}

export function pageTotals(items: readonly Pick<TransferTicket, 'line_count' | 'total_quantity'>[]) {
  return items.reduce((s, i) => ({ lines: s.lines + Number(i.line_count ?? 0), quantity: s.quantity + Number(i.total_quantity ?? 0) }), { lines: 0, quantity: 0 })
}

// ── Đề nghị chuyển kho ────────────────────────────────────────────────────────────────────────────────────────────────

export const REQUEST_STATUSES: { value: string; label: string; tone: Tone }[] = [
  { value: 'pending', label: 'Chờ duyệt', tone: 'warning' },
  { value: 'approved', label: 'Đã duyệt', tone: 'success' },
  { value: 'rejected', label: 'Từ chối', tone: 'danger' },
  { value: 'cancelled', label: 'Đã hủy', tone: 'danger' },
  { value: 'converted', label: 'Đã chuyển đổi', tone: 'info' },
  { value: 'draft', label: 'Nháp', tone: 'muted' },
]

export function requestStatus(status: unknown): { label: string; tone: Tone } {
  const s = String(status ?? '').toLowerCase()
  const hit = REQUEST_STATUSES.find((x) => x.value === s)
  return hit ? { label: hit.label, tone: hit.tone } : { label: s || 'Không rõ', tone: 'muted' }
}

/** Nơi nhận: chi nhánh HTsoft (mã - tên) nếu có, không thì tên shop nhận. */
export function receiveLabel(row: Pick<TransferRequestRow, 'htsoft_branch_to_code' | 'htsoft_branch_to_name' | 'receive_blog_name'>): string {
  const branch = [row.htsoft_branch_to_code, row.htsoft_branch_to_name].map((v) => String(v ?? '').trim()).filter(Boolean).join(' - ')
  return branch || String(row.receive_blog_name ?? '')
}

export const senderLabel = (row: Pick<TransferRequestRow, 'transfer_blog_name' | 'request_blog_name'>) =>
  String(row.transfer_blog_name || row.request_blog_name || '')

/** Đường màn React tạo / sửa phiếu đề nghị (mở thẳng, ngoài máy bán): /pos/transfer-request-form[?edit_po_id=…]. */
export function requestFormPath(basename: string, editId?: number | string): string {
  const path = `${basename.replace(/\/$/, '')}/transfer-request-form/`
  return editId ? `${path}?edit_po_id=${encodeURIComponent(String(editId))}` : path
}

// ── Nhật ký thay đổi ──────────────────────────────────────────────────────────────────────────────────────────────────

export type LogFilter = 'all' | 'htsoft' | 'shop' | 'alert'
export const LOG_FILTERS: { value: LogFilter; label: string }[] = [
  { value: 'all', label: 'Tất cả' },
  { value: 'htsoft', label: 'Từ HTsoft' },
  { value: 'shop', label: 'Từ Shop' },
  { value: 'alert', label: 'Cần chú ý' },
]

export function logMatches(row: TransferLogRow, filter: LogFilter): boolean {
  if (filter === 'htsoft') return row.actor === 'htsoft'
  if (filter === 'shop') return row.actor === 'shop'
  if (filter === 'alert') return row.tone === 'red' || row.tone === 'amber'
  return true
}

export const DIFF_LABEL: Record<string, string> = {
  qty: 'Đổi số lượng',
  add: 'Thêm dòng',
  remove: 'Bỏ dòng',
  price: 'Đổi đơn giá',
  line_note: 'Đổi ghi chú dòng',
  note: 'Đổi ghi chú phiếu',
  date: 'Đổi ngày chứng từ',
}

/** Một dòng "thay đổi" của nhật ký: [trước, sau] đã định dạng như trang cũ. */
export function diffValues(d: { k?: string; from?: unknown; to?: unknown }): [string, string] {
  const isNum = d.k === 'qty' || d.k === 'price' || d.k === 'add' || d.k === 'remove'
  const fmt = (v: unknown) => (v == null ? '—' : isNum ? num(v) : String(v) || '(trống)')
  return [d.k === 'add' ? '—' : fmt(d.from), d.k === 'remove' ? '0 (bỏ)' : fmt(d.to)]
}

/** Dấu vết HTsoft (nguyên nhân) — chỉ các cặp có giá trị. */
export function traceRows(ht: Record<string, unknown> | undefined): [string, string][] {
  const h = ht ?? {}
  const pairs: [string, unknown][] = [
    ['Ngày chứng từ', h.ngay],
    ['Lần lưu/sửa gần nhất (HTsoft)', h.submited],
    ['Người lưu/sửa (HTsoft)', h.submited_by],
    ['Trạng thái HTsoft', h.approved ? 'Đã duyệt' : h.ngay ? 'Chưa duyệt' : ''],
    ['Duyệt lúc', h.approved_at],
    ['Người duyệt', h.approved_by],
    ['Mốc thay đổi dùng để đồng bộ', h.lastchange],
    ['UPDATEDDATE (HTsoft)', h.updated],
  ]
  return pairs.filter(([, v]) => !!v).map(([k, v]) => [k, String(v)])
}

// ── Excel ─────────────────────────────────────────────────────────────────────────────────────────────────────────────

export function reportSheetRows(rows: readonly TransferReportRow[], from = 1): SheetCell[][] {
  return [
    ['STT', 'Ngày chứng từ', 'Số phiếu', 'Hướng', 'Nơi đối ứng', 'Mã hàng', 'Tên hàng', 'ĐVT CB', 'SL ĐVT CB', 'Đơn giá', 'Thành tiền', 'Chứng từ', 'Lô / HSD', 'Ghi chú', 'Trạng thái'],
    ...rows.map((r, i) => [
      from + i,
      r.ticket_date ?? '',
      r.code,
      r.direction_label ?? '',
      r.partner ?? '',
      r.sku,
      r.name ?? '',
      r.unit ?? '',
      Number(r.quantity ?? 0),
      Number(r.price ?? 0),
      Number(r.amount ?? 0),
      r.document_code || '—',
      reportLot(r) || '—',
      reportNote(r) || '—',
      r.state_label ?? '',
    ]),
  ]
}

export const reportLot = (r: Pick<TransferReportRow, 'exp_date'> & { lot_code?: string }) => [r.lot_code, r.exp_date].filter(Boolean).join(' / ')
export const reportNote = (r: Pick<TransferReportRow, 'ticket_note' | 'item_note'>) => [r.ticket_note, r.item_note].filter(Boolean).join(' · ')

export function requestSheetRows(rows: readonly TransferRequestRow[]): SheetCell[][] {
  return [
    ['STT', 'Mã phiếu', 'Trạng thái', 'Shop gửi', 'Shop nhận', 'SL dòng', 'Tổng SL', 'Ngày tạo'],
    ...rows.map((r, i) => [
      i + 1,
      r.po_code ?? '',
      requestStatus(r.status).label,
      senderLabel(r),
      receiveLabel(r),
      Number(r.total_items ?? 0),
      Number(r.total_quantity ?? 0),
      dmyTime(r.created_at),
    ]),
  ]
}

// [2026-12-04 04:56 PM Võ Hoàng] Excel chi tiết đề nghị bỏ cột "Tồn lúc tạo" (tồn shop gửi) — shop nhận tải về cũng không thấy tồn shop khác (đóng góp)
export function requestItemSheetRows(items: readonly TransferRequestItem[]): SheetCell[][] {
  return [
    ['#', 'SKU', 'Tên sản phẩm', 'ĐVT CB', 'SL ĐVT CB', 'Ghi chú', 'Số lô', 'Hạn dùng'],
    ...items.map((it, i) => [
      i + 1,
      it.product_sku ?? '',
      it.product_name ?? '',
      it.unit ?? '',
      Number(it.quantity ?? 0),
      it.note ?? '',
      it.lot_no ?? '',
      it.exp_date ? dmy(it.exp_date) : '',
    ]),
  ]
}
