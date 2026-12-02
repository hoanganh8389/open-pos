// [2026-11-25 Võ Hoàng] Hàm thuần dùng chung của 3 màn Thiết lập — chép đúng phép tính của JS trang cũ (đóng góp)
// Nguồn: assets/js/pos-stock-max.js (hàng có sẵn), assets/js/pos-stock-max-new.js (hàng mới). [2026-12-02 Võ Hoàng] ot-chuong: bỏ màn "Sắp xếp kệ kiểm kho" (đóng góp).

/* ── Số ───────────────────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Số lượng gọn: 7 / 7.5 (bỏ số 0 thừa) — như qty() trang cũ. Trống / sai → ''. */
export function qty(value: unknown): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(String(value).replace(',', '.'))
  if (Number.isNaN(n)) return ''
  return Number.isInteger(n) ? String(n) : String(n).replace(/0+$/, '').replace(/\.$/, '')
}

/** Ô số người gõ: trống → null, sai → false, đúng → số (chấp nhận dấu phẩy) — như numberValue() trang cũ. */
export function numberValue(value: unknown): number | null | false {
  if (value === null || value === undefined || String(value).trim() === '') return null
  const n = Number(String(value).replace(',', '.'))
  return Number.isNaN(n) ? false : n
}

/** Tiền: "125.000 đ" (trang cũ: toLocaleString('vi-VN') + ' đ'). */
export function money(value: unknown): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(value || 0)
  if (Number.isNaN(n)) return ''
  return `${n.toLocaleString('vi-VN')} đ`
}

/** Bỏ dấu, thường hoá để tìm (đ → d). */
export function fold(s: unknown): string {
  return String(s ?? '')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .replace(/đ/g, 'd')
    .replace(/Đ/g, 'D')
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim()
}

/* ── Đăng ký max hàng có sẵn ──────────────────────────────────────────────────────────────────────────────────────────── */

export type Warning = { text: string; tone: 'muted' | 'danger' | 'success'; row: '' | 'changed' | 'invalid' }

/** Cảnh báo một dòng ở bảng tạo phiếu (warningFor() trang cũ). */
export function warningFor(current: number, proposed: number | null | false): Warning {
  if (proposed === null) return { text: '-', tone: 'muted', row: '' }
  if (proposed === false) return { text: 'Max mới không hợp lệ', tone: 'danger', row: 'invalid' }
  if (Math.abs(proposed - current) > 0.0001) return { text: `Sẽ cập nhật: ${qty(current)} → ${qty(proposed)}`, tone: 'success', row: 'changed' }
  return { text: 'Không đổi, sẽ bỏ qua', tone: 'danger', row: '' }
}

export type ProductRow = {
  product_sku: string
  product_name: string
  current_max_qty: string
  sell_speed_avg?: number
  sell_speed_window_days?: number
  sell_speed_total?: number
  has_sales?: boolean
}
/** Những gì người dùng đã gõ ở một dòng (giữ cả số sai / chỉ có ghi chú, như state.changedProducts trang cũ). */
export type Change = { product: ProductRow; raw: string; proposed: number | null | false; note: string }

export const currentMax = (p: { current_max_qty?: unknown }) => (numberValue(p.current_max_qty || 0) || 0) as number

/** Dòng đem đi tạo phiếu: chỉ dòng có Max mới hợp lệ và khác Max hiện tại (collectCreateItems() trang cũ). */
export function collectCreateItems(changes: Record<string, Change>) {
  const items: { product_sku: string; proposed_max_qty: number; shop_note: string }[] = []
  for (const [sku, c] of Object.entries(changes)) {
    const proposed = c.proposed
    if (proposed === null || proposed === false || Math.abs(proposed - currentMax(c.product)) <= 0.0001) continue
    items.push({ product_sku: sku, proposed_max_qty: proposed, shop_note: c.note || '' })
  }
  return items
}

/** Kết quả tải sản phẩm: dòng đã gõ lên đầu (kể cả mã không có trong kết quả tìm), rồi tới phần còn lại — như loadProducts() cũ. */
export function mergeLoaded(loaded: ProductRow[], changes: Record<string, Change>): ProductRow[] {
  const seen = new Set<string>()
  const changed: ProductRow[] = []
  const rest: ProductRow[] = []
  for (const p of loaded) {
    seen.add(p.product_sku)
    ;(changes[p.product_sku] ? changed : rest).push(p)
  }
  for (const [sku, c] of Object.entries(changes)) if (!seen.has(sku)) changed.unshift(c.product)
  return [...changed, ...rest]
}

export type SpeedMap = Record<string, { avg?: number; window_days?: number; total?: number; has_sales?: boolean }>

/** Gắn tốc độ bán rồi xếp: đã điền → có bán (tổng bán giảm dần) → không bán — như loadSellSpeed() cũ. */
export function applySellSpeed(products: ProductRow[], speed: SpeedMap, changes: Record<string, Change>): ProductRow[] {
  const filled: ProductRow[] = []
  const withSales: ProductRow[] = []
  const without: ProductRow[] = []
  for (const p0 of products) {
    const s = speed[p0.product_sku]
    const p: ProductRow = s
      ? { ...p0, sell_speed_avg: s.avg, sell_speed_window_days: s.window_days, sell_speed_total: s.total, has_sales: !!s.has_sales }
      : { ...p0, has_sales: false }
    if (changes[p.product_sku]) filled.push(p)
    else if (p.has_sales) withSales.push(p)
    else without.push(p)
  }
  withSales.sort((a, b) => (b.sell_speed_total || 0) - (a.sell_speed_total || 0))
  return [...filled, ...withSales, ...without]
}

/** Cảnh báo một dòng ở phần rà soát phiếu (renderDetailRows() cũ). */
export function detailWarnings(item: {
  snapshot_changed?: boolean
  latest_max_qty?: string
  current_max_qty?: unknown
  current_max_qty_display?: string
  proposed_max_qty?: unknown
}): string[] {
  const out: string[] = []
  if (item.snapshot_changed) {
    out.push(`⚠️ Max hiện tại (${item.latest_max_qty || '0'}) đã khác lúc tạo phiếu (${item.current_max_qty_display || qty(item.current_max_qty)})`)
  }
  const cur = (numberValue(item.latest_max_qty || item.current_max_qty || 0) || 0) as number
  const prop = (numberValue(item.proposed_max_qty || 0) || 0) as number
  if (Math.abs(prop - cur) <= 0.0001 && prop > 0) out.push(`Max đề xuất (${qty(prop)}) = Max hiện tại, không có thay đổi`)
  return out
}

/** Màu nhãn trạng thái phiếu. */
export function statusTone(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
  if (status === 'approved' || status === 'applied') return 'default'
  if (status === 'cancelled') return 'destructive'
  if (status === 'submitted' || status === 'open') return 'secondary'
  return 'outline'
}

/* ── Đăng ký max hàng mới ─────────────────────────────────────────────────────────────────────────────────────────────── */

const LOG_LABELS: Record<string, string> = {
  warehouse_update_cell: 'Kho cập nhật ô đăng ký',
  shop_update_cell: 'Shop cập nhật ô đăng ký',
  create_request: 'Tạo phiếu',
  update_item_sku: 'Cập nhật SKU',
  update_item_name: 'Cập nhật tên hàng',
  delete_item: 'Xóa dòng sản phẩm',
  approve_request: 'Duyệt phiếu',
  cancel_request: 'Hủy phiếu',
  apply_request: 'Áp dụng tồn max',
}
export const logActionLabel = (action: string | null | undefined) => (action ? (LOG_LABELS[action] ?? action) : '')

/** Ô tìm shop: tên, mã, website, ID (shopSearchText() cũ). */
export const shopMatches = (shop: { name?: string; code?: string | null; site_url?: string | null; blog_id?: unknown }, keyword: string) =>
  !keyword || fold([shop.name, shop.code, shop.site_url, shop.blog_id].join(' ')).includes(fold(keyword))

/** Trạng thái ô SKU khi đang gõ (markSkuDirty() cũ). */
export function skuStatus(value: string, saved: string, globalId: string): { text: string; tone: 'valid' | 'warning' } {
  const v = value.trim()
  if (!v) return { text: 'Chưa có SKU', tone: 'warning' }
  if (v === saved.trim() && globalId) return { text: 'Đã khớp global', tone: 'valid' }
  if (v === saved.trim() && !globalId) return { text: 'Cần lưu SKU để kiểm tra global', tone: 'warning' }
  return { text: 'Bấm Lưu SKU để kiểm tra global', tone: 'warning' }
}
