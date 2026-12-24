// [2026-11-25 Võ Hoàng] Giả REST WP của 4 màn kho: báo cáo tồn kho, sổ kho theo mặt hàng, thẻ kho chi tiết, phiếu xuất điều chỉnh (đóng góp)
import { HttpResponse, http } from 'msw'
import type {
  AdjContext, AdjDetail, AdjDraft, AdjProduct, AdjRow, LedgerRow, MovedItem, StockCard, StockDoc, StockRow,
} from '@/api/khoTonXuat'
import { wpRestUrl } from '@/api/wpRest'
import type { ExpiringPayload } from '@/api/expiringProducts'
import expiringFixture from '../../fixtures/expiring-products.json'
import { localBusinessDate } from '@/features/checkout/checkout'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_Kho_Ton_Xuat_Rest) — đọc sổ kho website, tạo phiếu xuất điều chỉnh chạy đúng handler
// AJAX cũ. Khuôn REST của WP: thành công trả thẳng đối tượng; lỗi { code, message, data: { status, details } }. Chạy WP thật thì để
// `wpBackoffice` trong VITE_API_REAL (nhóm đã có sẵn trong .env.hybrid).

const wpError = (status: number, code: string, message: string, details?: unknown) =>
  HttpResponse.json({ code, message, data: { status, ...(details === undefined ? {} : { details }) } }, { status })

const parts = (n: string, u: string, r = '', ru = '', neg = false) => ({ n, u, r, ru, neg })

const STOCK: StockRow[] = [
  {
    sku: '100021001', name: 'Biomil Plus 1 400g', alias: 'BIO1-400', qty: 22, price: 250000, amount: 5500000, in_transit: 0, max: 30, min: 5, need: 8,
    unit: 'Hộp', sale_unit: 'Hộp', sale_unit_ratio: 1, sale_qty_parts: parts('22', 'Hộp'), sale_qty_text: '22 - Hộp',
    strategic_groups: ['Sữa bột'], strategic_group_path: 'Sữa\\Sữa bột', strategic_sort_order: 1,
  },
  {
    sku: '100045001Z', name: "(Z) Me n' Mil UHT 200ml", alias: '', qty: 100, price: 9000, amount: 900000, in_transit: 24, max: 48, min: null, need: -52,
    unit: 'Hộp', sale_unit: 'Lốc_4', sale_unit_ratio: 4, sale_qty_parts: parts('25', 'Lốc_4'), sale_qty_text: '25 - Lốc_4',
    strategic_groups: ['Sữa nước'], strategic_group_path: 'Sữa\\Sữa nước', strategic_sort_order: 2,
  },
  {
    sku: '160219002', name: 'Mì DD Thịt Nướng 53gx24', alias: '', qty: -3, price: 6000, amount: -18000, in_transit: 0, max: null, min: null, need: null,
    unit: 'Gói', sale_unit: 'Thùng', sale_unit_ratio: 24, sale_qty_parts: parts('-3', 'Gói', '', '', true), sale_qty_text: '-3 Gói',
    strategic_groups: ['Ăn dặm'], strategic_group_path: 'Ăn dặm', strategic_sort_order: 3,
  },
]

const ledgerRow = (sku: string, ten: string, dvt: string, over: Partial<LedgerRow>): LedgerRow => ({
  sku, ten, dvt, ton_dau: 0, nhap: 0, nhap_lai: 0, nhap_nb: 0, xuat_nb: 0, xuat_ban: 0, xuat_tra: 0, xuat_dc: 0, dc_signed: 0, khac: 0, ton_cuoi: 0, ...over,
})
const LEDGER: LedgerRow[] = [
  ledgerRow('160219002', 'Mì DD Thịt Nướng 53gx24', 'Gói', { ton_dau: 0, xuat_ban: 3, ton_cuoi: -3 }),
  ledgerRow('100021001', 'Biomil Plus 1 400g', 'Hộp', { ton_dau: 20, nhap: 5, xuat_ban: 2, xuat_dc: 1, ton_cuoi: 22 }),
]
const MOVED: Record<string, MovedItem> = {
  '100021001': { lines: 3, summary: 'Nhập 5 · Bán 2 · Xuất ĐC 1', ton_dau: 20, ton_cuoi: 22 },
}

function stockCard(sku: string, from: string, to: string): StockCard {
  const day = to
  return {
    from, to, ton_dau: 20, ton_cuoi: 22,
    product: { sku, ten: STOCK.find((s) => s.sku === sku)?.name ?? '', dvt: 'Hộp' },
    rows: [
      { ngay: `${day} 08:10:00`, phieu: 'PN-0001', phieu_id: 501, code_source: '', dien_giai: 'Nhập (mua)', nhap: 5, xuat: 0, don_gia: 250000, ton_luy_ke: 25 },
      { ngay: `${day} 10:20:00`, phieu: 'BT-CN01-10001', phieu_id: 502, code_source: 'HD0001', dien_giai: 'Xuất bán', nhap: 0, xuat: 2, don_gia: 0, ton_luy_ke: 23 },
      { ngay: `${day} 15:00:00`, phieu: 'DCSHOP2-261125-AB12C', phieu_id: 503, code_source: '', dien_giai: 'Xuất điều chỉnh · XSD1', nhap: 0, xuat: 1, don_gia: 0, ton_luy_ke: 22 },
    ],
  }
}
const DOC: StockDoc = {
  code: 'BT-CN01-10001', type_label: 'Hóa đơn bán', ngay: '2026-11-25 10:20:00', code_source: 'HD0001', note: '', total: 500000,
  khach: { ma: '0901234567', ten: 'Nguyễn Thị Lan', dt: '0901234567' },
  items: [{ sku: '100021001', ten: 'Biomil Plus 1 400g', dvt: 'Hộp', qty: 2, price: 250000, item_type: '2' }],
}

const REASONS: Record<string, string> = {
  XSD1: 'Xuất sử dụng vật tư / hàng hoá cho bộ phận bán hàng',
  XMKT1: 'Xuất dùng thử cho khách hàng',
  XHH01: 'Huỷ hàng hỏng',
}
const PRODUCTS: AdjProduct[] = [
  { product_id: 1, sku: 'VT-TUI01', name: 'Túi nilon lớn', unit: 'Cái', qty: 500, units: [{ unit: 'Cái', ratio: 1, is_default: 1 }, { unit: 'Bó_100', ratio: 100, is_default: 0 }] },
  { product_id: 2, sku: 'VT-GIAY01', name: 'Giấy in bill K80', unit: 'Cuộn', qty: 3, units: [{ unit: 'Cuộn', ratio: 1, is_default: 1 }] },
]

let seq = 0
let adj: (AdjRow & { items: AdjDetail['items'] })[] = []
function seedAdj() {
  const day = localBusinessDate()
  adj = [
    {
      po_id: '12', po_code: `DCSHOP2-${day.slice(2).replace(/-/g, '')}-AB12C`, status: 'approved', export_reason_key: 'XSD1', export_reason_label: REASONS.XSD1!,
      note: 'Dùng tại quầy', total_items: '1', total_quantity: '2.00', created_at: `${day} 15:00:00`,
      items: [{ item_id: '30', product_sku: 'VT-TUI01', product_name: 'Túi nilon lớn', quantity: '2.00', current_stock: '502.00', note: 'ĐVT: Cái', unit: 'Cái' }],
    },
  ]
  seq = 12
}
seedAdj()

/** Phần đầu phiếu (bỏ dòng hàng) như danh sách của trang cũ. */
function headerOf(r: AdjRow): AdjRow {
  return { po_id: r.po_id, po_code: r.po_code, status: r.status, export_reason_key: r.export_reason_key, export_reason_label: r.export_reason_label, note: r.note, total_items: r.total_items, total_quantity: r.total_quantity, created_at: r.created_at }
}

/** Phiếu đã tạo qua mock (test đọc). */
export const createdAdjDrafts: AdjDraft[] = []
export function resetWpKhoTonXuatMock() {
  seedAdj()
  createdAdjDrafts.length = 0
}

const today = () => localBusinessDate()

// [2026-12-22] Theo dõi sản phẩm: cùng tệp mẫu đã chạy qua trang PHP cũ (fixtures/expiring-products.legacy.json là kết quả trang cũ).
// has_hsd: máy chủ bỏ dòng không HSD và sản phẩm không còn dòng nào (TGS_POS_Expiring_Products::matches_expiry_filter).
function expiringPayload(hsd: string): ExpiringPayload {
  const base = expiringFixture as unknown as ExpiringPayload
  if (hsd !== 'has_hsd') return base
  const products = base.products
    .map((p) => {
      const entries = p.expiry_entries.filter((e) => e.days_remaining !== null)
      const qty = entries.reduce((s, e) => s + e.quantity, 0)
      return { ...p, expiry_entries: entries, total_qty: qty, total_entries: entries.length, total_lots: entries.length }
    })
    .filter((p) => p.expiry_entries.length > 0)
  return { ...base, hsd_filter: 'has_hsd', products }
}

export const wpKhoTonXuatHandlers = [
  http.get(wpRestUrl('/expiring-products'), ({ request }) => {
    const hsd = new URL(request.url).searchParams.get('hsd_filter') ?? 'all'
    if (hsd !== 'all' && hsd !== 'has_hsd') return wpError(400, 'rest_invalid_param', 'Tham số không hợp lệ: hsd_filter')
    return HttpResponse.json(expiringPayload(hsd))
  }),
  http.get(wpRestUrl('/stock-report'), () => HttpResponse.json({ rows: STOCK, shop: 'Shop Hoàn Kiếm (giả)' })),
  http.get(wpRestUrl('/stock-report/moved'), ({ request }) => {
    const u = new URL(request.url)
    const from = u.searchParams.get('from') || today()
    return HttpResponse.json({ from, to: u.searchParams.get('to') || from, items: MOVED })
  }),
  http.get(wpRestUrl('/stock-ledger'), ({ request }) => {
    const u = new URL(request.url)
    const from = u.searchParams.get('from') || today()
    return HttpResponse.json({ from, to: u.searchParams.get('to') || from, shop: 'Shop Hoàn Kiếm (giả)', rows: LEDGER })
  }),
  http.get(wpRestUrl('/stock-card/search'), ({ request }) => {
    const q = (new URL(request.url).searchParams.get('query') ?? '').toLowerCase()
    return HttpResponse.json({ rows: STOCK.filter((s) => `${s.sku} ${s.name}`.toLowerCase().includes(q)).map((s) => ({ sku: s.sku, name: s.name, unit: s.unit, qty: s.qty })) })
  }),
  http.get(wpRestUrl('/stock-card/doc/:id'), ({ params }) =>
    Number(params.id) === 502 || Number(params.id) === 501 || Number(params.id) === 503 ? HttpResponse.json(DOC) : wpError(404, 'not_found', 'Không tìm thấy phiếu.')),
  http.get(wpRestUrl('/stock-card'), ({ request }) => {
    const u = new URL(request.url)
    const sku = u.searchParams.get('sku') ?? ''
    if (!sku.trim()) return wpError(422, 'missing_sku', 'Chưa chọn mã hàng.')
    const from = u.searchParams.get('from') || today()
    return HttpResponse.json(stockCard(sku, from, u.searchParams.get('to') || from))
  }),

  http.get(wpRestUrl('/adjustment-export/context'), () =>
    HttpResponse.json({
      current_blog_id: 2, current_shop_name: 'Shop Hoàn Kiếm (giả)', current_shop_address: '12 Lê Lợi', shop_code: 'SHOP2',
      code_preview: `DCSHOP2-${today().slice(2).replace(/-/g, '')}-PREVW`, reason_options: REASONS,
    } satisfies AdjContext)),
  http.get(wpRestUrl('/adjustment-export/products'), ({ request }) => {
    const q = (new URL(request.url).searchParams.get('query') ?? '').toLowerCase()
    return HttpResponse.json({ rows: PRODUCTS.filter((p) => !q || `${p.sku} ${p.name}`.toLowerCase().includes(q)) })
  }),
  http.get(wpRestUrl('/adjustment-export/:poId'), ({ params }) => {
    const row = adj.find((r) => String(r.po_id) === String(params.poId))
    if (!row) return wpError(422, 'kho_failed', 'Không tìm thấy phiếu.', { message: 'Không tìm thấy phiếu.' })
    return HttpResponse.json({ header: headerOf(row), items: row.items } satisfies AdjDetail)
  }),
  http.get(wpRestUrl('/adjustment-export'), ({ request }) => {
    const u = new URL(request.url)
    const page = Math.max(1, Number(u.searchParams.get('page')) || 1)
    const code = (u.searchParams.get('code') ?? '').toLowerCase()
    const rows = adj.filter((r) => !code || r.po_code.toLowerCase().includes(code)).map(headerOf)
    const per = 50
    return HttpResponse.json({
      rows: rows.slice((page - 1) * per, page * per),
      pagination: { page, per_page: per, total: rows.length, total_pages: Math.max(1, Math.ceil(rows.length / per)) },
    })
  }),
  http.post(wpRestUrl('/adjustment-export'), async ({ request }) => {
    const draft = (await request.json()) as AdjDraft
    const items = (draft.items ?? []).filter((it) => String(it.sku ?? '').trim() !== '' && Number(it.quantity) > 0)
    if (!items.length) return wpError(422, 'kho_failed', 'Phiếu chưa có dòng sản phẩm hợp lệ.', { message: 'Phiếu chưa có dòng sản phẩm hợp lệ.' })
    for (const it of items) {
      const p = PRODUCTS.find((x) => x.sku === it.sku)
      const ratio = p?.units.find((u) => u.unit === it.unit)?.ratio ?? 1
      const base = Number(it.quantity) * ratio
      if (!p || base > p.qty) {
        const message = `SKU ${it.sku} chỉ còn ${p?.qty ?? 0}, không đủ để xuất ${base}.`
        return wpError(422, 'kho_failed', message, { message })
      }
    }
    createdAdjDrafts.push(draft)
    seq += 1
    const code = `DCSHOP2-${today().slice(2).replace(/-/g, '')}-N${seq}`
    const reason = REASONS[draft.reason_key] ? draft.reason_key : 'XSD1'
    adj.unshift({
      po_id: String(seq), po_code: code, status: 'approved', export_reason_key: reason, export_reason_label: REASONS[reason]!, note: draft.note ?? '',
      total_items: String(items.length), total_quantity: String(items.reduce((s, it) => s + Number(it.quantity), 0)), created_at: `${today()} 16:00:00`,
      items: items.map((it, i) => ({ item_id: String(100 + i), product_sku: it.sku, product_name: it.name ?? '', quantity: String(it.quantity), current_stock: '0', note: `ĐVT: ${it.unit ?? ''}`, unit: it.unit ?? '' })),
    })
    return HttpResponse.json({ po_id: seq, po_code: code, export_ledger_id: 900 + seq, message: 'Đã tạo phiếu xuất điều chỉnh và trừ tồn kho thành công.', list_url: '/pos-adjustment-export/' })
  }),
]
