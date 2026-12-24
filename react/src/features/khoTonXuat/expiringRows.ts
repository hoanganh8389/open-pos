// [2026-12-22] Phép tính của màn "Theo dõi sản phẩm" — chép đúng luật của trang cũ templates/front/pos-expiring.php (JS inline) và
// bảng chung pos-smart-grid / pos-table-excel-tools. Hàm thuần, test so với bản chạy thật trang cũ (mocks/fixtures/expiring-products.legacy.json).
import type { ExpiringEntry, ExpiringProduct } from '@/api/expiringProducts'
import type { SheetCell } from '@/shared/excel'
import type { FilterColumn } from '@/shared/table/columnFilter'

export type DaysTone = 'critical' | 'warning' | 'normal'
export type DaysMeta = { tone: DaysTone; text: string }

/**
 * Nhãn số ngày còn lại (getDaysMeta cũ): không có ngày → "Chưa có date"; âm → "Đã quá hạn N ngày" (đỏ); ≤ 7 ngày đỏ; ≤ 15 ngày vàng;
 * còn lại xanh. Số ngày do máy chủ tính theo múi giờ cửa hàng — máy bán không tự tính lại.
 */
export function daysMeta(days: number | null | undefined): DaysMeta {
  if (days === null || days === undefined || Number.isNaN(Number(days))) return { tone: 'normal', text: 'Chưa có date' }
  const n = Number(days)
  if (n < 0) return { tone: 'critical', text: `Đã quá hạn ${Math.abs(n)} ngày` }
  if (n <= 7) return { tone: 'critical', text: `Còn ${n} ngày` }
  if (n <= 15) return { tone: 'warning', text: `Còn ${n} ngày` }
  return { tone: 'normal', text: `Còn ${n} ngày` }
}

/** Ô HSD (renderAlertCell cũ): ngày HSD sớm nhất; sản phẩm không có ngày nào thì chữ theo số ngày. Màu theo số ngày ít nhất. */
export function hsdCell(p: ExpiringProduct): DaysMeta {
  const meta = daysMeta(p.min_days_remaining)
  const nearest = p.earliest_exp_date_formatted || '—'
  return { tone: meta.tone, text: nearest && nearest !== 'Không HSD' ? nearest : meta.text }
}

const MAX = Number.MAX_SAFE_INTEGER
const order = (p: ExpiringProduct) => (Number.isFinite(Number(p.strategic_sort_order)) ? Number(p.strategic_sort_order) : MAX)

/** Thứ tự mặc định (compareProductsForDisplay cũ): có nhóm chiến lược trước, rồi thứ tự nhóm, rồi tên theo tiếng Việt. */
export function compareForDisplay(a: ExpiringProduct, b: ExpiringProduct): number {
  const sa = a.is_strategic_group ? 0 : 1
  const sb = b.is_strategic_group ? 0 : 1
  if (sa !== sb) return sa - sb
  const oa = order(a)
  const ob = order(b)
  if (oa !== ob) return oa - ob
  return String(a.product_name ?? '').localeCompare(String(b.product_name ?? ''), 'vi')
}

export const displayOrder = (rows: readonly ExpiringProduct[]) => [...rows].sort(compareForDisplay)

/** Chip nhóm chiến lược (getStrategicGroupOptions cũ): nhãn + số sản phẩm, xếp theo thứ tự nhóm rồi tên. */
export function groupOptions(rows: readonly ExpiringProduct[]) {
  const counts = new Map<string, number>()
  const orders = new Map<string, number>()
  for (const p of rows) {
    for (const g of p.strategic_groups ?? []) {
      if (!g) continue
      counts.set(g, (counts.get(g) ?? 0) + 1)
      orders.set(g, Math.min(orders.get(g) ?? MAX, order(p)))
    }
  }
  return [...counts.keys()]
    .sort((x, y) => (orders.get(x)! - orders.get(y)!) || x.localeCompare(y, 'vi'))
    .map((name) => ({ name, count: counts.get(name)!, order: orders.get(name)! }))
}

/** Lọc nhóm: chọn nhiều, sản phẩm khớp một trong các nhóm đang chọn; chưa chọn nhóm nào = mọi sản phẩm. */
export function filterGroups(rows: readonly ExpiringProduct[], groups: readonly string[]) {
  if (!groups.length) return [...rows]
  return rows.filter((p) => (p.strategic_groups ?? []).some((g) => groups.includes(g)))
}

/** Chữ để lọc cột HSD: chữ đang hiện + chuỗi tìm của trang cũ ("dd/mm/yyyy Còn N ngày", "Không HSD"). */
export function hsdSearchText(p: ExpiringProduct): string {
  const legacy = [p.earliest_exp_date_formatted || '', p.min_days_remaining === null || p.min_days_remaining === undefined ? '' : `Còn ${p.min_days_remaining} ngày`].join(' ')
  return `${hsdCell(p).text} ${legacy}`
}

/** Sáu ô lọc cột của trang cũ. Chữ: bỏ dấu, không phân biệt hoa thường (trang cũ phân biệt dấu). Số: so chữ số ("45.000", "7,5"). */
export const EXPIRING_FILTER_COLUMNS: FilterColumn<ExpiringProduct>[] = [
  { key: 'sku', value: (p) => p.sku ?? '' },
  { key: 'product', value: (p) => p.product_name ?? '' },
  { key: 'price', value: (p) => Number(p.sale_price) || 0, kind: 'number' },
  { key: 'quantity', value: (p) => Number(p.total_qty) || 0, kind: 'number' },
  { key: 'maxqty', value: (p) => Number(p.max_qty) || 0, kind: 'number' },
  { key: 'expiry', value: hsdSearchText },
]

/** Cột sắp xếp (GridSortHeader). HSD theo số ngày còn lại; sản phẩm không có ngày luôn nằm cuối. */
export const EXPIRING_SORT_COLUMNS = [
  { key: 'sku', value: (p: ExpiringProduct) => p.sku ?? '' },
  { key: 'product', value: (p: ExpiringProduct) => p.product_name ?? '' },
  { key: 'price', value: (p: ExpiringProduct) => Number(p.sale_price) || 0 },
  { key: 'quantity', value: (p: ExpiringProduct) => Number(p.total_qty) || 0 },
  { key: 'maxqty', value: (p: ExpiringProduct) => Number(p.max_qty) || 0 },
  { key: 'expiry', value: (p: ExpiringProduct) => (p.min_days_remaining === null || p.min_days_remaining === undefined ? '' : Number(p.min_days_remaining)) },
]

/** Chip thông tin + chân bảng trên các dòng đang hiện (renderUnifiedMeta cũ + chân bảng pos-smart-grid). */
export function expiringTotals(rows: readonly ExpiringProduct[]) {
  let qty = 0
  let max = 0
  let tracking = 0
  for (const p of rows) {
    qty += Number(p.total_qty) || 0
    max += Number(p.max_qty) || 0
    if (p.is_tracking) tracking++
  }
  return { products: rows.length, tracking, nonTracking: rows.length - tracking, qty: round(qty), max: round(max) }
}

const round = (n: number) => Math.round(n * 1000) / 1000

export type DetailRow = { key: string; exp: string; days: number | null; quantity: number }

/**
 * Hộp chi tiết (buildDetailRows cũ): cộng số lượng các lô / HSD cùng ngày, xếp theo số ngày còn lại, mốc không HSD cuối.
 * Khác trang cũ: trang cũ coi 0 ngày là 99999 (`0 || 99999`) nên hàng hết hạn hôm nay bị đẩy xuống cuối — ở đây xếp đúng.
 */
export function detailRows(p: ExpiringProduct): DetailRow[] {
  const bucket = new Map<string, DetailRow>()
  for (const e of (p.expiry_entries ?? []) as ExpiringEntry[]) {
    const key = e.exp_date || e.exp_date_formatted || 'unknown'
    const row = bucket.get(key) ?? { key, exp: e.exp_date_formatted || '—', days: e.days_remaining ?? null, quantity: 0 }
    row.quantity = round(row.quantity + (Number(e.quantity) || 0))
    bucket.set(key, row)
  }
  return [...bucket.values()].sort((a, b) => (a.days ?? MAX) - (b.days ?? MAX))
}

export const num = (n: number) => n.toLocaleString('vi-VN', { maximumFractionDigits: 3 })
export const price = (n: number) => `${(Number(n) || 0).toLocaleString('vi-VN')} đ`

export const EXPIRING_SHEET_HEADER = ['#', 'SKU', 'Sản phẩm', 'Giá', 'SL', 'Tồn max', 'HSD']
export const EXPIRING_SHEET_WIDTHS = [6, 16, 44, 14, 10, 10, 16]

/**
 * Tệp Excel (pos-table-excel-tools cũ): các dòng đang hiện theo thứ tự đang xem, SKU giữ dạng chữ, số là số, dòng tổng cuối.
 * Khác trang cũ: dòng tổng không cộng cột Giá (trang cũ cộng đơn giá của mọi dòng — con số không có nghĩa nghiệp vụ).
 */
export function expiringSheetRows(rows: readonly ExpiringProduct[]): SheetCell[][] {
  const t = expiringTotals(rows)
  return [
    EXPIRING_SHEET_HEADER,
    ...rows.map((p, i) => [i + 1, p.sku ?? '', p.product_name ?? '', Number(p.sale_price) || 0, Number(p.total_qty) || 0, Number(p.max_qty) || 0, hsdCell(p).text]),
    [t.products, '', '', '', t.qty, t.max, ''],
  ]
}

/** Tên tệp như trang cũ: thong-ke-san-pham-han-dung-dd-mm-yyyy.xlsx (ngày yyyy-mm-dd của máy bán). */
export const expiringFileName = (isoDay: string) => `thong-ke-san-pham-han-dung-${isoDay.slice(8, 10)}-${isoDay.slice(5, 7)}-${isoDay.slice(0, 4)}.xlsx`
