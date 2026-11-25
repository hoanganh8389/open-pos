// [2026-11-25 Võ Hoàng] Hàm thuần của hai màn quỹ (sổ quỹ két, phiếu chuyển tiền) — giữ đúng luật của trang cũ (đóng góp)
import type { SheetCell } from '@/shared/excel'
import type { CashFundEntry, CashFundState, CashTransferBank, CashTransferBranch } from './api'

/** Số tiền kiểu trang cũ: làm tròn, chấm nghìn (12.000). */
export const fmtMoney = (v: unknown) => Math.round(Number(v) || 0).toLocaleString('vi-VN')

/** Ô tiền gõ tay: bỏ mọi ký tự không phải số (như quyParseAmount / ct-amount của trang cũ). */
export const parseAmount = (v: string) => Number(String(v || '').replace(/\D/g, '')) || 0

/** Hiện lại ô tiền khi gõ: 1500000 → "1.500.000", rỗng khi 0. */
export const formatAmountInput = (v: string) => {
  const n = parseAmount(v)
  return n ? n.toLocaleString('vi-VN') : ''
}

/** 2026-11-25 → 25/11/2026 (chuỗi lạ giữ nguyên). */
export function vnDate(v: string | undefined | null): string {
  const p = String(v || '').split('-')
  return p.length === 3 ? `${p[2]}/${p[1]}/${p[0]}` : String(v || '')
}

function shiftDays(ymd: string, days: number): string {
  const d = new Date(`${ymd}T00:00:00`)
  d.setDate(d.getDate() + days)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

/** Nút chọn nhanh "Hôm nay" / "7 ngày" / "30 ngày" — tính lùi từ hôm nay (ngày máy chủ), như quyQuickRange. */
export function quickRange(kind: 'today' | '7' | '30', today: string) {
  const days = kind === '7' ? 6 : kind === '30' ? 29 : 0
  return { from: shiftDays(today, -days), to: today }
}

/** Chọn "từ ngày" vượt "đến ngày" thì kéo "đến ngày" theo (như quyOnRangeChanged), không để máy chủ tự cắt. */
export function fixRange(from: string, to: string) {
  return from && to && from > to ? { from, to: from } : { from, to }
}

/** Kiểm trước khi ghi sổ (máy chủ vẫn kiểm lại) — cùng câu với trang cũ. */
export function entryProblem(amount: number): string {
  if (amount <= 0) return 'Nhập số tiền lớn hơn 0.'
  // Tờ nhỏ nhất còn lưu hành là 1.000đ nên tiền đếm trong két luôn chia hết cho 1.000.
  if (amount % 1000 !== 0) return `Tiền mặt phải chia hết cho 1.000. Số ${amount.toLocaleString('vi-VN')} có lẻ — kiểm tra lại.`
  return ''
}

/** Nhắc chỗ dễ ghi trùng (như quyUpdateEntryHint). */
export function entryHint(type: string): string {
  if (type === 'opening_cash') return 'Chỉ nhập tiền bán các NGÀY TRƯỚC còn trong két. Doanh thu tiền mặt hôm nay hệ thống đã tự cộng rồi.'
  if (type === 'bank_deposit') return 'Nếu bạn đã tạo phiếu Chuyển quỹ cho khoản này thì quỹ đã tự trừ — không cần ghi thêm ở đây.'
  return ''
}

export const isOut = (direction: number | string) => Number(direction) === 2

/** Nút cộng nhanh số tiền ở modal ghi sổ. */
export const AMOUNT_PRESETS = [100_000, 500_000, 1_000_000, 5_000_000]

/** Bảng Excel một trang, ba phần như file .xls trang cũ (sổ theo ngày cũ → mới, lịch sử quỹ, phiếu chuyển quỹ). */
export function fundSheetRows(s: CashFundState, shopName: string, exportedBy = ''): SheetCell[][] {
  const rows: SheetCell[][] = [
    [`SỔ QUỸ TIỀN MẶT — ${shopName}`],
    [`Kỳ: ${vnDate(s.from)} đến ${vnDate(s.to)}`],
    [`Ngày mở sổ: ${vnDate(s.open_date)}`],
    [`Tiền mặt đang giữ trong két: ${fmtMoney(s.balance)}đ`],
    [`Tình trạng: ${s.status.label}`],
    [],
    ['1. Sổ quỹ theo ngày'],
    ['Ngày', 'Tồn đầu ngày', 'Doanh thu tiền mặt', 'Thu tiền thủ công', 'Hoàn tiền khách', 'Nộp tiền ngân hàng', 'Chi tiền thủ công', 'Tồn cuối ngày'],
    ...[...s.book].reverse().map((r) => [vnDate(r.date), r.opening, r.cash_sale, r.manual_in, r.cash_refund, r.deposit, r.manual_out, r.closing]),
    [],
    ['2. Lịch sử quỹ'],
    ['Mã', 'Ngày', 'Loại', 'Vào quỹ', 'Ra quỹ', 'Diễn giải', 'Người ghi'],
    ...s.entries.map((e: CashFundEntry) => [
      e.entry_code, vnDate(e.entry_date), e.type_label, isOut(e.direction) ? '' : e.amount, isOut(e.direction) ? e.amount : '', e.note, e.user_name,
    ]),
    [],
    ['3. Phiếu chuyển quỹ đi ngân hàng'],
    ['Mã phiếu', 'Ngày', 'Số tiền', 'Diễn giải'],
    ...s.vouchers.map((v) => [v.code, vnDate(v.date), v.amount, v.note]),
    [],
    [`Xuất lúc ${new Date().toLocaleString('vi-VN')}${exportedBy ? ` bởi ${exportedBy}` : ''}`],
  ]
  return rows
}

// ── Phiếu chuyển tiền ────────────────────────────────────────────────────────────────────────────────────────────────

/** Bỏ dấu, viết hoa, cắt trắng — so khớp ô gõ với danh mục (như normalizeLookup của trang cũ). */
export const normalizeLookup = (v: string) =>
  String(v || '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .trim()
    .toUpperCase()

/** Nhãn trong danh sách gợi ý: "MÃ — TÊN". */
export const optionLabel = (x: { code: string; name: string }) => `${x.code} — ${x.name}`

/** Ô gõ → bản ghi danh mục khi khớp đúng mã, đúng tên hoặc đúng "MÃ — TÊN". */
export function resolveOption<T extends { code: string; name: string }>(items: readonly T[], value: string): T | null {
  const needle = normalizeLookup(value)
  if (!needle) return null
  return items.find((x) => needle === normalizeLookup(x.code) || needle === normalizeLookup(x.name) || needle === normalizeLookup(optionLabel(x))) ?? null
}

/** Diễn giải mặc định: "<mã> <tên> nộp tiền doanh số ngày dd/mm/yyyy" (tự đổi theo chi nhánh gửi tới khi người dùng tự gõ). */
export function defaultDescription(branch: CashTransferBranch | null, date: string): string {
  const d = vnDate(date)
  return branch && d && d !== date ? `${branch.code} ${branch.name} nộp tiền doanh số ngày ${d}` : ''
}

/** Kiểm trước khi lưu phiếu — cùng câu với trang cũ (máy chủ vẫn kiểm lại theo danh mục kế toán). */
export function transferProblem(from: CashTransferBranch | null, to: CashTransferBranch | null, amount: number): string {
  if (!from) return 'Chọn chi nhánh gửi trong danh sách.'
  if (!to) return 'Chọn chi nhánh nhận trong danh sách.'
  if (from.srid === to.srid) return 'Chi nhánh gửi và nhận trùng nhau.'
  if (!amount || amount <= 0) return 'Nhập số tiền hợp lệ.'
  return ''
}

/** Dữ liệu gửi lưu — đúng các ô AJAX tgs_pos_ct_save / tgs_pos_ct_update nhận. */
export function transferInput(v: {
  from: CashTransferBranch
  to: CashTransferBranch
  fromBank: CashTransferBank | null
  toBank: CashTransferBank | null
  reason: string
  recvReason: string
  amount: number
  date: string
  shift: string
  description: string
}) {
  return {
    from_srid: v.from.srid,
    from_code: v.from.code,
    to_srid: v.to.srid,
    to_code: v.to.code,
    from_bank_id: v.fromBank ? v.fromBank.id : '',
    to_bank_id: v.toBank ? v.toBank.id : '',
    reason_code: v.reason.trim(),
    recv_reason_code: v.recvReason.trim(),
    amount: String(v.amount),
    transfer_date: v.date,
    shift: v.shift,
    description: v.description.trim(),
  }
}

/** Phiếu đã được kế toán xác nhận (có người / ngày xác nhận) — tô xanh trạng thái, hiện khối xác nhận. */
export const transferDone = (r: { approved_by?: string; approved_date?: string }) => !!(r.approved_by || r.approved_date)

/** Trạng thái phiếu: "Chờ kế toán xác nhận" vàng, còn lại xanh (như status_class). */
export const transferPending = (r: { status_label: string }) => r.status_label === 'Chờ kế toán xác nhận'
