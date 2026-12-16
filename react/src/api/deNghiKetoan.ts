// [2026-11-28 Võ Hoàng] NT-BH-056: đề nghị điều chuyển của máy bán lập / xem ở KHO04 (module `de-nghi-dieu-chuyen`) của kế toán, thay bảng wp_global_po_adjustment (đóng góp)
import { uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { CORE_BASE, KETOAN_MODULE, request } from './client'
import { useSession } from './session'
import type { Product } from './types'
import type { RequestFormOptions, RequestInput, RequestProduct, RequestSaved } from './deNghi'
import type { TransferRequestDetail, TransferRequestList, TransferRequestQuery, TransferRequestRow } from './khoChuyen'

// Shop chạy POS React nối kế toán: đề nghị điều chuyển là phiếu KHO04 của kế toán (người duyệt ở kế toán bấm Duyệt → phiếu chuyển kho
// KHO01). Vé máy bán mang de-nghi-dieu-chuyen:xem / :lap (không duyệt). Kết quả đổi sang khuôn cũ của màn (WpTransferRequest*) để giữ
// form, bảng, lọc, Excel. Không có giá vốn: đơn giá dòng là giá bán của danh mục máy bán (tham khảo). Máy chưa nối kế toán vẫn gọi website.

const M = '/de-nghi-dieu-chuyen'
const PAGE = 50

type Line = { lineKey: string; sku: string; name: string; unit: string; qty: number; stock: number; unitPrice: number | null; note: string; lotNo: string; expDate: string | null }
type Phieu = {
  id: string; docNo: string; docDate: string; branchCode: string; warehouseCode: string; toBranchCode: string; toBranchName: string
  partner: { code: string; name: string } | null; reasonCode: string | null; staffName: string; note: string; lines: Line[]
  totalItems: number; totalQty: number; status: string; statusLabel: string; version: number; transfer: { id: string; docNo: string } | null
  createdByName: string; createdAt: string
}
type DanhMuc = {
  branchCode: string; branchName: string; warehouseCode: string; receiveBranches: { code: string; name: string; isParent: boolean }[]
  /** NT-BH-107: kế toán cũ chưa có thì thiếu trường → coi như không. */ canApproveReceive?: boolean; canCreateTransfer?: boolean
}
type Hang = { sku: string; name: string; unit: string; active: boolean; stock: number }

export const deNghiReady = () => KETOAN_MODULE && !!useSession.getState().branchCode
const branch = () => useSession.getState().branchCode ?? ''
const branchName = (code: string) => useSession.getState().branches?.find((b) => b.code === code)?.name ?? code

const REASONS = [{ code: 'XCKho', label: 'Xuất chuyển kho' }]

export async function dnOptions(signal?: AbortSignal): Promise<RequestFormOptions> {
  const d = (await request<DanhMuc>(`${M}/danh-muc`, { query: { branchCode: branch() }, signal })).data
  const nv = useSession.getState().user?.name ?? ''
  return {
    current_shop_name: d.branchName || branchName(d.branchCode), source_branch: d.branchCode, source_kho: d.warehouseCode,
    nv_mapped: !!nv, nv_name: nv,
    // srid = mã chi nhánh kế toán (form cũ bắt buộc srid; ở kế toán mã chi nhánh là khoá).
    branches: d.receiveBranches.map((b) => ({ srid: b.code, code: b.code, name: b.name, is_parent: b.isParent })),
    branches_source: 'ketoan', stock_source: 'ketoan', reasons: REASONS,
  }
}

/** Tìm hàng: danh mục của máy bán, rồi tồn kho xuất (kho mặc định của chi nhánh) ở kế toán. Mã ngừng dùng bỏ ra. */
export async function dnProducts(query: string, signal?: AbortSignal): Promise<RequestProduct[]> {
  const found = (await request<Product[]>('/pos/catalog/search', { query: { q: query }, signal })).data.slice(0, 20)
  if (!found.length) return []
  const items = (await request<{ items: Hang[] }>(`${M}/hang`, { query: { branchCode: branch(), skus: found.map((p) => p.sku).join(',') }, signal })).data.items
  const by = new Map(items.map((h) => [h.sku, h]))
  return found.flatMap((p) => {
    const h = by.get(p.sku)
    if (h && !h.active) return []
    return [{ sku: p.sku, barcode_main: p.barcode, name: h?.name || p.name, unit: h?.unit || p.unitName, unit_price: Number(p.price) || 0, qty: h?.stock ?? 0,
      // [2026-12-03 Võ Hoàng] ĐVT quy đổi + giá trọn ĐVT của danh mục máy bán (như bảng bán) — form quy SL về đơn vị nhỏ nhất khi lưu (đóng góp)
      units: (p.units ?? []).map((u) => ({ unit: u.unit, ratio: u.ratio, price: u.price === null ? null : Number(u.price) })) }]
  })
}

const editable = (p: Phieu) => p.status === 'pending' && p.branchCode === branch() && p.docDate === localBusinessDate()

const toRow = (p: Phieu): TransferRequestRow => ({
  po_id: Number(p.id), po_code: p.docNo, status: p.status,
  request_blog_name: branchName(p.branchCode), transfer_blog_name: branchName(p.branchCode), receive_blog_name: p.toBranchName,
  htsoft_branch_to_code: p.toBranchCode, htsoft_branch_to_name: p.toBranchName, total_items: p.totalItems, total_quantity: p.totalQty,
  note: p.note, created_at: p.createdAt, editable: editable(p), transfer_code: p.transfer?.docNo ?? '',
  // [2026-12-02 Võ Hoàng] Khoá nối đề nghị ↔ phiếu chuyển kho của màn Chuyển kho (gộp): `transfer.id` = id phiếu KHO01 kế toán ghi lúc duyệt (đóng góp)
  transfer_id: p.transfer?.id ? Number(p.transfer.id) : 0,
})

const has = (v: unknown, needle?: string) => !needle?.trim() || String(v ?? '').toLowerCase().includes(needle.trim().toLowerCase())

/** Đề nghị shop là bên gửi hoặc bên nhận (như máy bán cũ); lọc cột + chia trang 50 ở máy. */
// [2026-12-17 10:00 AM Võ Hoàng] NGHIEM-THU — NT-BH-131: lô đang còn tồn ở kho xuất của shop, hạn gần trước (nút Chọn lô; lô đầu = lô tự lấy) (đóng góp)
export type LoTon = { lotNo: string; expDate: string | null; qty: number }
export async function dnLots(skus: readonly string[], signal?: AbortSignal): Promise<Map<string, LoTon[]>> {
  const list = [...new Set(skus.filter(Boolean))]
  if (!list.length) return new Map()
  const items = (await request<{ items: { sku: string; lots: LoTon[] }[] }>(`${M}/lo`, { query: { branchCode: branch(), skus: list.join(',') }, signal })).data.items
  return new Map(items.map((x) => [x.sku, x.lots]))
}

export async function dnList(q: TransferRequestQuery, signal?: AbortSignal): Promise<TransferRequestList> {
  const query = { branchCodes: branch(), side: 'both', from: q.created_from || undefined, to: q.created_to || undefined, status: q.status || undefined }
  const res = await request<{ items: Phieu[] }>(`${M}/phieu`, { query, signal })
  const rows = res.data.items.map(toRow).filter((r) =>
    has(r.po_code, q.code) && has(`${r.request_blog_name}`, q.from_shop) && has(`${r.htsoft_branch_to_code} ${r.htsoft_branch_to_name}`, q.to_shop))
  const total = rows.length
  const pages = Math.max(1, Math.ceil(total / PAGE))
  const page = Math.min(Math.max(1, q.page), pages)
  return { rows: rows.slice((page - 1) * PAGE, page * PAGE), pagination: { page, per_page: PAGE, total, total_pages: pages } as never }
}

async function getPhieu(id: number | string, signal?: AbortSignal): Promise<Phieu> {
  return (await request<Phieu>(`${M}/phieu/${encodeURIComponent(String(id))}`, { query: { branchCode: branch() }, signal })).data
}

export async function dnDetail(id: number, signal?: AbortSignal): Promise<TransferRequestDetail> {
  const p = await getPhieu(id, signal)
  return {
    header: {
      ...toRow(p), created_by_name: p.createdByName, htsoft_staff_name: p.staffName, htsoft_kh_code: p.partner?.code ?? '',
      htsoft_kh_name: p.partner?.name ?? '', htsoft_reason_code: p.reasonCode ?? '', htsoft_reason_label: REASONS.find((r) => r.code === p.reasonCode)?.label ?? p.reasonCode ?? '',
    },
    // [2026-12-04 04:56 PM Võ Hoàng] Không đưa tồn của dòng (l.stock = tồn kho xuất của shop gửi lúc lập) ra màn: shop nhận mở phiếu không được thấy
    // tồn shop khác; shop gửi cần tồn thì lấy tồn hiện tại của chính mình qua ô tìm hàng khi sửa (đóng góp)
    items: p.lines.map((l, i) => ({
      item_id: i + 1, product_sku: l.sku, product_name: l.name, unit: l.unit, quantity: l.qty, note: l.note,
      lot_no: l.lotNo, exp_date: l.expDate ?? '',
    })),
  }
}

/** Lưu: tạo (editId 0) hoặc sửa (gửi kèm phiên bản hiện tại — người khác vừa sửa thì kế toán báo xung đột). Máy chủ kiểm lại tồn. */
export async function dnSave(editId: number, body: RequestInput): Promise<RequestSaved> {
  const version = editId > 0 ? (await getPhieu(editId)).version : undefined
  const input = {
    ...(editId > 0 ? { id: String(editId), version } : {}),
    branchCode: branch(), toBranchCode: body.htsoft_branch_to_code || body.htsoft_srid_to, partnerCode: body.htsoft_kh_code || undefined,
    partnerName: body.htsoft_kh_name || undefined, reasonCode: body.htsoft_reason_code || undefined, staffName: useSession.getState().user?.name ?? '',
    note: body.note ?? '', source: 'pos',
    lines: body.items.map((l) => ({
      sku: l.sku, name: l.name, unit: l.unit, qty: Number(l.quantity), unitPrice: l.unit_price, note: l.note || undefined,
      lotNo: l.lot_no || undefined, expDate: l.exp_date || undefined,
    })),
  }
  const p = (await request<Phieu>(`${M}/phieu`, { method: 'POST', body: input, idempotencyKey: uuidv7() })).data
  return { po_id: Number(p.id), po_code: p.docNo, message: editId > 0 ? `Đã lưu đề nghị ${p.docNo}` : `Đã lập đề nghị ${p.docNo} — chờ kế toán duyệt` }
}

// [2026-12-09 11:45 PM Võ Hoàng] NGHIEM-THU — NT-BH-107: shop NHẬN duyệt / từ chối đề nghị chuyển về mình ngay trên máy bán (quyền
// de-nghi-dieu-chuyen:duyet-nhan của vé, kế toán gác theo chi nhánh nhận). Duyệt ba bước như màn KHO04: chuẩn bị → lập KHO01 (xuất luôn,
// phiên người duyệt, cần kho:chuyen-kho-lap) → ghi phiếu vào đề nghị; KHO01 lỗi thì bỏ chuẩn bị (đề nghị về Chờ duyệt) (đóng góp)

/** Vé có quyền duyệt đề nghị chuyển về shop (và lập được KHO01)? Kế toán cũ không trả trường → không. */
export async function dnCanApproveReceive(signal?: AbortSignal): Promise<boolean> {
  const d = (await request<DanhMuc>(`${M}/danh-muc`, { query: { branchCode: branch() }, signal })).data
  return !!d.canApproveReceive && d.canCreateTransfer !== false
}

/** Đề nghị đang Chờ duyệt, chuyển về đúng shop đang bán. */
export const isReceiveDecidable = (row: Pick<TransferRequestRow, 'status' | 'htsoft_branch_to_code'>) =>
  deNghiReady() && row.status === 'pending' && row.htsoft_branch_to_code === branch()

type Prepared = { phieu: Phieu; payload: Record<string, unknown> }
type KhoDoc = { id: string | number; docNo: string; status?: string }

export async function dnApproveReceive(id: number | string, note = ''): Promise<string> {
  const url = `${M}/phieu/${encodeURIComponent(String(id))}/duyet-nhan`
  const body = { branchCode: branch() }
  const prep = (await request<Prepared>(url, { method: 'POST', body: { ...body, step: 'prepare', ...(note ? { note } : {}) }, idempotencyKey: uuidv7() })).data
  let t: KhoDoc
  try {
    t = (await request<KhoDoc>('/kho/transfers', { base: CORE_BASE, method: 'POST', body: prep.payload, idempotencyKey: uuidv7() })).data
  } catch (e) {
    // nuot-loi: bỏ chuẩn bị chỉ là dọn dẹp (chỗ "đang lập" tự hết hạn sau 2 phút) — lỗi thật của KHO01 ném tiếp
    await request(url, { method: 'POST', body: { ...body, step: 'abort' }, idempotencyKey: uuidv7() }).catch(() => undefined)
    throw e
  }
  await request<Phieu>(url, { method: 'POST', body: { ...body, step: 'record', transfer: { id: String(t.id), docNo: t.docNo, ...(t.status ? { status: t.status } : {}) } }, idempotencyKey: uuidv7() })
  return `Đã duyệt ${prep.phieu.docNo} — lập phiếu chuyển kho ${t.docNo}. Hàng tới thì bấm Duyệt nhận hàng ở phiếu chuyển kho.`
}

export async function dnRejectReceive(id: number | string, reason: string): Promise<string> {
  const p = (await request<Phieu>(`${M}/phieu/${encodeURIComponent(String(id))}/tu-choi-nhan`, { method: 'POST', body: { branchCode: branch(), reason }, idempotencyKey: uuidv7() })).data
  return `Đã từ chối đề nghị ${p.docNo}.`
}
