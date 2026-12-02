// [2026-11-28 Võ Hoàng] Phiếu chuyển kho của máy bán đọc / nhận / từ chối phiếu KHO01 của kế toán (thay sổ website) (đóng góp)
import { uuidv7 } from '@tgs/pos-core'
import { CORE_BASE, KETOAN_MODULE, request } from './client'
import { useSession } from './session'
import type { TransferActionResult, TransferDetail, TransferList, TransferOp, TransferQuery, TransferTicket } from './khoChuyen'

// Shop chạy POS React nối kế toán: phiếu chuyển kho là phiếu KHO01 (/api/v1/kho/transfers). Đề nghị KHO04 được kế toán duyệt thành
// KHO01 đã xuất (trừ tồn bên gửi, hàng đi đường) → shop nhận thấy ở "Hàng về shop", bấm Duyệt nhận hàng (số thực nhận từng dòng, trống
// = nhận đủ) hoặc Từ chối (hàng trả về tồn bên gửi). Vé máy bán mang kho:chuyen-kho-xem / -nhan / -huy (không sửa, không giá vốn —
// KHO01 không có đơn giá). Kết quả đổi sang khuôn cũ của màn (WpTransfer*) để giữ bảng, ô lọc nhanh, chi tiết. Máy chưa nối kế toán
// (API giả / POS cũ) vẫn gọi sổ website.

const M = '/kho/transfers'
const PAGE = 50

type Line = { lineKey: string; sku: string; name: string; unit: string; qty: number; receivedQty?: number; lotNo?: string; expDate?: string; note?: string }
type Phieu = {
  id: string; docNo: string | null; docDate: string; fromBranchCode: string; fromWarehouse: string; toBranchCode: string; toWarehouse: string
  note: string; status: 'draft' | 'shipped' | 'received' | 'rejected' | 'cancelled' | string; lines: Line[]; receivedDate?: string; receivedNote?: string
  totalQty: number; totalReceived: number; short: boolean
}

export const transferReady = () => KETOAN_MODULE && !!useSession.getState().branchCode
const branch = () => useSession.getState().branchCode ?? ''
const branchName = (code: string) => useSession.getState().branches?.find((b) => b.code === code)?.name ?? code

/** Hàng về shop: shop là bên nhận. Phiếu trong cùng chi nhánh (kho bán → kho quà) chỉ tính "về" khi còn chờ nhận. */
const isIn = (p: Phieu) => p.toBranchCode === branch() && (p.fromBranchCode !== branch() || p.status === 'shipped')

function state(p: Phieu, inbound: boolean): Pick<TransferTicket, 'state' | 'state_label' | 'state_tone' | 'state_hint'> {
  switch (p.status) {
    case 'shipped':
      return inbound
        ? { state: 'pending', state_label: 'Chờ nhận', state_tone: 'warning', state_hint: 'Hàng đã xuất, đang trên đường — kiểm hàng rồi bấm Duyệt nhận hàng (hoặc Từ chối).' }
        : { state: 'pending', state_label: 'Đang chuyển', state_tone: 'info', state_hint: 'Đã trừ tồn shop — chờ bên nhận xác nhận.' }
    case 'draft':
      return { state: 'pending', state_label: 'Nháp', state_tone: 'info', state_hint: 'Kế toán chưa duyệt xuất — chưa trừ tồn.' }
    case 'received':
      return p.short
        ? { state: 'approved', state_label: 'Đã nhận (thiếu)', state_tone: 'warning', state_hint: `Thực nhận ${p.totalReceived} / ${p.totalQty}.` }
        : { state: 'approved', state_label: 'Đã nhận', state_tone: 'success', state_hint: p.receivedDate ? `Nhận ngày ${p.receivedDate}.` : undefined }
    case 'rejected':
      return { state: 'rejected', state_label: 'Bị từ chối', state_tone: 'danger', state_hint: 'Bên nhận từ chối — hàng đã trả về tồn bên gửi.' }
    default:
      return { state: 'rejected', state_label: 'Đã huỷ', state_tone: 'danger', state_hint: 'Phiếu đã huỷ ở kế toán.' }
  }
}

export function toTicket(p: Phieu): TransferTicket {
  const inbound = isIn(p)
  const same = p.fromBranchCode === p.toBranchCode
  const other = inbound ? p.fromBranchCode : p.toBranchCode
  const act = inbound && p.status === 'shipped'
  // [2026-11-28 09:30 PM Võ Hoàng] Thử giao diện 28/11: chi nhánh chưa có tên trong phiên → tên rơi về mã, cột hiện lặp "CN01 CN01";
  // tên trùng mã thì không gắn thêm nhãn mã (đóng góp)
  const otherName = same ? `Kho ${inbound ? p.fromWarehouse : p.toWarehouse}` : branchName(other)
  return {
    ledger_id: Number(p.id), code: p.docNo || `#${p.id}`, code_source: 'KHO01', direction: inbound ? 'in' : 'out',
    flow: inbound ? 'Nhận từ' : 'Chuyển đến',
    partner_name: otherName, partner_code: same || otherName === other ? '' : other,
    partner_role: same ? 'Cùng shop' : inbound ? 'Shop gửi' : 'Shop nhận',
    ticket_date: p.docDate, note: p.note, line_count: p.lines.length, total_quantity: p.totalQty,
    // [2026-12-02 Võ Hoàng] Màn Chuyển kho (gộp) xếp bước như sổ website: xuất 0 = chưa xuất (nháp → "Chờ duyệt"); nhận 0 = chưa nhận,
    // 1 = đã nhận, 2 = từ chối / huỷ (đóng góp)
    export_status: p.status === 'draft' ? 0 : 1,
    import_status: p.status === 'received' ? 1 : p.status === 'rejected' || p.status === 'cancelled' ? 2 : 0,
    ...state(p, inbound),
    can_approve: act, can_reject: act, can_restore: false, can_unapprove: false, can_edit_note: false,
    action_label: act ? 'Duyệt nhận hàng' : undefined,
  }
}

const STATE_OF: Record<TransferQuery['status'], (t: TransferTicket) => boolean> = {
  all: () => true, pending: (t) => t.state === 'pending', approved: (t) => t.state === 'approved', rejected: (t) => t.state === 'rejected',
}

/** Phiếu shop là bên gửi hoặc bên nhận trong khoảng ngày; phiếu nháp gửi đến shop không hiện (chưa xuất). Lọc + chia trang 50 ở máy. */
export async function ktTransfers(q: TransferQuery, signal?: AbortSignal): Promise<TransferList> {
  const query = { branchCodes: branch(), from: q.date_from || undefined, to: q.date_to || undefined }
  const res = await request<Phieu[]>(M, { base: CORE_BASE, query, signal })
  const all = res.data.map(toTicket).filter((t, i) => !(t.direction === 'in' && res.data[i]?.status === 'draft'))
  const summary = {
    in_total: all.filter((t) => t.direction === 'in').length,
    in_pending: all.filter((t) => t.direction === 'in' && t.state === 'pending').length,
    out_total: all.filter((t) => t.direction === 'out').length,
    out_pending: all.filter((t) => t.direction === 'out' && t.state === 'pending').length,
  }
  const rows = all.filter((t) => (q.direction === 'all' || t.direction === q.direction) && STATE_OF[q.status](t))
  const total = rows.length
  const pages = Math.max(1, Math.ceil(total / PAGE))
  const page = Math.min(Math.max(1, q.page), pages)
  const items = rows.slice((page - 1) * PAGE, page * PAGE)
  return { items, summary, pagination: { page, per_page: PAGE, total, pages, from: total ? (page - 1) * PAGE + 1 : 0, to: (page - 1) * PAGE + items.length } }
}

async function getPhieu(id: number, signal?: AbortSignal): Promise<Phieu> {
  return (await request<Phieu>(`${M}/${id}`, { base: CORE_BASE, signal })).data
}

export async function ktTransfer(id: number, signal?: AbortSignal): Promise<TransferDetail> {
  const p = await getPhieu(id, signal)
  return {
    ticket: toTicket(p),
    items: p.lines.map((l, i) => ({
      item_id: i + 1, sku: l.sku, name: l.name, unit: l.unit, quantity: l.qty, received_qty: l.receivedQty ?? null,
      exp_date: l.expDate ?? '', note: [l.lotNo ? `Lô ${l.lotNo}` : '', l.note ?? ''].filter(Boolean).join(' · '),
    })),
  }
}

/**
 * Duyệt nhận: số thực nhận theo dòng (khoá item_id của màn = số thứ tự dòng; dòng không ghi = nhận đủ), ghi chú nhận. Từ chối: lý do,
 * không cần mật khẩu (kế toán gác bằng quyền kho:chuyen-kho-huy). Thao tác khác của sổ website không có ở kế toán.
 */
export async function ktTransferAction(id: number, op: TransferOp): Promise<TransferActionResult> {
  if (op.op === 'approve') {
    const p = await getPhieu(id)
    const lines = p.lines.flatMap((l, i) => {
      const q = op.received?.[String(i + 1)]
      return q === undefined || q === l.qty ? [] : [{ lineKey: l.lineKey, receivedQty: q }]
    })
    const r = (await request<Phieu>(`${M}/${id}/receive`, { base: CORE_BASE, method: 'POST', body: { lines, note: op.note ?? '' }, idempotencyKey: uuidv7() })).data
    const code = r?.docNo ?? p.docNo ?? `#${id}`
    return r?.short
      ? { message: `Đã nhận ${code}`, warnings: [`Thực nhận ${r.totalReceived} / ${r.totalQty} — phần thiếu kế toán xử lý.`] }
      : { message: `Đã nhận ${code} — hàng đã vào tồn shop.` }
  }
  if (op.op === 'reject') {
    const r = (await request<Phieu>(`${M}/${id}/reject`, { base: CORE_BASE, method: 'POST', body: { reason: op.reason ?? '' }, idempotencyKey: uuidv7() })).data
    return { message: `Đã từ chối ${r?.docNo ?? `#${id}`} — hàng trả về tồn shop gửi.` }
  }
  throw new Error('Thao tác này làm ở màn Phiếu chuyển kho (KHO01) của kế toán.')
}
