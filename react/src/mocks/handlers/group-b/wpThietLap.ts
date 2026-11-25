// [2026-11-25 Võ Hoàng] Giả REST WP của 3 màn Thiết lập: đăng ký max hàng có sẵn / hàng mới, sắp xếp kệ kiểm kho (đóng góp)
import { HttpResponse, http } from 'msw'
import type { ExDetail, ExDraft, ExItem, ExReview, ExRow, NwCell, NwDetail, NwDraft, NwRow, Shelf, SmrLog } from '@/api/thietLap'
import { wpRestUrl } from '@/api/wpRest'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_Thiet_Lap_Rest) — chạy đúng handler AJAX cũ tgs_pos_smr_* / tgs_pos_shelf_layout_*.
// Khuôn REST của WP: thành công trả thẳng đối tượng; lỗi { code, message, data: { status, details } }. Chạy WP thật thì để
// `wpBackoffice` trong VITE_API_REAL (nhóm đã có sẵn trong .env.hybrid). Danh mục + tồn của màn kệ: /stock-report (wpKhoTonXuat).

const wpError = (status: number, message: string) =>
  HttpResponse.json({ code: 'thiet_lap_failed', message, data: { status, details: { message } } }, { status })

const STATUS: Record<string, string> = { submitted: 'Chờ kho duyệt', approved: 'Đã duyệt', cancelled: 'Đã hủy', applied: 'Đã cập nhật max', open: 'open' }
const NOW = '2026-11-25 09:00:00'

/** Danh mục giả cho "Tham khảo toàn bộ sản phẩm": max hiện tại của shop. */
const CATALOG = [
  { product_sku: '100021001', product_name: 'Biomil Plus 1 400g', current_max_qty: '30' },
  { product_sku: '100045001Z', product_name: "(Z) Me n' Mil UHT 200ml", current_max_qty: '48' },
  { product_sku: '160219002', product_name: 'Mì DD Thịt Nướng 53gx24', current_max_qty: '0' },
]
const SPEED: Record<string, { avg: number; window_days: number; total: number; days_with_sales: number; has_sales: boolean }> = {
  '160219002': { avg: 2.5, window_days: 7, total: 17.5, days_with_sales: 5, has_sales: true },
  '100021001': { avg: 0.43, window_days: 7, total: 3, days_with_sales: 2, has_sales: true },
}

type ExState = { request: ExRow & { warehouse_note?: string | null }; items: ExItem[]; logs: SmrLog[] }
type NwState = NwDetail

let role: 'shop' | 'warehouse' = 'shop'
let exSeq = 0
let ex: ExState[] = []
let nw: NwState[] = []
let shelves: Shelf[] = []
let shelfAt = ''
/** Thân yêu cầu ghi đã nhận (test đọc). */
export const thietLapCalls: { path: string; body: unknown }[] = []

function exItem(id: number, sku: string, name: string, cur: number, prop: number, note = ''): ExItem {
  return {
    item_id: String(id), product_sku: sku, product_name: name, current_max_qty: cur.toFixed(3), current_max_qty_display: String(cur), latest_max_qty: String(cur),
    proposed_max_qty: prop.toFixed(3), proposed_max_qty_display: String(prop), warehouse_max_qty: null, warehouse_max_qty_display: '', shop_note: note, warehouse_note: '',
    snapshot_changed: false,
  }
}

function seed() {
  role = 'shop'
  exSeq = 1
  ex = [
    {
      request: {
        request_id: '1', request_code: 'DKMAXSKU-2-20261120-090000', request_title: 'Max tháng 11', status: 'submitted', status_label: STATUS.submitted!,
        shop_blog_name_cache: 'Shop Hoàn Kiếm (giả)', item_count: '1', changed_count: '1', note: 'Tăng max sữa bột', warehouse_note: '',
        summary: '100021001 30 → 40', created_at: '2026-11-20 09:00:00', updated_at: '2026-11-20 09:00:00',
      },
      items: [exItem(11, '100021001', 'Biomil Plus 1 400g', 30, 40, 'bán chạy')],
      logs: [{ action: 'create_existing_request', created_at: '2026-11-20 09:00:00', actor_user_id: '1', actor_blog_id: '2', note: 'Shop tạo phiếu đăng ký cập nhật tồn max cho SKU đã có', new_value: null }],
    },
  ]
  nw = [
    {
      request: { request_id: '7', request_code: 'DKMAX-1-20261121-1', request_title: 'Hàng Meiji mới', status: 'open', status_label: 'open', source_blog_id: '1', source_blog_name_cache: 'Kho tổng (giả)' },
      items: [
        { request_item_id: '71', global_product_name_id: '501', product_sku: 'MEIJI-01', product_name: 'Meiji Step 800g', thumbnail_url: '', suggested_price: '520000.00' },
        { request_item_id: '72', global_product_name_id: null, product_sku: null, product_name: 'Meiji Kid 450g', thumbnail_url: '', suggested_price: '310000.00' },
      ],
      shops: [
        { request_shop_id: '81', target_blog_id: '2', target_blog_code_cache: 'SHOP2', target_blog_name_cache: 'Shop Hoàn Kiếm (giả)' },
        { request_shop_id: '82', target_blog_id: '3', target_blog_code_cache: 'SHOP3', target_blog_name_cache: 'Shop Cầu Giấy (giả)' },
      ],
      values: { '71': { '81': { max_qty: '6.000', note: '' }, '82': { max_qty: null, note: '' } }, '72': { '81': { max_qty: null, note: '' }, '82': { max_qty: '4.000', note: 'thử' } } },
      logs: [{ action: 'create_request', note: 'Kho tạo phiếu', created_at: '2026-11-21 08:00:00' }],
      export_url: '',
    },
  ]
  shelves = [{ name: 'Kệ sữa bột', skus: ['100021001', 'X-KHONG-CO'] }]
  shelfAt = '2026-11-24 18:00:00'
  thietLapCalls.length = 0
}
seed()

export function resetWpThietLapMock() {
  seed()
}
/** Đổi site đang mở là kho hay shop (template cũ: TGS_POS_Stock_Max_Helper::is_warehouse_blog). */
export function setThietLapRole(r: 'shop' | 'warehouse') {
  role = r
}

const exDetail = (s: ExState): ExDetail => {
  const st = s.request.status
  return {
    request: s.request,
    items: s.items,
    logs: s.logs,
    stats: { item_count: s.items.length, snapshot_changed: s.items.filter((i) => i.snapshot_changed).length },
    can_shop_edit: role === 'shop' && st === 'submitted',
    can_warehouse_review: role === 'warehouse' && (st === 'submitted' || st === 'approved'),
    can_apply: role === 'warehouse' && (st === 'approved' || st === 'applied'),
    export_url: '',
  }
}
const findEx = (id: unknown) => ex.find((s) => String(s.request.request_id) === String(id))
const findNw = (id: unknown) => nw.find((s) => String(s.request.request_id) === String(id))
const blogId = () => (role === 'warehouse' ? 1 : 2)

export const wpThietLapHandlers = [
  http.get(wpRestUrl('/stock-max/context'), () =>
    HttpResponse.json({ blog_id: blogId(), blog_name: role === 'warehouse' ? 'Kho tổng (giả)' : 'Shop Hoàn Kiếm (giả)', is_warehouse: role === 'warehouse' })),

  // ── Hàng có sẵn ──
  http.get(wpRestUrl('/stock-max/existing/products'), ({ request }) => {
    const u = new URL(request.url)
    const q = (u.searchParams.get('search') ?? '').toLowerCase()
    const items = CATALOG.filter((p) => !q || `${p.product_sku} ${p.product_name}`.toLowerCase().includes(q))
    return HttpResponse.json({ items, total_loaded: items.length, is_truncated: false })
  }),
  http.post(wpRestUrl('/stock-max/sell-speed'), async ({ request }) => {
    const { skus = [] } = (await request.json()) as { skus?: string[] }
    return HttpResponse.json({ sell_speed: Object.fromEntries(skus.filter((k) => SPEED[k]).map((k) => [k, SPEED[k]])), default_window_days: 7 })
  }),
  http.get(wpRestUrl('/stock-max/sell-speed/detail'), ({ request }) => {
    const sku = new URL(request.url).searchParams.get('sku') ?? ''
    const s = SPEED[sku]
    const days = Array.from({ length: 7 }, (_, i) => ({ date: `2026-11-${String(19 + i).padStart(2, '0')}`, qty: s && i % 2 === 0 ? 3 : 0 }))
    return HttpResponse.json({ days, total: s?.total ?? 0, avg: s?.avg ?? 0, window_days: 7, sku })
  }),
  http.get(wpRestUrl('/stock-max/existing'), ({ request }) => {
    const u = new URL(request.url)
    const status = u.searchParams.get('status') ?? ''
    const q = (u.searchParams.get('search') ?? '').toLowerCase()
    const items = ex
      .filter((s) => (!status || s.request.status === status) && (!q || JSON.stringify(s).toLowerCase().includes(q)))
      .map((s) => s.request)
    return HttpResponse.json({ items })
  }),
  http.post(wpRestUrl('/stock-max/existing'), async ({ request }) => {
    const d = (await request.json()) as ExDraft
    thietLapCalls.push({ path: '/stock-max/existing', body: d })
    const items: ExItem[] = []
    for (const it of d.items ?? []) {
      const p = CATALOG.find((x) => x.product_sku === it.product_sku)
      if (!p) return wpError(400, `SKU ${it.product_sku} không tồn tại trong bảng sản phẩm global.`)
      const prop = Number(it.proposed_max_qty)
      if (Number.isNaN(prop) || prop < 0) return wpError(400, `Max mới của SKU ${it.product_sku} không hợp lệ.`)
      if (Math.abs(prop - Number(p.current_max_qty)) <= 0.0001) continue
      exSeq += 1
      items.push(exItem(100 + exSeq, p.product_sku, p.product_name, Number(p.current_max_qty), prop, it.shop_note ?? ''))
    }
    if (!items.length) return wpError(400, 'Chưa có dòng nào cập nhật max mới. Dòng trống hoặc không đổi sẽ tự bỏ qua.')
    exSeq += 1
    const id = exSeq
    ex.unshift({
      request: {
        request_id: String(id), request_code: `DKMAXSKU-2-20261125-0900${id}`, request_title: d.request_title || 'Đăng ký cập nhật Max 25/11/2026 09:00', status: 'submitted',
        status_label: STATUS.submitted!, shop_blog_name_cache: 'Shop Hoàn Kiếm (giả)', item_count: String(items.length), changed_count: String(items.length), note: d.note ?? '',
        warehouse_note: '', summary: '', created_at: NOW, updated_at: NOW,
      },
      items,
      logs: [{ action: 'create_existing_request', created_at: NOW, actor_user_id: '1', actor_blog_id: '2', note: 'Shop tạo phiếu đăng ký cập nhật tồn max cho SKU đã có', new_value: null }],
    })
    return HttpResponse.json({ request_id: id })
  }),
  http.get(wpRestUrl('/stock-max/existing/:id'), ({ params }) => {
    const s = findEx(params.id)
    return s ? HttpResponse.json(exDetail(s)) : wpError(404, 'Không tìm thấy phiếu.')
  }),
  http.post(wpRestUrl('/stock-max/existing/:id/save'), async ({ params, request }) => {
    const s = findEx(params.id)
    const d = (await request.json()) as ExDraft
    thietLapCalls.push({ path: `/stock-max/existing/${String(params.id)}/save`, body: d })
    if (!s || !exDetail(s).can_shop_edit) return wpError(400, 'Phiếu đã khóa hoặc bạn không có quyền sửa.')
    s.request.note = d.note ?? ''
    for (const it of d.items) {
      const row = s.items.find((x) => x.product_sku === it.product_sku)
      if (row) {
        row.proposed_max_qty = String(it.proposed_max_qty)
        row.proposed_max_qty_display = String(it.proposed_max_qty)
        row.shop_note = it.shop_note ?? ''
      }
    }
    return HttpResponse.json({ saved: true })
  }),
  http.post(wpRestUrl('/stock-max/existing/:id/review'), async ({ params, request }) => {
    const s = findEx(params.id)
    const d = (await request.json()) as ExReview
    thietLapCalls.push({ path: `/stock-max/existing/${String(params.id)}/review`, body: d })
    if (!s || !exDetail(s).can_warehouse_review) return wpError(400, 'Phiếu đã khóa hoặc bạn không có quyền rà soát.')
    s.request.warehouse_note = d.warehouse_note ?? ''
    for (const it of d.items) {
      const row = s.items.find((x) => String(x.item_id) === String(it.item_id))
      if (row) {
        row.warehouse_max_qty = it.warehouse_max_qty || null
        row.warehouse_max_qty_display = it.warehouse_max_qty ?? ''
        row.warehouse_note = it.warehouse_note ?? ''
      }
    }
    return HttpResponse.json({ saved: true })
  }),
  http.post(wpRestUrl('/stock-max/existing/:id/status'), async ({ params, request }) => {
    const s = findEx(params.id)
    const { status } = (await request.json()) as { status: string }
    thietLapCalls.push({ path: `/stock-max/existing/${String(params.id)}/status`, body: { status } })
    if (!s) return wpError(400, 'Chỉ kho quản lý shop này được đổi trạng thái phiếu.')
    if (status !== 'approved' && status !== 'cancelled') return wpError(400, 'Trạng thái không hợp lệ.')
    if (s.request.status === 'applied' || s.request.status === 'cancelled') return wpError(400, 'Phiếu đã khóa, không thể đổi trạng thái.')
    s.request.status = status
    s.request.status_label = STATUS[status]!
    return HttpResponse.json({ saved: true })
  }),
  http.post(wpRestUrl('/stock-max/existing/:id/apply'), ({ params }) => {
    const s = findEx(params.id)
    thietLapCalls.push({ path: `/stock-max/existing/${String(params.id)}/apply`, body: {} })
    if (!s || role !== 'warehouse') return wpError(400, 'Chỉ kho quản lý shop này được cập nhật max.')
    if (s.request.status !== 'approved' && s.request.status !== 'applied') return wpError(400, 'Cần duyệt phiếu trước khi cập nhật max cho shop.')
    s.request.status = 'applied'
    s.request.status_label = STATUS.applied!
    return HttpResponse.json({ applied_count: s.items.length })
  }),

  // ── Hàng mới ──
  http.get(wpRestUrl('/stock-max/new/shops'), () =>
    HttpResponse.json({
      real_shops: [
        { blog_id: 2, name: 'Shop Hoàn Kiếm (giả)', code: 'SHOP2', site_url: 'shop2.example' },
        { blog_id: 3, name: 'Shop Cầu Giấy (giả)', code: 'SHOP3', site_url: 'shop3.example' },
      ],
      is_warehouse: role === 'warehouse',
    })),
  http.get(wpRestUrl('/stock-max/new/global-products'), ({ request }) => {
    const q = (new URL(request.url).searchParams.get('keyword') ?? '').toLowerCase()
    const all = [
      { global_product_name_id: 501, global_product_sku: 'MEIJI-01', global_product_name: 'Meiji Step 800g', global_product_thumbnail: 'https://example.com/meiji.png', global_product_barcode_main: '4902705', global_product_price_after_tax: 520000 },
    ]
    return HttpResponse.json({ items: q ? all.filter((p) => `${p.global_product_sku} ${p.global_product_name}`.toLowerCase().includes(q)) : [] })
  }),
  http.get(wpRestUrl('/stock-max/new'), ({ request }) => {
    const u = new URL(request.url)
    const status = u.searchParams.get('status') ?? ''
    const items: NwRow[] = nw
      .filter((s) => !status || s.request.status === status)
      .map((s) => ({
        request_id: s.request.request_id, request_code: s.request.request_code ?? '', request_title: s.request.request_title, status: s.request.status, status_label: s.request.status_label,
        item_count: String(s.items.length), real_shop_count: String(s.shops.length), shop_count: String(s.shops.length),
        filled_cells: String(Object.values(s.values as Record<string, Record<string, { max_qty?: unknown }>>).flatMap((r) => Object.values(r)).filter((v) => v.max_qty !== null).length),
      }))
    return HttpResponse.json({ items })
  }),
  http.post(wpRestUrl('/stock-max/new'), async ({ request }) => {
    const d = (await request.json()) as NwDraft
    thietLapCalls.push({ path: '/stock-max/new', body: d })
    if (!d.products?.length) return wpError(400, 'Vui lòng thêm ít nhất 1 sản phẩm vào phiếu.')
    if (!d.shop_ids?.length) return wpError(400, 'Chưa có shop con nào để tạo phiếu.')
    const id = 8 + nw.length
    nw.unshift({
      request: { request_id: String(id), request_code: `DKMAX-1-20261125-${id}`, request_title: d.request_title || 'Đăng ký tồn max', status: 'open', status_label: 'open', source_blog_id: '1', source_blog_name_cache: 'Kho tổng (giả)' },
      items: d.products.map((p, i) => ({ request_item_id: String(id * 10 + i), global_product_name_id: p.global_product_name_id || null, product_sku: null, product_name: p.product_name, thumbnail_url: p.thumbnail_url, suggested_price: String(p.suggested_price ?? '') })),
      shops: d.shop_ids.map((sid, i) => ({ request_shop_id: String(id * 100 + i), target_blog_id: String(sid), target_blog_code_cache: `SHOP${sid}`, target_blog_name_cache: `Shop ${sid}` })),
      values: [],
      logs: [],
      export_url: '',
    })
    return HttpResponse.json({ request_id: id })
  }),
  http.get(wpRestUrl('/stock-max/new/:id'), ({ params }) => {
    const s = findNw(params.id)
    if (!s) return wpError(404, 'Không tìm thấy phiếu.')
    if (role === 'warehouse') return HttpResponse.json(s)
    // Shop: chỉ thấy cột của mình (get_request cũ lọc theo target_blog_id).
    const shops = s.shops.filter((x) => Number(x.target_blog_id) === blogId())
    return HttpResponse.json({ ...s, shops })
  }),
  http.post(wpRestUrl('/stock-max/new/:id/cell'), async ({ params, request }) => {
    const s = findNw(params.id)
    const c = (await request.json()) as NwCell
    thietLapCalls.push({ path: `/stock-max/new/${String(params.id)}/cell`, body: c })
    if (c.max_qty !== '' && (Number.isNaN(Number(c.max_qty)) || Number(c.max_qty) < 0)) return wpError(400, 'Số lượng max không hợp lệ.')
    if (!s) return wpError(400, 'Không tìm thấy phiếu.')
    if (s.request.status !== 'open') return wpError(400, 'Phiếu đã khóa, không thể sửa.')
    const vals = s.values as Record<string, Record<string, { max_qty?: unknown; note?: string | null }>>
    vals[String(c.request_item_id)] ??= {}
    vals[String(c.request_item_id)]![String(c.request_shop_id)] = { max_qty: c.max_qty === '' ? null : c.max_qty, note: c.note ?? '' }
    return HttpResponse.json({ saved: true })
  }),
  http.post(wpRestUrl('/stock-max/new/:id/item-sku'), async ({ params, request }) => {
    const s = findNw(params.id)
    const b = (await request.json()) as { request_item_id: number; product_sku: string }
    thietLapCalls.push({ path: `/stock-max/new/${String(params.id)}/item-sku`, body: b })
    if (!b.product_sku.trim()) return wpError(400, 'Vui lòng nhập mã SKU.')
    if (b.product_sku !== 'MEIJI-02') return wpError(400, `SKU ${b.product_sku} chưa tồn tại trong bảng sản phẩm global.`)
    const it = s?.items.find((x) => String(x.request_item_id) === String(b.request_item_id))
    if (it) {
      it.product_sku = b.product_sku
      it.global_product_name_id = '502'
    }
    return HttpResponse.json({ saved: true, product_sku: b.product_sku, global_product_name_id: 502 })
  }),
  http.post(wpRestUrl('/stock-max/new/:id/item-name'), async ({ params, request }) => {
    const b = (await request.json()) as { request_item_id: number; product_name: string }
    thietLapCalls.push({ path: `/stock-max/new/${String(params.id)}/item-name`, body: b })
    const it = findNw(params.id)?.items.find((x) => String(x.request_item_id) === String(b.request_item_id))
    if (it) it.product_name = b.product_name
    return HttpResponse.json({ saved: true, product_name: b.product_name })
  }),
  http.delete(wpRestUrl('/stock-max/new/:id/items/:itemId'), ({ params }) => {
    const s = findNw(params.id)
    thietLapCalls.push({ path: `/stock-max/new/${String(params.id)}/items/${String(params.itemId)}`, body: null })
    if (!s || role !== 'warehouse') return wpError(400, 'Bạn không có quyền xóa dòng này.')
    s.items = s.items.filter((x) => String(x.request_item_id) !== String(params.itemId))
    return HttpResponse.json({ deleted: true })
  }),
  http.post(wpRestUrl('/stock-max/new/:id/status'), async ({ params, request }) => {
    const s = findNw(params.id)
    const { status } = (await request.json()) as { status: string }
    thietLapCalls.push({ path: `/stock-max/new/${String(params.id)}/status`, body: { status } })
    if (!s || role !== 'warehouse') return wpError(400, 'Chỉ kho tạo phiếu được đổi trạng thái.')
    s.request.status = status
    s.request.status_label = status === 'approved' ? 'Đã duyệt' : 'Đã hủy'
    return HttpResponse.json({ status })
  }),
  http.post(wpRestUrl('/stock-max/new/:id/apply'), ({ params }) => {
    const s = findNw(params.id)
    thietLapCalls.push({ path: `/stock-max/new/${String(params.id)}/apply`, body: {} })
    if (!s || role !== 'warehouse') return wpError(400, 'Chỉ kho tạo phiếu được áp dụng.')
    if (s.items.some((i) => !i.product_sku)) return wpError(400, 'Không thể áp dụng max vì còn dòng chưa có mã SKU.')
    s.request.status = 'applied'
    return HttpResponse.json({ applied_count: 2 })
  }),

  // ── Kệ kiểm kho ──
  http.get(wpRestUrl('/shelf-layout/sources'), () =>
    HttpResponse.json({ sources: [{ blog_id: 3, name: 'Shop Cầu Giấy (giả)', count: 2, shelves: 1, updated_at: '2026-11-20 10:00:00' }] })),
  http.get(wpRestUrl('/shelf-layout/from/:blogId'), ({ params }) =>
    Number(params.blogId) === 3
      ? HttpResponse.json({ shelves: [{ name: 'Kệ A', skus: ['160219002', '100045001Z'] }], updated_at: '2026-11-20 10:00:00', shop: 'Shop Cầu Giấy (giả)' })
      : wpError(422, 'Shop không hợp lệ.')),
  http.get(wpRestUrl('/shelf-layout'), () => HttpResponse.json({ shelves, updated_at: shelves.length ? shelfAt : '' })),
  http.post(wpRestUrl('/shelf-layout'), async ({ request }) => {
    const b = (await request.json()) as { shelves: Shelf[] }
    thietLapCalls.push({ path: '/shelf-layout', body: b })
    // Chuẩn hoá như handler cũ: tên trống → "Kệ n", bỏ mã trùng, bỏ kệ rỗng; rỗng = xoá cấu hình.
    const seen = new Set<string>()
    const out: Shelf[] = []
    for (const sh of b.shelves ?? []) {
      const skus = sh.skus.map((k) => k.trim()).filter((k) => k && !seen.has(k) && (seen.add(k), true))
      if (skus.length) out.push({ name: sh.name.trim().slice(0, 60) || `Kệ ${out.length + 1}`, skus })
    }
    shelves = out
    if (!out.length) {
      shelfAt = ''
      return HttpResponse.json({ shelves: [], updated_at: '', message: 'Đã xoá cấu hình kệ.' })
    }
    shelfAt = NOW
    const count = out.reduce((s, x) => s + x.skus.length, 0)
    return HttpResponse.json({ shelves: out, updated_at: NOW, message: `Đã lưu ${count} mã / ${out.length} kệ.` })
  }),
]
