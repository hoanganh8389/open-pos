// [2026-11-25 Võ Hoàng] Excel của 2 màn đăng ký max: xuất danh sách / chi tiết phiếu, mẫu + đọc file nhập sản phẩm hàng mới (đóng góp)
// Trang cũ trỏ nút "Xuất Excel" / "Tải mẫu Excel" / "Nhập Excel" tới admin-post / lớp PHP không có (bấm là lỗi) nên màn React tự dựng
// tệp trong trình duyệt. Bố cục cột theo TGS_POS_Stock_Max_Xlsx_Writer (includes/stock-max/class-tgs-pos-stock-max-xlsx-writer.php).
// Nhập Excel CHỈ điền form tạo phiếu — lưu vẫn qua REST tạo phiếu sẵn có (POST tgs-pos/v1/stock-max/new = AJAX tgs_pos_smr_create_request).

import type { ExDetail, ExRow, GlobalProduct, NwDetail, NwRow, SmrShop } from '@/api/thietLap'
import type { SheetCell, SheetSpec } from '@/shared/excel'
import { fold, logActionLabel, numberValue } from './thietLap'

/** Số cho ô Excel: trống / sai → '' (như number_or_blank() của PHP). */
const n = (v: unknown): SheetCell => {
  const x = numberValue(v)
  return x === null || x === false ? '' : x
}
const t = (v: unknown): string => (v === null || v === undefined ? '' : String(v))

/* ── Đăng ký max hàng có sẵn ──────────────────────────────────────────────────────────────────────────────────────────── */

export const EX_LIST_HEADERS = ['Mã phiếu', 'Tiêu đề', 'Shop', 'Trạng thái', 'Số SKU', 'Tóm tắt / ghi chú shop', 'Ghi chú kho', 'Tạo lúc', 'Cập nhật lúc']

export function exListSheet(rows: readonly ExRow[]): SheetSpec {
  return {
    name: 'Phiếu đăng ký max',
    rows: [
      EX_LIST_HEADERS,
      ...rows.map((r) => [
        t(r.request_code), t(r.request_title), t(r.shop_blog_name_cache), t(r.status_label || r.status), n(r.changed_count || r.item_count || 0),
        t(r.summary || r.note), t(r.warehouse_note), t(r.created_at), t(r.updated_at),
      ]),
    ],
    widths: [18, 32, 24, 16, 8, 40, 30, 18, 18],
  }
}

export const EX_DETAIL_HEADERS = ['SKU', 'Tên hàng', 'Max lúc tạo phiếu', 'Max hiện tại', 'Max shop đề xuất', 'Max kho chốt', 'Ghi chú shop', 'Ghi chú kho', 'Cảnh báo']
export const LOG_HEADERS = ['Thời gian', 'Thao tác', 'User', 'Blog', 'Nội dung']

/** Chi tiết phiếu như build_existing_sheet_xml() (đầu phiếu 2 dòng, dòng 4 tiêu đề cột) + sheet "Lịch sử". */
export function exDetailSheets(d: ExDetail): SheetSpec[] {
  const r = d.request
  const items = d.items.map((it) => [
    t(it.product_sku), t(it.product_name), n(it.current_max_qty), n(it.latest_max_qty), n(it.proposed_max_qty), n(it.warehouse_max_qty),
    t(it.shop_note), t(it.warehouse_note), it.snapshot_changed ? 'Max hiện tại đã khác max lúc tạo phiếu' : '',
  ])
  return [
    {
      name: 'Chi tiết',
      rows: [
        ['Mã phiếu', t(r.request_code), 'Shop', t(r.shop_blog_name_cache), 'Trạng thái', t(r.status_label || r.status)],
        ['Ghi chú shop', t(r.note), 'Ghi chú kho', t(r.warehouse_note)],
        [],
        EX_DETAIL_HEADERS,
        ...items,
      ],
      widths: [18, 48, 16, 14, 16, 14, 30, 30, 34],
    },
    logSheet(d.logs, (a) => t(a)),
  ]
}

function logSheet(logs: ExDetail['logs'], label: (action: string | null | undefined) => string): SheetSpec {
  return {
    name: 'Lịch sử',
    rows: [LOG_HEADERS, ...logs.map((l) => [t(l.created_at), label(l.action), n(l.actor_user_id), n(l.actor_blog_id), t(l.note || l.new_value)])],
    widths: [20, 28, 8, 8, 60],
  }
}

/* ── Đăng ký max hàng mới ─────────────────────────────────────────────────────────────────────────────────────────────── */

export const NW_LIST_HEADERS = ['Mã phiếu', 'Tiêu đề', 'Trạng thái', 'Số sản phẩm', 'Số shop thật', 'Ô đã điền']

export function nwListSheet(rows: readonly NwRow[]): SheetSpec {
  return {
    name: 'Phiếu đăng ký max',
    rows: [
      NW_LIST_HEADERS,
      ...rows.map((r) => [t(r.request_code), t(r.request_title), t(r.status_label || r.status), n(r.item_count ?? 0), n(r.real_shop_count || r.shop_count || 0), n(r.filled_cells || 0)]),
    ],
    widths: [18, 36, 16, 12, 12, 10],
  }
}

type NwValues = Record<string, Record<string, { max_qty?: unknown; note?: string | null }>>
const valuesOf = (d: NwDetail): NwValues => (Array.isArray(d.values) ? {} : (d.values as NwValues))

/**
 * Ma trận sản phẩm × shop như build_sheet_xml(): 2 dòng tiêu đề (mã shop / tên shop), mỗi dòng: SKU, tên, ảnh (URL — tệp tạo trong
 * trình duyệt không nhúng ảnh), giá đề xuất, tổng max, max từng shop. Thêm sheet "Ghi chú shop" (ô có ghi chú) và "Lịch sử".
 */
export function nwDetailSheets(d: NwDetail): SheetSpec[] {
  const values = valuesOf(d)
  const codes = d.shops.map((s) => t(s.target_blog_code_cache) || t(s.target_blog_id))
  const names = d.shops.map((s) => t(s.target_blog_name_cache))
  const rows: SheetCell[][] = [
    ['Mã SKU', 'Tên hàng', 'Hình ảnh (URL)', 'Giá bán lẻ đề xuất', 'Tổng cộng', ...codes],
    ['', '', '', '', '', ...names],
  ]
  const notes: SheetCell[][] = [['Mã SKU', 'Tên hàng', 'Shop', 'Max', 'Ghi chú']]
  for (const it of d.items) {
    const rv = values[t(it.request_item_id)] ?? {}
    const cells = d.shops.map((s) => n(rv[t(s.request_shop_id)]?.max_qty))
    const total = cells.reduce<number>((sum, c) => sum + (typeof c === 'number' ? c : 0), 0)
    rows.push([t(it.product_sku), t(it.product_name), t(it.thumbnail_url), n(it.suggested_price), total, ...cells])
    d.shops.forEach((s, i) => {
      const note = rv[t(s.request_shop_id)]?.note
      if (note) notes.push([t(it.product_sku), t(it.product_name), `${codes[i]} — ${names[i]}`, cells[i]!, note])
    })
  }
  return [
    { name: 'Đăng ký max', rows, widths: [16, 40, 30, 16, 10, ...d.shops.map(() => 12)] },
    { name: 'Ghi chú shop', rows: notes, widths: [16, 40, 30, 8, 40] },
    logSheet(d.logs, logActionLabel),
  ]
}

/* ── Mẫu + nhập Excel sản phẩm (form tạo phiếu hàng mới) ──────────────────────────────────────────────────────────────── */

/** Cột sheet "San pham" — đúng các ô của form "Nhập sản phẩm mới" (payload products của tgs_pos_smr_create_request). */
export const NW_TEMPLATE_HEADERS = ['Mã SKU global', 'Tên hàng *', 'URL hình ảnh *', 'Giá bán lẻ đề xuất', 'Barcode NCC', 'Mô tả']
export const NW_SHOP_HEADERS = ['Chọn (x)', 'Mã shop', 'Tên shop', 'Blog ID']

/** Mẫu: sheet "San pham" (2 dòng ví dụ như mẫu PHP) + sheet "Shop" liệt kê shop con thật — đánh x cột "Chọn" để chọn shop. */
export function nwTemplateSheets(shops: readonly SmrShop[]): SheetSpec[] {
  return [
    {
      name: 'San pham',
      rows: [
        NW_TEMPLATE_HEADERS,
        ['', 'Sản phẩm demo A 400g', 'https://example.com/anh-a.jpg', 380000, '8930000000012', ''],
        ['', 'Sản phẩm demo B 800g', 'https://example.com/anh-b.jpg', 420000, '8930000000029', ''],
      ],
      widths: [16, 42, 40, 18, 18, 30],
    },
    { name: 'Shop', rows: [NW_SHOP_HEADERS, ...shops.map((s) => ['', t(s.code), t(s.name), n(s.blog_id)])], widths: [9, 14, 36, 9] },
  ]
}

export type NwImportRow = {
  row_number: number
  product_sku: string
  global_product_name_id: string
  product_name: string
  thumbnail_url: string
  suggested_price: string
  supplier_barcode: string
  product_description: string
  errors: string[]
}

const COLS = {
  sku: ['ma sku global', 'ma sku', 'sku', 'ma hang'],
  name: ['ten hang', 'ten hang *', 'ten san pham', 'ten'],
  image: ['url hinh anh', 'url hinh anh *', 'hinh anh', 'url anh', 'anh', 'image', 'thumbnail'],
  price: ['gia ban le de xuat', 'gia de xuat', 'gia'],
  barcode: ['barcode ncc', 'ma barcode', 'barcode'],
  desc: ['mo ta'],
} as const
type ColKey = keyof typeof COLS

const head = (v: unknown) => fold(v).replace(/\s*\*$/, '').trim()

function findHeader(m: unknown[][], must: (cols: Partial<Record<ColKey, number>>) => boolean, keys: readonly ColKey[]) {
  for (let r = 0; r < Math.min(m.length, 20); r++) {
    const cols: Partial<Record<ColKey, number>> = {}
    ;(m[r] ?? []).forEach((v, c) => {
      const h = head(v)
      for (const k of keys) if (cols[k] === undefined && (COLS[k] as readonly string[]).includes(h)) cols[k] = c
    })
    if (must(cols)) return { row: r, cols }
  }
  return null
}

const isUrl = (s: string) => /^https?:\/\/\S+$/i.test(s)

/**
 * Đọc sheet sản phẩm: dòng tiêu đề (trong 20 dòng đầu) phải có cột "Tên hàng" và "URL hình ảnh". Bỏ dòng trống; kiểm giá (số ≥ 0),
 * dạng URL ảnh. Thiếu tên / ảnh kiểm sau khi đối chiếu SKU global (SKU khớp thì lấy tên, ảnh của sản phẩm global — như máy chủ).
 */
export function parseNwProductSheet(m: unknown[][]): { rows: NwImportRow[]; error?: string } {
  const found = findHeader(m, (c) => c.name !== undefined || c.image !== undefined, Object.keys(COLS) as ColKey[])
  const missing = [found?.cols.name === undefined && '"Tên hàng"', found?.cols.image === undefined && '"URL hình ảnh"'].filter(Boolean)
  if (!found || missing.length) return { rows: [], error: `Thiếu cột bắt buộc: ${missing.join(', ') || '"Tên hàng", "URL hình ảnh"'}. Dùng file mẫu để nhập cho đúng.` }
  const { row: hr, cols } = found
  const cell = (row: unknown[], k: ColKey) => (cols[k] === undefined ? '' : String(row[cols[k]!] ?? '').trim())
  const rows: NwImportRow[] = []
  for (let i = hr + 1; i < m.length; i++) {
    const row = m[i] ?? []
    const r: NwImportRow = {
      row_number: i + 1,
      product_sku: cell(row, 'sku'),
      global_product_name_id: '',
      product_name: cell(row, 'name'),
      thumbnail_url: cell(row, 'image'),
      suggested_price: cell(row, 'price'),
      supplier_barcode: cell(row, 'barcode'),
      product_description: cell(row, 'desc'),
      errors: [],
    }
    if (!r.product_sku && !r.product_name && !r.thumbnail_url && !r.suggested_price && !r.supplier_barcode && !r.product_description) continue
    if (r.suggested_price) {
      const p = numberValue(r.suggested_price.replace(/[.\s](?=\d{3}(\D|$))/g, ''))
      if (p === false || p === null || p < 0) r.errors.push('Giá bán lẻ đề xuất không hợp lệ')
      else r.suggested_price = String(p)
    }
    if (r.thumbnail_url && !isUrl(r.thumbnail_url)) r.errors.push('URL hình ảnh phải bắt đầu bằng http:// hoặc https://')
    rows.push(r)
  }
  if (!rows.length) return { rows, error: 'File không có dòng sản phẩm nào.' }
  return { rows }
}

/**
 * Đối chiếu SKU global (khớp đúng mã, không phân biệt hoa thường — dùng ô tìm sản phẩm global sẵn có) rồi kiểm tên / ảnh bắt buộc.
 * SKU không khớp → lỗi dòng (máy chủ chỉ nhận SKU qua sản phẩm global).
 */
export async function resolveNwImport(rows: readonly NwImportRow[], search: (sku: string) => Promise<GlobalProduct[]>): Promise<NwImportRow[]> {
  const out: NwImportRow[] = []
  for (const r0 of rows) {
    const r = { ...r0, errors: [...r0.errors] }
    if (r.product_sku) {
      const want = r.product_sku.toLowerCase()
      let hit: GlobalProduct | undefined
      try {
        hit = (await search(r.product_sku)).find((g) => String(g.global_product_sku ?? '').trim().toLowerCase() === want)
      } catch {
        hit = undefined
      }
      if (!hit) r.errors.push(`Không tìm thấy sản phẩm global có SKU ${r.product_sku}`)
      else {
        r.global_product_name_id = String(hit.global_product_name_id)
        r.product_sku = hit.global_product_sku
        r.product_name ||= hit.global_product_name ?? ''
        r.thumbnail_url ||= hit.global_product_thumbnail ?? ''
        if (!r.suggested_price && hit.global_product_price_after_tax) r.suggested_price = String(hit.global_product_price_after_tax)
        r.supplier_barcode ||= hit.global_product_barcode_main ?? ''
      }
    }
    if (!r.product_name) r.errors.push('Thiếu tên hàng')
    if (!r.thumbnail_url) r.errors.push('Thiếu URL hình ảnh')
    out.push(r)
  }
  return out
}

/**
 * Sheet "Shop" (không bắt buộc): cột "Mã shop" hoặc "Blog ID"; có cột "Chọn" thì chỉ lấy dòng đánh dấu (x / 1 / có), không có thì lấy
 * mọi dòng. Shop không có trong danh sách shop con thật → lỗi. Không có sheet → null (giữ lựa chọn shop đang có trên form).
 */
export function parseNwShopSheet(m: unknown[][] | null, shops: readonly SmrShop[]): { ids: number[]; errors: string[] } | null {
  if (!m) return null
  let hr = -1
  let cCode = -1
  let cId = -1
  let cPick = -1
  for (let r = 0; r < Math.min(m.length, 20) && hr < 0; r++) {
    ;(m[r] ?? []).forEach((v, c) => {
      const h = head(v)
      if (h === 'ma shop' || h === 'ma') cCode = c
      if (h === 'blog id' || h === 'id') cId = c
      if (h.startsWith('chon')) cPick = c
    })
    if (cCode >= 0 || cId >= 0) hr = r
  }
  if (hr < 0) return { ids: [], errors: ['Sheet Shop thiếu cột "Mã shop" hoặc "Blog ID".'] }
  const ids: number[] = []
  const errors: string[] = []
  for (let i = hr + 1; i < m.length; i++) {
    const row = m[i] ?? []
    const code = cCode >= 0 ? String(row[cCode] ?? '').trim() : ''
    const id = cId >= 0 ? String(row[cId] ?? '').trim() : ''
    if (!code && !id) continue
    if (cPick >= 0 && !['x', '1', 'co', 'yes', 'v'].includes(fold(row[cPick]))) continue
    const shop = shops.find((s) => (id && String(s.blog_id) === id) || (code && fold(s.code) === fold(code)))
    if (!shop) errors.push(`Dòng ${i + 1}: shop ${code || id} không có trong danh sách shop con.`)
    else if (!ids.includes(Number(shop.blog_id))) ids.push(Number(shop.blog_id))
  }
  return { ids, errors }
}

/** Sheet "Shop" trong tệp (tên gần đúng), nếu có. */
export const shopSheetName = (names: readonly string[]) => names.find((s) => fold(s) === 'shop' || fold(s) === 'shops' || fold(s) === 'chon shop')

