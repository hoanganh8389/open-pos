// [2026-11-25 Võ Hoàng] Excel phiếu CŨ (website) của 2 màn đăng ký max: xuất danh sách / chi tiết — tab "Phiếu cũ (website)", chỉ xem (đóng góp)
// Bố cục cột theo TGS_POS_Stock_Max_Xlsx_Writer (includes/stock-max/class-tgs-pos-stock-max-xlsx-writer.php). Phiếu mới (MH17 kế toán):
// xuất / mẫu / nhập Excel ở maxRequest.ts.

import type { ExDetail, ExRow, NwDetail, NwRow } from '@/api/thietLap'
import type { SheetCell, SheetSpec } from '@/shared/excel'
import { logActionLabel, numberValue } from './thietLap'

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
