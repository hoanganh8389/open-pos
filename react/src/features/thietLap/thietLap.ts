// [2026-11-25 Võ Hoàng] Hàm thuần dùng chung của 3 màn Thiết lập — chép đúng phép tính của JS trang cũ (đóng góp)
// Nguồn: assets/js/pos-stock-max.js (hàng có sẵn), assets/js/pos-stock-max-new.js (hàng mới), assets/js/pos-shelf-layout.js (kệ).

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

/* ── Sắp xếp kệ kiểm kho ─────────────────────────────────────────────────────────────────────────────────────────────── */

export type EditShelf = { name: string; skus: string[]; collapsed: boolean }
export type ShelfProduct = { name: string; qty: number; group: string }

/** Mã của shop chưa nằm trong kệ nào, theo thứ tự mặc định. */
export function unplaced(order: string[], shelves: EditShelf[]): string[] {
  const placed = new Set(shelves.flatMap((s) => s.skus))
  return order.filter((k) => !placed.has(k))
}

/** "Bắt đầu từ thứ tự hiện tại": mỗi nhóm hàng = 1 kệ (thu gọn), giữ thứ tự mặc định. */
export function shelvesFromGroups(order: string[], products: Record<string, ShelfProduct>): EditShelf[] {
  const map = new Map<string, EditShelf>()
  for (const k of order) {
    const g = products[k]?.group || 'Chưa phân nhóm'
    if (!map.has(g)) map.set(g, { name: g.slice(0, 60), skus: [], collapsed: true })
    map.get(g)!.skus.push(k)
  }
  return [...map.values()]
}

/** Thứ tự mặc định (như trang cũ): theo thứ tự nhóm hàng chiến lược, rồi theo mã. */
export function defaultOrder<T extends { sku: string; strategic_sort_order?: number | null }>(rows: T[]): T[] {
  const ord = (r: T) => {
    const n = Number(r.strategic_sort_order)
    return r.strategic_sort_order !== null && r.strategic_sort_order !== undefined && Number.isFinite(n) ? n : 9e15
  }
  return [...rows].sort((a, b) => (ord(a) !== ord(b) ? ord(a) - ord(b) : String(a.sku).localeCompare(String(b.sku))))
}

export type SheetImport =
  | { error: string }
  | { shelves: EditShelf[]; count: number; dup: number; unknown: number; fileNames: Record<string, string> }

/**
 * Đọc bảng Excel (mảng dòng): tìm dòng tiêu đề có "Mã hàng" trong 20 dòng đầu; cột Kệ (ô trống lấy kệ dòng trên), cột Tên hàng (để
 * nhớ tên mã shop chưa có). Bỏ mã trùng. Không có cột Kệ → 1 kệ "Thứ tự kiểm". Y như trang cũ.
 */
export function parseShelfSheet(m: unknown[][], products: Record<string, unknown>): SheetImport {
  let hr = -1
  let cSku = -1
  for (let r = 0; r < Math.min(m.length, 20) && hr < 0; r++) {
    const row = m[r] ?? []
    for (let c = 0; c < row.length; c++) {
      const h = fold(row[c])
      if (h === 'ma hang' || h === 'ma' || h === 'sku' || h === 'ma sp' || h === 'ma san pham') {
        hr = r
        cSku = c
      }
    }
  }
  if (hr < 0) return { error: 'Không thấy cột "Mã hàng" ở dòng tiêu đề. Dùng file mẫu để nhập cho đúng.' }
  let cShelf = -1
  let cName = -1
  ;(m[hr] ?? []).forEach((v, c) => {
    const h = fold(v)
    if (h === 'ke' || h === 'ten ke' || h === 'vi tri') cShelf = c
    if (h === 'ten hang' || h === 'ten' || h === 'ten sp' || h === 'ten san pham') cName = c
  })
  const list: EditShelf[] = []
  const byName: Record<string, EditShelf> = {}
  const seen = new Set<string>()
  const fileNames: Record<string, string> = {}
  let cur = cShelf >= 0 ? '' : 'Thứ tự kiểm'
  let dup = 0
  let unknown = 0
  for (let i = hr + 1; i < m.length; i++) {
    const row = m[i] ?? []
    const sku = String(row[cSku] ?? '').trim()
    if (cShelf >= 0 && String(row[cShelf] ?? '').trim()) cur = String(row[cShelf]).trim().slice(0, 60)
    if (!sku) continue
    if (seen.has(sku)) {
      dup++
      continue
    }
    seen.add(sku)
    if (!products[sku]) {
      unknown++
      if (cName >= 0 && String(row[cName] ?? '').trim()) fileNames[sku] = String(row[cName]).trim()
    }
    const name = cur || 'Kệ 1'
    if (!byName[name]) {
      byName[name] = { name, skus: [], collapsed: false }
      list.push(byName[name])
    }
    byName[name].skus.push(sku)
  }
  if (!seen.size) return { error: 'File không có mã hàng nào.' }
  return { shelves: list, count: seen.size, dup, unknown, fileNames }
}

/** Kéo thả / chuyển kệ: bỏ mã khỏi chỗ cũ rồi chèn vào kệ `to` trước vị trí `before` (-1 = cuối kệ). */
export function moveSku(shelves: EditShelf[], sku: string, to: number, before = -1): EditShelf[] {
  if (before >= 0 && shelves[to]?.skus[before] === sku) return shelves
  const next = shelves.map((s) => ({ ...s, skus: s.skus.filter((k) => k !== sku) }))
  const target = next[to]
  if (!target) return shelves
  const at = before >= 0 ? target.skus.indexOf(shelves[to]!.skus[before] ?? '') : -1
  if (at >= 0) target.skus.splice(at, 0, sku)
  else target.skus.push(sku)
  return next
}

/** Đổi chỗ kệ: đưa kệ `from` tới vị trí `to`. */
export function moveShelf(shelves: EditShelf[], from: number, to: number): EditShelf[] {
  if (from === to || from < 0 || to < 0 || from >= shelves.length || to >= shelves.length) return shelves
  const next = [...shelves]
  const [s] = next.splice(from, 1)
  next.splice(to, 0, s!)
  return next
}
