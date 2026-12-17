// [2026-12-02 Võ Hoàng] Màn "Chuyển kho" (gộp Đề nghị chuyển kho + Phiếu chuyển kho, kiểu THEO LUỒNG — Hoàng chọn 02/12): hàm thuần
// ghép đề nghị ↔ phiếu chuyển kho thành một dòng mỗi lần chuyển, trạng thái chạy suốt, thẻ lọc nhanh, dòng Excel (đóng góp)
import type { SheetCell } from '@/shared/excel'
import type { TransferRequestRow, TransferTicket } from '@/api/khoChuyen'
import { dmy, num, receiveLabel, requestStatus, senderLabel, type Tone } from './khoChuyen'

// Khoá nối: đề nghị KHO04 của kế toán mang `transfer: { id, docNo }` = phiếu KHO01 sinh ra lúc kế toán duyệt (api/deNghiKetoan.ts đưa
// ra `transfer_id` / `transfer_code`). Ghép theo id phiếu, thiếu id thì theo số phiếu. Sổ website (shop chưa nối kế toán) không có
// khoá nối → đề nghị và phiếu là hai loại dòng riêng trong cùng danh sách (như hai màn cũ).

/**
 * Bước của một lần chuyển — thẻ lọc nhanh. "Chờ nhận" = phiếu về shop mình đang chờ bấm Duyệt nhận hàng. [2026-12-02 Võ Hoàng] Hoàng
 * chốt: "Đã xong" chỉ còn Đã nhận; thẻ riêng "Từ chối / Huỷ" (phiếu / đề nghị bị từ chối hoặc huỷ, kể cả đề nghị chưa từng có phiếu).
 */
export type FlowStage = 'cho-duyet' | 'dang-chuyen' | 'cho-nhan' | 'xong' | 'huy'
export type FlowFilter = 'all' | FlowStage

export const FLOW_FILTERS: { value: FlowFilter; label: string }[] = [
  { value: 'all', label: 'Tất cả' },
  { value: 'cho-duyet', label: 'Chờ duyệt' },
  { value: 'dang-chuyen', label: 'Đang chuyển' },
  { value: 'cho-nhan', label: 'Chờ nhận' },
  { value: 'xong', label: 'Đã xong' },
  { value: 'huy', label: 'Từ chối / Huỷ' },
]

export type FlowRow = {
  /** `dn:<po_id>` (có đề nghị) hoặc `ck:<ledger_id>` (phiếu lập thẳng, không từ đề nghị). */
  key: string
  request?: TransferRequestRow
  ticket?: TransferTicket
  /** Id phiếu chuyển kho để mở chi tiết: phiếu trong danh sách, hoặc phiếu của đề nghị đã duyệt nằm ngoài khoảng ngày. */
  transferId: number
  requestCode: string
  transferCode: string
  from: string
  to: string
  /** Ngày để lọc / xếp: ngày tạo đề nghị, không có đề nghị thì ngày phiếu (YYYY-MM-DD…). */
  date: string
  lines: number
  quantity: number
  label: string
  tone: Tone | string
  hint?: string
  stage: FlowStage
  editable: boolean
}

/** Ngày ISO của ngày tạo / ngày phiếu: "2026-11-25…" giữ, "25/11/2026" (sổ website) đổi về "2026-11-25". */
export function isoDay(v: unknown): string {
  const raw = String(v ?? '').trim()
  const m = raw.match(/^(\d{2})\/(\d{2})\/(\d{4})/)
  return m ? `${m[3]}-${m[2]}-${m[1]}` : raw.slice(0, 10)
}
const day = isoDay
const str = (v: unknown) => (v == null ? '' : String(v).trim())

/** Bước của phiếu chuyển kho (sổ website: xuất 0 = chưa duyệt xuất; nhận 0 chưa nhận / 1 đã nhận / 2 từ chối — KHO01 đổi về cùng khuôn). */
export function ticketStage(t: TransferTicket): FlowStage {
  if (t.state === 'rejected' || t.import_status === 2) return 'huy'
  if (t.import_status === 1) return 'xong'
  if (t.export_status === 0) return 'cho-duyet'
  if (t.direction === 'in' && t.can_approve) return 'cho-nhan'
  if (t.state === 'pending' || t.import_status === 0) return 'dang-chuyen'
  return 'xong'
}

/** Bước của đề nghị chưa có phiếu trong danh sách: chờ duyệt / đã duyệt (đang lập phiếu, hàng sắp đi) / từ chối, huỷ. */
export function requestStage(status: unknown): FlowStage {
  const s = String(status ?? '').toLowerCase()
  if (s === 'pending' || s === 'draft') return 'cho-duyet'
  if (s === 'approved' || s === 'converted') return 'dang-chuyen'
  return 'huy' // rejected / cancelled
}

/** Đi → Về của phiếu: phiếu xuất thì shop mình → nơi đối ứng, phiếu nhận thì ngược lại. */
export function ticketEnds(t: TransferTicket, me: string): [string, string] {
  const other = [t.partner_name, t.partner_code ? `(${t.partner_code})` : ''].filter(Boolean).join(' ') || '—'
  return t.direction === 'in' ? [other, me] : [me, other]
}

const requestTransferId = (r: TransferRequestRow) => Number(r.transfer_id) || 0

/**
 * Ghép danh sách: mỗi đề nghị một dòng (kèm phiếu chuyển kho của nó nếu có trong `tickets`), phiếu không thuộc đề nghị nào thành dòng
 * riêng. Đề nghị chỉ hiện khi ngày tạo trong [from, to] hoặc phiếu của nó có trong danh sách (người gọi tải đề nghị lùi sớm hơn để ghép
 * được phiếu hôm nay của đề nghị hôm trước). Xếp mới nhất lên đầu.
 */
export function buildFlow(
  requests: readonly TransferRequestRow[],
  tickets: readonly TransferTicket[],
  opts: { from?: string; to?: string; me: string },
): FlowRow[] {
  const byId = new Map(tickets.map((t) => [t.ledger_id, t]))
  const byCode = new Map(tickets.filter((t) => t.code).map((t) => [t.code, t]))
  const used = new Set<number>()
  const inRange = (d: string) => (!opts.from || d >= opts.from) && (!opts.to || d <= opts.to)
  const rows: FlowRow[] = []

  for (const r of requests) {
    const tid = requestTransferId(r)
    const tcode = str(r.transfer_code)
    const hit = (tid && byId.get(tid)) || (tcode ? byCode.get(tcode) : undefined)
    const t = hit && !used.has(hit.ledger_id) ? hit : undefined
    const date = str(r.created_at)
    if (!t && !inRange(day(date))) continue
    if (t) used.add(t.ledger_id)
    const st = requestStatus(r.status)
    rows.push({
      key: `dn:${String(r.po_id)}`,
      request: r,
      ticket: t,
      transferId: t?.ledger_id ?? tid,
      requestCode: str(r.po_code) || `#${String(r.po_id)}`,
      transferCode: t?.code ?? tcode,
      from: senderLabel(r) || '—',
      to: receiveLabel(r) || '—',
      date,
      lines: Number(t ? t.line_count : r.total_items) || 0,
      quantity: Number(t ? t.total_quantity : r.total_quantity) || 0,
      ...(t
        ? { label: t.state_label, tone: t.state_tone, hint: t.state_hint || undefined, stage: ticketStage(t) }
        : {
            label: tcode && requestStage(r.status) === 'dang-chuyen' ? `Đã duyệt · phiếu ${tcode}` : st.label,
            tone: st.tone,
            stage: requestStage(r.status),
          }),
      editable: !!r.editable,
    })
  }

  for (const t of tickets) {
    if (used.has(t.ledger_id)) continue
    const [from, to] = ticketEnds(t, opts.me)
    rows.push({
      key: `ck:${t.ledger_id}`,
      ticket: t,
      transferId: t.ledger_id,
      requestCode: '',
      transferCode: t.code,
      from,
      to,
      date: isoDay(t.ticket_date),
      lines: Number(t.line_count) || 0,
      quantity: Number(t.total_quantity) || 0,
      label: t.state_label,
      tone: t.state_tone,
      hint: t.state_hint || undefined,
      stage: ticketStage(t),
      editable: false,
    })
  }

  return rows.sort((a, b) => day(b.date).localeCompare(day(a.date)) || b.date.localeCompare(a.date) || b.key.localeCompare(a.key))
}

/**
 * [2026-12-17 Võ Hoàng] Dòng làm tab "Phiếu chuyển kho" nháy số (cùng cách đếm useTransferBadge): phiếu CHUYỂN VỀ shop đang chờ nhận,
 * hoặc đề nghị chuyển về shop đang chờ shop duyệt (`decidable` — chỉ khi vé có quyền duyệt) (đóng góp)
 */
export function needsAction(r: FlowRow, decidable: (req: TransferRequestRow) => boolean): boolean {
  if (r.ticket && r.ticket.direction === 'in' && r.ticket.state === 'pending') return true
  return !!r.request && !r.ticket && decidable(r.request)
}

export function flowCounts(rows: readonly FlowRow[]): Record<FlowFilter, number> {
  const c: Record<FlowFilter, number> = { all: rows.length, 'cho-duyet': 0, 'dang-chuyen': 0, 'cho-nhan': 0, xong: 0, huy: 0 }
  for (const r of rows) c[r.stage]++
  return c
}

/** Lọc thẻ nhanh + ô tìm (số đề nghị / số phiếu / nơi đi / nơi về, không phân biệt hoa thường). */
export function filterFlow(rows: readonly FlowRow[], filter: FlowFilter, search = ''): FlowRow[] {
  const needle = search.trim().toLowerCase()
  return rows.filter(
    (r) =>
      (filter === 'all' || r.stage === filter) &&
      (!needle || [r.requestCode, r.transferCode, r.from, r.to].some((v) => v.toLowerCase().includes(needle))),
  )
}

export function flowSheetRows(rows: readonly FlowRow[]): SheetCell[][] {
  return [
    ['STT', 'Đề nghị', 'Phiếu chuyển kho', 'Đi', 'Về', 'Ngày', 'Số dòng', 'Tổng SL', 'Trạng thái'],
    ...rows.map((r, i) => [i + 1, r.requestCode || '—', r.transferCode || '—', r.from, r.to, dmy(r.date), r.lines, r.quantity, r.label]),
  ]
}

/** "12 / 3 dòng" của cột SL. */
export const qtyText = (r: Pick<FlowRow, 'quantity' | 'lines'>) => `${num(r.quantity)} / ${num(r.lines)} dòng`
