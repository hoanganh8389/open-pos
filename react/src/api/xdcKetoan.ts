// [2026-11-28 Võ Hoàng] NT-BH-054: Phiếu xuất điều chỉnh của máy bán lập / xem ở module BH06 `xuat-dieu-chinh` của kế toán (thay sổ website) (đóng góp)
import { uuidv7 } from '@tgs/pos-core'
import { CORE_BASE, KETOAN_MODULE, request } from './client'
import { useSession } from './session'
import { localBusinessDate } from '@/features/checkout/checkout'
import type { Product, StockLevel } from './types'
import type { AdjContext, AdjCreated, AdjDetail, AdjDraft, AdjList, AdjListQuery, AdjProducts, AdjRow } from './khoTonXuat'

// Shop chạy POS React nối kế toán: phiếu xuất điều chỉnh là phiếu BH06 của module `xuat-dieu-chinh` (cùng phiếu kế toán thấy, ghi sổ trừ kho
// ngay). Vé máy bán mang xuat-dieu-chinh:phieu-xem / phieu-lap; module bỏ giá vốn cho người không có quyền ghi chứng từ. Kết quả đổi sang
// khuôn cũ của màn (AdjRow / AdjDetail…) để giữ bảng, lọc, Excel. Máy chưa nối kế toán (API giả / POS cũ) vẫn gọi sổ website.

const M = '/xuat-dieu-chinh'
const PAGE = 50

type Line = { sku: string; name: string; unit: string; unitQty: number; qty: number; baseUnit: string }
type Phieu = {
  id: string; docNo: string | null; docDate: string; reasonCode: string; status: string; description: string | null;
  lines: Line[]; createdAt: string; createdByName: string | null; warehouseCode: string
}
type DanhMuc = { defaultReason: string; excludedReasons: string[]; purposeOfReason: Record<string, string>; defaultWarehouse: string | null }
type Reason = { code: string; name: string; kind?: string; isActive?: boolean }
type Hang = { sku: string; name: string; active: boolean; baseUnit: string; units: { unit: string; ratio: number }[]; stock: number }

export const xdcReady = () => KETOAN_MODULE && !!useSession.getState().branchCode
const branch = () => useSession.getState().branchCode ?? ''

const STATUS: Record<string, string> = { posted: 'approved', draft: 'draft', cancelled: 'cancelled' }
const excluded = (code: string, list: readonly string[]) =>
  list.some((x) => (x.endsWith('*') ? code.toUpperCase().startsWith(x.slice(0, -1).toUpperCase()) : x.toUpperCase() === code.toUpperCase()))

async function danhMuc(signal?: AbortSignal): Promise<DanhMuc> {
  return (await request<DanhMuc>(`${M}/danh-muc`, { query: { branchCode: branch() }, signal })).data
}

/** Lý do chọn được ở máy bán: lý do xuất đang dùng, có mục đích (phiếu 0 đ), không thuộc nhóm đã có màn riêng (như BH06). */
export async function reasonOptions(signal?: AbortSignal): Promise<{ options: Record<string, string>; defaultReason: string; warehouse: string }> {
  const [dm, rs] = await Promise.all([danhMuc(signal), request<Reason[]>('/posting/reasons', { base: CORE_BASE, signal })])
  const options: Record<string, string> = {}
  for (const r of rs.data) {
    if ((r.kind && r.kind !== 'out') || r.isActive === false || excluded(r.code, dm.excludedReasons) || !dm.purposeOfReason[r.code]) continue
    options[r.code] = `${r.code} - ${r.name}`
  }
  return { options, defaultReason: dm.defaultReason, warehouse: dm.defaultWarehouse ?? '' }
}

export async function xdcContext(signal?: AbortSignal): Promise<AdjContext> {
  const r = await reasonOptions(signal)
  return { shop_code: branch(), code_preview: 'Tự cấp khi lưu', reason_options: r.options }
}

/** Tìm hàng: danh mục của máy bán, rồi ĐVT quy đổi ở module BH06 (không giá vốn) + tồn kho bán của chính shop như màn bán (GET /pos/stock). */
// [2026-12-04 04:56 PM Võ Hoàng] Cột "Tồn" của ô tìm lấy cùng nguồn với màn bán (module pos `/pos/stock` = tồn kế toán ở kho bán, GỒM dòng thẻ kho cũ
// không ghi kho). Trước đây lấy `stock` của `/xuat-dieu-chinh/hang` — chỉ cộng đúng mã kho (vd CN02-K1 = 164) nên lệch màn bán / MH25
// (170 = 164 ở CN02-K1 + 6 ở dòng không ghi kho). Đọc tồn lỗi → dùng tồn của BH06 như cũ (đóng góp)
export async function xdcProducts(query: string, signal?: AbortSignal): Promise<AdjProducts> {
  const found = (await request<Product[]>('/pos/catalog/search', { query: { q: query }, signal })).data.slice(0, 20)
  if (!found.length) return { rows: [] }
  const skus = found.map((p) => p.sku).join(',')
  const dm = await danhMuc(signal)
  const [hang, sale] = await Promise.all([
    request<{ items: Hang[] }>(`${M}/hang`, { query: { branchCode: branch(), warehouseCode: dm.defaultWarehouse ?? '', skus }, signal }).then((r) => r.data.items),
    request<StockLevel[]>('/pos/stock', { query: { skus }, signal }).then((r) => r.data).catch(() => null),
  ])
  const by = new Map(hang.map((h) => [h.sku, h]))
  const saleBy = sale ? new Map(sale.map((x) => [x.sku, Number(x.available) || 0])) : null
  return {
    rows: found.flatMap((p) => {
      const h = by.get(p.sku)
      if (h && !h.active) return []
      const units = (h?.units ?? [{ unit: p.unitName, ratio: 1 }]).map((u) => ({ unit: u.unit, ratio: u.ratio, is_default: u.ratio === 1 ? 1 : 0 }))
      const qty = saleBy ? (saleBy.get(p.sku) ?? 0) : (h?.stock ?? 0)
      return [{ sku: p.sku, name: h?.name || p.name, unit: h?.baseUnit || p.unitName, units, qty }]
    }),
  }
}

const toRow = (p: Phieu, reasons: Record<string, string>): AdjRow => ({
  po_id: p.id, po_code: p.docNo ?? '(nháp)', status: STATUS[p.status] ?? p.status, export_reason_key: p.reasonCode,
  export_reason_label: reasons[p.reasonCode] ?? p.reasonCode, note: p.description ?? '', total_items: p.lines.length,
  total_quantity: p.lines.reduce((s, l) => s + (Number(l.unitQty) || 0), 0), created_at: p.createdAt,
})

const has = (v: unknown, needle?: string) => !needle?.trim() || String(v ?? '').toLowerCase().includes(needle.trim().toLowerCase())

/** Danh sách phiếu của chi nhánh shop; lọc cột + chia trang 50 ở máy (module trả cả danh sách của chi nhánh). */
export async function xdcList(q: AdjListQuery, signal?: AbortSignal): Promise<AdjList> {
  const [res, rs] = await Promise.all([
    request<{ items: Phieu[] }>(`${M}/phieu`, { query: { branchCodes: branch() }, signal }),
    reasonOptions(signal).then((r) => r.options).catch(() => ({} as Record<string, string>)),
  ])
  const rows = res.data.items.map((p) => toRow(p, rs)).filter((r) =>
    has(r.po_code, q.code) && has(r.export_reason_label, q.reason) && has(r.status, q.status) && has(r.total_items, q.items)
    && has(r.total_quantity, q.quantity) && has(r.created_at, q.created))
  const total = rows.length
  const pages = Math.max(1, Math.ceil(total / PAGE))
  const page = Math.min(Math.max(1, q.page), pages)
  return { rows: rows.slice((page - 1) * PAGE, page * PAGE), pagination: { page, per_page: PAGE, total, total_pages: pages } }
}

export async function xdcDetail(id: string | number, signal?: AbortSignal): Promise<AdjDetail> {
  const [p, rs] = await Promise.all([
    request<Phieu>(`${M}/phieu/${encodeURIComponent(String(id))}`, { signal }).then((r) => r.data),
    reasonOptions(signal).then((r) => r.options).catch(() => ({} as Record<string, string>)),
  ])
  return {
    header: toRow(p, rs),
    items: p.lines.map((l) => ({ product_sku: l.sku, product_name: l.name, quantity: l.unitQty, unit: l.unit })),
  }
}

/** Lưu = ghi sổ ngay (trừ kho kho mặc định của chi nhánh), như trang cũ; phiếu 0 đ. */
// [2026-12-08 Võ Hoàng] Gửi kèm ngày phiếu = ngày bán của máy: BH06 bắt buộc docDate (thu ngân chỉ lập ngày hôm nay) — thiếu thì báo
// "Phiếu chưa lưu được: Chưa nhập ngày phiếu" (đóng góp)
export async function xdcCreate(draft: AdjDraft): Promise<AdjCreated> {
  const dm = await danhMuc()
  const body = {
    mode: 'post', branchCode: branch(), warehouseCode: dm.defaultWarehouse ?? '', docDate: localBusinessDate(), reasonCode: draft.reason_key, priced: false,
    description: draft.note ?? '', lines: draft.items.map((it) => ({ sku: it.sku, unit: it.unit, unitQty: Number(it.quantity) })),
  }
  const p = (await request<Phieu>(`${M}/phieu`, { method: 'POST', body, idempotencyKey: uuidv7() })).data
  return { po_id: p.id as unknown as number, po_code: p.docNo ?? '', message: `Đã ghi sổ phiếu ${p.docNo ?? ''}`.trim() }
}
