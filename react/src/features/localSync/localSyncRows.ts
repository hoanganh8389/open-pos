// [2026-12-31 Võ Hoàng] Màn "Hộp thư và đối soát": chữ hiển thị + phép tính thuần (không gọi mạng) — trạng thái hộp thư, giải thích mã
// đối soát theo sổ tay docs/view-framework/SO-TAY-CHUYEN-SHOP-LOCAL.md §4 (đóng góp)
import type { OutboxItem, OutboxStats, ReconcileIssue, ReconcileReport } from '@/api/localSync'

/** Trạng thái hiển thị: `waiting` không phải trạng thái lưu ở máy chủ — là dòng `pending` đang chờ kế toán (waits > 0 / lỗi chờ). */
export type OutboxView = 'pending' | 'waiting' | 'sending' | 'sent' | 'dead'

const WAIT_PREFIXES = ['UNREACHABLE:', 'PERIOD_LOCKED: ', 'NO_TRANSPORT:']

export function outboxView(item: Pick<OutboxItem, 'status' | 'waits' | 'lastError'>): OutboxView {
  if (item.status !== 'pending') return item.status
  const err = item.lastError ?? ''
  return (item.waits ?? 0) > 0 || WAIT_PREFIXES.some((p) => err.startsWith(p)) ? 'waiting' : 'pending'
}

export const OUTBOX_LABEL: Record<OutboxView, string> = {
  pending: 'Chờ gửi',
  waiting: 'Chờ kế toán',
  sending: 'Đang gửi',
  sent: 'Đã gửi',
  dead: 'Hỏng',
}

/** Nghĩa từng trạng thái (sổ tay §4.1) — chú thích dưới bảng. */
export const OUTBOX_HINT: Record<OutboxView, string> = {
  pending: 'vừa ghi, chờ gửi — thường hết trong vài phút',
  waiting: 'kế toán đang sập / khoá kỳ / chưa có đường gửi; không tính lần thử, tự gửi khi kế toán lên lại',
  sending: 'máy chủ đang gửi',
  sent: 'kế toán đã nhận',
  dead: 'kế toán từ chối hẳn — xem lý do, sửa rồi bấm Gửi lại',
}

export type Tone = 'bad' | 'warn' | 'good' | 'muted'
export const OUTBOX_TONE: Record<OutboxView, Tone> = { pending: 'muted', waiting: 'warn', sending: 'muted', sent: 'good', dead: 'bad' }

/** Lý do dễ đọc: bỏ tiền tố máy của lỗi chờ, giữ câu kế toán / website trả. */
export function outboxReason(item: Pick<OutboxItem, 'lastError'>): string {
  const err = (item.lastError ?? '').trim()
  if (!err) return ''
  if (err.startsWith('UNREACHABLE:')) return `Không gọi được kế toán — ${err.slice('UNREACHABLE:'.length).trim()}`
  if (err.startsWith('PERIOD_LOCKED: ')) return `Kỳ kế toán đã khoá — ${err.slice('PERIOD_LOCKED: '.length).trim()}`
  if (err.startsWith('NO_TRANSPORT:')) return 'Chưa có đường gửi kế toán (plugin cầu nối chưa bật)'
  // [2026-12-31 Võ Hoàng] kế toán trả 403: dòng hỏng ngay, máy chủ đã ghi câu tiếng Việt sau tiền tố (đóng góp)
  if (err.startsWith('FORBIDDEN: ')) return `Thiếu quyền — ${err.slice('FORBIDDEN: '.length).trim()}`
  return err
}

/** Số dòng theo trạng thái hiển thị: `waiting` đếm trong danh sách (máy chủ gộp nó vào `pending`). */
export function outboxCounts(stats: OutboxStats | undefined, items: readonly OutboxItem[]): Record<OutboxView, number> {
  const waiting = items.filter((i) => outboxView(i) === 'waiting').length
  const pending = stats?.pending ?? items.filter((i) => i.status === 'pending').length
  return {
    pending: Math.max(0, pending - waiting),
    waiting,
    sending: stats?.sending ?? 0,
    sent: stats?.sent ?? 0,
    dead: stats?.dead ?? 0,
  }
}

/* ------------------------------------------------------------------ */
/* Đối soát đêm                                                        */
/* ------------------------------------------------------------------ */

export type Level = 'error' | 'warning' | 'info'
export type CodeInfo = { label: string; level: Level; meaning: string; action: string }

/**
 * Mã đối soát → chữ cho quản lý (sổ tay §4.2). `info` = chỉ báo cáo, không làm đối soát hỏng — khớp danh sách loại trừ ở máy chủ
 * (TGS_POS_Local_Reconcile::check: unused_codes, code_no_order, offline_flag_ignored).
 */
export const CODE_INFO: Record<string, CodeInfo> = {
  duplicate_code: { label: 'Trùng số bill', level: 'error', meaning: 'một số bill dùng cho 2 đơn', action: 'Lỗi nặng: dừng, báo kỹ thuật ngay.' },
  missing_ledger: { label: 'Đơn thiếu sổ', level: 'error', meaning: 'đơn có trong website nhưng thiếu sổ đơn', action: 'Báo kỹ thuật.' },
  orphan_ledger: { label: 'Sổ không có đơn', level: 'error', meaning: 'sổ đơn có mà website không có đơn', action: 'Báo kỹ thuật.' },
  ketoan_code: { label: 'Đơn mang số kế toán', level: 'error', meaning: 'đơn website mang số kiểu kế toán (BH/TL…)', action: 'Báo kỹ thuật.' },
  missing_outbox: { label: 'Đơn chưa vào hộp thư', level: 'error', meaning: 'đơn chưa có dòng hộp thư → kế toán sẽ không nhận', action: 'Báo kỹ thuật.' },
  fallback_missing_outbox: { label: 'Đơn mất mạng thiếu hộp thư', level: 'error', meaning: 'đơn mất mạng gửi bù mà thiếu dòng hộp thư', action: 'Báo kỹ thuật.' },
  outbox_forbidden: {
    label: 'Kế toán từ chối: thiếu quyền', level: 'error',
    meaning: 'kế toán trả 403 — tài khoản gửi đơn của cầu nối thiếu quyền (vd chi nhánh ngoài phạm vi); website không thử lại nữa',
    action: 'Nhờ quản trị kế toán cấp quyền gửi đơn / phạm vi chi nhánh cho tài khoản cầu nối, rồi bấm Gửi lại ở bảng hộp thư.',
  },
  outbox_dead: { label: 'Hộp thư hỏng', level: 'error', meaning: 'kế toán từ chối hẳn', action: 'Xem lý do ở bảng hộp thư, sửa rồi bấm Gửi lại.' },
  code_mismatch: { label: 'Số kế toán khác số website', level: 'error', meaning: 'số bill trên đơn khác số đã giữ', action: 'Báo kỹ thuật.' },
  promo_use_missing: { label: 'Thiếu phiếu đếm lượt KM', level: 'error', meaning: 'đơn có khuyến mãi mà thiếu phiếu đếm lượt', action: 'Báo kỹ thuật.' },
  promo_limit_over: { label: 'Vượt hạn mức KM', level: 'error', meaning: 'số lượt khuyến mãi vượt hạn mức', action: 'Báo người lập CTKM.' },
  promo_quota_over: { label: 'Vượt hạn mức số lượng KM', level: 'error', meaning: 'hạn mức số lượng quà / hàng giảm bị vượt', action: 'Báo người lập CTKM.' },
  promo_customer_over: { label: 'Khách vượt lượt KM', level: 'error', meaning: 'khách đã dùng vượt lượt khuyến mãi', action: 'Báo người lập CTKM.' },
  outbox_stale: { label: 'Hộp thư chờ lâu', level: 'warning', meaning: 'dòng hộp thư chờ quá lâu (trên 24 giờ)', action: 'Xem kế toán có sống không, bấm Gửi ngay.' },
  outbox_period_locked: { label: 'Kỳ kế toán đã khoá', level: 'warning', meaning: 'kỳ kế toán đã khoá, đơn không vào được', action: 'Kế toán mở kỳ hoặc quyết hướng xử lý.' },
  promo_limit_gap: { label: 'Lệch lượt KM', level: 'warning', meaning: 'số lượt khuyến mãi website lệch kế toán', action: 'Báo người lập CTKM.' },
  promo_quota_gap: { label: 'Lệch hạn mức số lượng KM', level: 'warning', meaning: 'hạn mức số lượng quà / hàng giảm lệch kế toán', action: 'Báo người lập CTKM.' },
  promo_customer_unchecked: { label: 'Chưa kiểm được lượt theo khách', level: 'warning', meaning: 'lúc bán không hỏi được kế toán lượt theo khách', action: 'Báo người lập CTKM.' },
  offline_flag_rejected: {
    label: 'Dấu "bán mất mạng" bị từ chối', level: 'warning',
    meaning: 'đơn gắn "bán mất mạng" nhưng máy lại có gọi website quanh giờ bán; website kiểm chặt như đơn có mạng và từ chối đơn',
    action: 'Xem có phải thu ngân giả mất mạng không.',
  },
  offline_review: { label: 'Đơn mất mạng cần xem', level: 'warning', meaning: 'đơn mất mạng gửi bù bị lệch (giá / quyền / khuyến mãi / tồn / số)', action: 'Quản lý xem lại đơn.' },
  bh10_oversold: {
    label: 'Phiếu BH10 bán quá tồn', level: 'warning',
    meaning: 'phiếu bán BH10 lập ở kế toán (lúc website sập) chép về mà bán nhiều hơn tồn website — vẫn ghi, tồn ra âm',
    action: 'Kiểm hàng thực tế của mã ở kho đó, điều chỉnh / nhập bù nếu cần, rồi bấm "Đã xem".',
  },
  qr_waiting: { label: 'Đơn QR chờ tiền', level: 'warning', meaning: 'đơn QR còn chờ tiền về', action: 'Kiểm tiền về, chốt hoặc huỷ đơn.' },
  qr_manual: { label: 'QR xác nhận tay', level: 'warning', meaning: 'đơn QR xác nhận tay, chưa đối chiếu sao kê', action: 'Đối chiếu sao kê ngân hàng.' },
  offline_flag_ignored: {
    label: 'Dấu "bán mất mạng" không dùng', level: 'info',
    meaning: 'đơn gắn "bán mất mạng" mà máy vẫn gọi website được (thường là mất mạng thật dưới 2 phút); website kiểm như đơn có mạng và đã nhận đơn',
    action: 'Chỉ báo cáo, không phải lỗi.',
  },
  code_no_order: { label: 'Số bill bỏ trống', level: 'info', meaning: 'số đã ghi cho một đơn nhưng đơn không ghi được và máy không gửi lại', action: 'Chỉ báo cáo ("Số bill bị thiếu"), không phải lỗi.' },
  unused_codes: { label: 'Số bill giữ chưa dùng', level: 'info', meaning: 'số bill đã giữ cho máy nhưng chưa dùng', action: 'Không phải lỗi; nhiều quá là do nhiều trình duyệt mới.' },
}

export const LEVEL_LABEL: Record<Level, string> = { error: 'Lỗi', warning: 'Cảnh báo', info: 'Chỉ báo cáo' }
const LEVEL_ORDER: Record<Level, number> = { error: 0, warning: 1, info: 2 }

export function codeInfo(code: string): CodeInfo {
  return CODE_INFO[code] ?? { label: code, level: 'warning', meaning: 'mã mới chưa có trong sổ tay', action: 'Báo kỹ thuật.' }
}

export type IssueGroup = { code: string; info: CodeInfo; rows: ReconcileIssue[]; count: number }

/** Mã có dòng, xếp lỗi → cảnh báo → chỉ báo cáo, cùng mức theo nhiều dòng trước. `count` lấy số đếm máy chủ (danh sách có thể bị cắt). */
export function issueGroups(report: ReconcileReport | null | undefined): IssueGroup[] {
  if (!report) return []
  const groups = Object.entries(report.issues ?? {})
    .filter(([, rows]) => Array.isArray(rows) && rows.length > 0)
    .map(([code, rows]) => {
      const counted = report.counts?.[code]
      return { code, info: codeInfo(code), rows, count: typeof counted === 'number' ? counted : rows.length }
    })
  return groups.sort((a, b) => LEVEL_ORDER[a.info.level] - LEVEL_ORDER[b.info.level] || b.count - a.count || a.code.localeCompare(b.code))
}

const FIELD_LABEL: Record<string, string> = {
  orderId: 'Mã đơn', ledgerId: 'Sổ', outboxId: 'Dòng hộp thư', attempts: 'Lần thử', error: 'Lỗi', count: 'Số lần', deviceId: 'Máy',
  offlineAt: 'Giờ mất mạng', reason: 'Lý do', outcome: 'Kết quả', usedAt: 'Dùng lúc', total: 'Tổng', amount: 'Số tiền', by: 'Người',
  at: 'Lúc', businessDate: 'Ngày bán', sku: 'Mã hàng', warehouse: 'Kho', sold: 'Bán', available: 'Còn',
}
const REF_KEYS = ['code', 'refCode', 'orderId', 'sku'] as const
const HIDDEN = new Set(['reviewId', 'productName', 'status', 'seenAt', 'seenBy', 'detectedAt', 'stockAfter'])

/** Một dòng lệch → { ref: mã nhận diện (số bill / mã đơn / mã hàng), detail: các trường còn lại "Nhãn: giá trị" }. */
export function issueSummary(row: ReconcileIssue): { ref: string; detail: string } {
  const refKey = REF_KEYS.find((k) => row[k] !== undefined && row[k] !== null && row[k] !== '')
  const ref = refKey ? String(row[refKey]) : ''
  const detail = Object.entries(row)
    .filter(([k, v]) => k !== refKey && !HIDDEN.has(k) && v !== null && v !== undefined && v !== '' && typeof v !== 'object')
    .map(([k, v]) => `${FIELD_LABEL[k] ?? k}: ${String(v)}`)
    .join(' · ')
  return { ref, detail }
}

/** "dd/mm/yyyy HH:MM" theo giờ máy từ chuỗi ISO / "Y-m-d H:i:s" (giờ site); trống / sai → ''. */
export function shortTime(value: string | null | undefined): string {
  if (!value) return ''
  const d = new Date(/[zZ]|[+-]\d\d:?\d\d$/.test(value) || !/^\d{4}-\d\d-\d\d \d/.test(value) ? value : value.replace(' ', 'T'))
  if (Number.isNaN(d.getTime())) return ''
  const p = (n: number) => String(n).padStart(2, '0')
  return `${p(d.getDate())}/${p(d.getMonth() + 1)}/${d.getFullYear()} ${p(d.getHours())}:${p(d.getMinutes())}`
}

/** "yyyy-mm-dd" → "dd/mm/yyyy". */
export function shortDate(value: string | null | undefined): string {
  const m = /^(\d{4})-(\d\d)-(\d\d)/.exec(value ?? '')
  return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
}

export const qty = (n: number) => n.toLocaleString('vi-VN', { maximumFractionDigits: 4 })
