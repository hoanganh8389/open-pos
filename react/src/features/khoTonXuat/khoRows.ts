// [2026-11-25 Võ Hoàng] Hàm dùng chung của 4 màn kho: định dạng số / ngày, lọc nhóm hàng, tổng, dòng Excel (đóng góp)
import { foldVietnamese } from '@tgs/pos-core'
import type { FilterColumn } from '@/shared/table/columnFilter'
import type { SheetCell } from '@/shared/excel'
import type { AdjDetail, AdjRow, LedgerRow, MovedItem, StockCard, StockRow } from '@/api/khoTonXuat'

/** Số kiểu vi-VN (1.234,5) — như number() / scNum() của trang cũ. */
export const num = (v: unknown) => (Number(v) || 0).toLocaleString('vi-VN')
/** Ô số có thể trống (Tồn max / SL cần nhập chưa đặt → "-"). */
export const optNum = (v: number | null | undefined) => (v === null || v === undefined ? '-' : num(v))
export const money = (v: unknown) => `${num(v)} đ`

/** "2026-11-25 09:15:00" → "25/11/2026 09:15". */
export function viDateTime(s: string | null | undefined): string {
  const m = String(s ?? '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/)
  return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(s ?? '')
}
/** "2026-11-25" → "25/11/2026". */
export function viDate(s: string): string {
  const m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})$/)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : s
}
/** Cột "Ngày tạo" của phiếu xuất điều chỉnh như trang cũ: "25/11/2026 (09:15:00)". */
export function adjDateTime(s: string | null | undefined): string {
  const m = String(s ?? '').trim().match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}):(\d{2}))?/)
  if (!m) return String(s ?? '')
  return `${m[3]}/${m[2]}/${m[1]} (${m[4] ?? '00'}:${m[5] ?? '00'}:${m[6] ?? '00'})`
}
export const rangeLabel = (from: string, to: string) => (from === to ? `ngày ${viDate(from)}` : `từ ${viDate(from)} đến ${viDate(to)}`)

/* ── Báo cáo tồn kho ──────────────────────────────────────────────────────────────────────────────────────────────────── */

export type GroupOption = { name: string; path: string; count: number; order: number }

/** Nhóm hàng chiến lược có trong dữ liệu, xếp theo thứ tự nhóm rồi tên (như buildGroupOptions của trang cũ). */
export function groupOptions(rows: readonly StockRow[]): GroupOption[] {
  const map = new Map<string, GroupOption>()
  // [2026-12-17 Võ Hoàng] Báo cáo tách theo kho: một mã có thể nhiều dòng — đếm MÃ, không đếm dòng (đóng góp)
  const seen = new Set<string>()
  for (const r of rows) {
    for (const name of r.strategic_groups ?? []) {
      if (!name) continue
      const order = Number.isFinite(r.strategic_sort_order) ? Number(r.strategic_sort_order) : Number.MAX_SAFE_INTEGER
      const g = map.get(name) ?? { name, path: r.strategic_group_path ?? '', count: 0, order }
      const key = `${name}\u0000${r.sku}`
      if (!seen.has(key)) {
        seen.add(key)
        g.count += 1
      }
      g.order = Math.min(g.order, order)
      map.set(name, g)
    }
  }
  return [...map.values()].sort((a, b) => (a.order === b.order ? a.name.localeCompare(b.name, 'vi') : a.order - b.order))
}

/** Lọc theo nhóm đã chọn (rỗng = mọi nhóm) và theo danh sách Kiểm đặc biệt (null = không lọc). */
export function filterStock(rows: readonly StockRow[], groups: readonly string[], special: Record<string, MovedItem> | null): StockRow[] {
  return rows.filter((r) => {
    if (groups.length && !(r.strategic_groups ?? []).some((g) => groups.includes(g))) return false
    if (special && !Object.prototype.hasOwnProperty.call(special, String(r.sku))) return false
    return true
  })
}

export const STOCK_FILTER_COLUMNS: FilterColumn<StockRow>[] = [
  { key: 'sku', value: (r) => r.sku },
  { key: 'name', value: (r) => r.name },
  { key: 'alias', value: (r) => r.alias ?? '' },
  { key: 'unit', value: (r) => r.unit },
  { key: 'kho', value: (r) => `${r.kho ?? ''} ${r.kho_ten ?? ''}` },
]

/** [2026-12-17 Võ Hoàng] Có dòng nào mang mã kho (báo cáo tách theo kho) — có thì hiện / xuất cột Kho (đóng góp) */
export const hasKho = (rows: readonly { kho?: string }[]) => rows.some((r) => !!r.kho)
/** Ô Kho: "Kho bán (CN02-K1)". */
export const khoText = (r: { kho?: string; kho_ten?: string }) => (r.kho ? (r.kho_ten && r.kho_ten !== r.kho ? `${r.kho_ten} (${r.kho})` : r.kho) : '')

export function stockTotals(rows: readonly StockRow[]) {
  const t = { qty: 0, amount: 0, transit: 0, max: 0, need: 0 }
  for (const r of rows) {
    t.qty += Number(r.qty) || 0
    t.amount += Number(r.amount) || 0
    t.transit += Number(r.in_transit) || 0
    t.max += Number(r.max) || 0
    t.need += Number(r.need) || 0
  }
  return t
}

/** "Xuất đầy đủ": mọi cột của bảng đang hiện. */
export function stockSheetRows(rows: readonly StockRow[]): SheetCell[][] {
  const k = hasKho(rows)
  return [
    ['STT', 'Mã hàng', 'Tên hàng', ...(k ? ['Kho'] : []), 'Alias', 'Số lượng (ĐVT nhỏ nhất)', 'SL theo ĐVT bán', 'Giá bán', 'SL đi đường', 'Tồn max', 'SL cần nhập', 'ĐVT CB'],
    ...rows.map((r, i) => [
      i + 1, String(r.sku), r.name, ...(k ? [khoText(r)] : []), r.alias ?? '', Number(r.qty) || 0, r.sale_qty_text ?? '', Number(r.price) || 0,
      r.in_transit === undefined ? '' : Number(r.in_transit) || 0, r.max ?? '', r.need ?? '', r.unit,
    ]),
  ]
}

/** Excel "Kiểm đặc biệt": chỉ mã có phát sinh + phát sinh gì + cột ghi SL kiểm thực tế (như exportSpecial của trang cũ). */
export function specialSheetRows(rows: readonly StockRow[], special: Record<string, MovedItem>, from: string, to: string): SheetCell[][] {
  const k = hasKho(rows)
  return [
    [`KIỂM ĐẶC BIỆT — mã có phát sinh ở sổ kho ${rangeLabel(from, to)}`],
    ['STT', 'Mã hàng', 'Tên hàng', ...(k ? ['Kho'] : []), 'SL (ĐVT nhỏ nhất)', 'SL theo ĐVT bán', 'Phát sinh trong kỳ', 'SL kiểm thực tế'],
    ...rows.map((r, i) => [i + 1, String(r.sku), r.name, ...(k ? [khoText(r)] : []), Number(r.qty) || 0, r.sale_qty_text ?? '', special[String(r.sku)]?.summary ?? '', '']),
  ]
}

export const specialFileName = (from: string, to: string) =>
  `kiem-dac-biet-${from.replace(/-/g, '')}${to !== from ? `-${to.replace(/-/g, '')}` : ''}.xlsx`

/* ── Sổ kho theo mặt hàng ─────────────────────────────────────────────────────────────────────────────────────────────── */

// [2026-11-30 Võ Hoàng] "Nhập lại" = hàng khách trả nhập lại kho (MH24 nhap_lai = sổ kho loại sale_return, phiếu hoàn hàng POS).
//   Không gộp ở cột nào khác (Xuất bán là số bán gộp, chưa trừ trả) nên giữ cột, đổi tên cho rõ + chú thích khi rê chuột (đóng góp)
export const LEDGER_COLUMNS = [
  { key: 'ton_dau', label: 'Tồn đầu' },
  { key: 'nhap', label: 'Nhập' },
  { key: 'nhap_lai', label: 'Nhập khách trả', hint: 'Hàng khách trả lại (phiếu hoàn hàng) nhập lại kho. Xuất bán là số bán chưa trừ hàng trả.' },
  { key: 'nhap_nb', label: 'Nhập nội bộ' },
  { key: 'xuat_nb', label: 'Xuất nội bộ' },
  { key: 'xuat_ban', label: 'Xuất bán' },
  { key: 'xuat_tra', label: 'Xuất trả', hint: 'Xuất trả hàng cho nhà cung cấp.' },
  { key: 'xuat_dc', label: 'Xuất điều chỉnh' },
  { key: 'dc_signed', label: 'SL điều chỉnh (±)' },
  { key: 'khac', label: 'Khác' },
  { key: 'ton_cuoi', label: 'Tồn cuối' },
] as const satisfies readonly { key: keyof LedgerRow; label: string; hint?: string }[]
export type LedgerNumKey = (typeof LEDGER_COLUMNS)[number]['key']

export const LEDGER_FILTER_COLUMNS: FilterColumn<LedgerRow>[] = [
  { key: 'sku', value: (r) => r.sku },
  { key: 'ten', value: (r) => r.ten },
  { key: 'dvt', value: (r) => r.dvt },
  { key: 'kho', value: (r) => `${r.kho ?? ''} ${r.kho_ten ?? ''}` },
]

const skuCollator = new Intl.Collator('vi', { numeric: false, sensitivity: 'base' })
/** Sắp theo mã hàng như trang cũ (Intl.Collator 'vi'). */
export const sortBySku = <T extends { sku: string }>(rows: readonly T[]) => [...rows].sort((a, b) => skuCollator.compare(String(a.sku), String(b.sku)))

export function ledgerTotals(rows: readonly LedgerRow[]): Record<LedgerNumKey, number> {
  const t = Object.fromEntries(LEDGER_COLUMNS.map((c) => [c.key, 0])) as Record<LedgerNumKey, number>
  for (const r of rows) for (const c of LEDGER_COLUMNS) t[c.key] += Number(r[c.key]) || 0
  return t
}

export function ledgerSheetRows(rows: readonly LedgerRow[]): SheetCell[][] {
  const k = hasKho(rows)
  return [
    ['STT', 'Mã hàng', 'Tên hàng', ...(k ? ['Kho'] : []), ...LEDGER_COLUMNS.map((c) => c.label), 'ĐVT CB'],
    ...rows.map((r, i) => [i + 1, String(r.sku), r.ten, ...(k ? [khoText(r)] : []), ...LEDGER_COLUMNS.map((c) => Number(r[c.key]) || 0), r.dvt]),
  ]
}

/* ── Thẻ kho chi tiết ─────────────────────────────────────────────────────────────────────────────────────────────────── */

export function stockCardSheetRows(card: StockCard): SheetCell[][] {
  return [
    ['STT', 'Ngày', 'Phiếu', 'Diễn giải', 'Nhập', 'Xuất', 'Tồn lũy kế'],
    ['', '', '', 'Tồn đầu kỳ', '', '', Number(card.ton_dau) || 0],
    ...card.rows.map((r, i) => [
      i + 1, viDateTime(r.ngay), r.phieu, r.dien_giai, Number(r.nhap) > 0 ? Number(r.nhap) : '', Number(r.xuat) > 0 ? Number(r.xuat) : '',
      Number(r.ton_luy_ke) || 0,
    ]),
  ]
}

/* ── Phiếu xuất điều chỉnh ────────────────────────────────────────────────────────────────────────────────────────────── */

const STATUS: Record<string, { label: string; tone: 'default' | 'secondary' | 'destructive' | 'outline' }> = {
  pending: { label: 'Chờ duyệt', tone: 'outline' },
  approved: { label: 'Đã duyệt', tone: 'default' },
  rejected: { label: 'Từ chối', tone: 'destructive' },
  cancelled: { label: 'Đã hủy', tone: 'secondary' },
  converted: { label: 'Đã chuyển đổi', tone: 'secondary' },
  draft: { label: 'Nháp', tone: 'secondary' },
}
/** Nhãn trạng thái như adjStatusBadge của trang cũ (trạng thái lạ: hiện nguyên chữ). */
export function adjStatus(status: string | null | undefined) {
  const s = String(status ?? '').toLowerCase()
  return STATUS[s] ?? { label: s || 'Không rõ', tone: 'secondary' as const }
}

export function adjListSheetRows(rows: readonly AdjRow[]): SheetCell[][] {
  return [
    ['STT', 'Mã phiếu', 'Lý do xuất', 'Trạng thái', 'SL dòng', 'Tổng SL', 'Ngày tạo'],
    ...rows.map((r, i) => [i + 1, r.po_code, r.export_reason_label ?? '', adjStatus(r.status).label, Number(r.total_items) || 0, Number(r.total_quantity) || 0, adjDateTime(r.created_at)]),
  ]
}

export function adjDetailSheetRows(d: AdjDetail): SheetCell[][] {
  return [
    ['STT', 'Mã hàng', 'Tên hàng', 'SL', 'ĐVT'],
    ...d.items.map((it, i) => [i + 1, String(it.product_sku), it.product_name, Number(it.quantity) || 0, it.unit ?? '']),
    [`Tổng: ${d.items.length} dòng`, '', '', d.items.reduce((s, it) => s + (Number(it.quantity) || 0), 0), ''],
  ]
}

/** Ô tìm nhóm hàng: bỏ dấu, không phân biệt hoa thường. */
export const matchText = (text: string, needle: string) => !needle.trim() || foldVietnamese(text).includes(foldVietnamese(needle))
