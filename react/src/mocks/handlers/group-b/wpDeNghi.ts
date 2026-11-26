// [2026-11-25 Võ Hoàng] Giả REST WP của form tạo / sửa đề nghị chuyển kho (đóng góp)
import { HttpResponse, http } from 'msw'
import type { RequestCustomer, RequestFormOptions, RequestInput, RequestProduct } from '@/api/deNghi'
import { wpRestUrl } from '@/api/wpRest'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_De_Nghi_Rest → đúng handler AJAX cũ tgs_pos_poa_*). Lỗi theo khuôn REST của WP
// { code, message, data: { status } } với câu của handler. Chi tiết phiếu (nạp form sửa) do wpKhoChuyen giả (phiếu 71 sửa được).
// Đăng ký TRƯỚC wpKhoChuyen trong nhóm wpBackoffice: đường /transfer-requests/:id của nó sẽ nuốt /transfer-requests/products.

const wpError = (status: number, code: string, message: string) => HttpResponse.json({ code, message, data: { status } }, { status })

const OPTIONS: RequestFormOptions = {
  current_blog_id: 2,
  current_shop_name: 'Shop thử',
  source_branch: 'CN Shop thử',
  source_kho: 'K02',
  nv_mapped: true,
  nv_name: 'Nguyễn Văn A',
  // [2026-11-26 Võ Hoàng] Như shop POS React: chi nhánh cấp trên + chi nhánh cùng cấp trên theo cơ cấu kế toán; blog_id = website nhận (đóng góp)
  branches: [
    { srid: 'SR01', code: 'HOTGS', name: 'Kho tổng', blog_id: 0, is_parent: true },
    { srid: 'SR02', code: 'CNTEST', name: 'Chi nhánh thử', blog_id: 0, is_parent: false },
    { srid: 'SR03', code: 'CN03', name: 'Cửa hàng Đống Đa', blog_id: 3, is_parent: false },
  ],
  branches_source: 'ketoan',
  branches_note: '',
  stock_source: 'ketoan',
  reasons: [{ code: 'XCKho', label: 'Xuất chuyển kho' }],
}

const PRODUCTS: RequestProduct[] = [
  { product_id: 1, sku: '100021001', barcode_main: '8930001', name: 'Sữa bột A 800g', unit: 'Hộp', unit_price: 450000, qty: 25, is_tracking: 1 },
  { product_id: 2, sku: '100021002', barcode_main: '8930002', name: 'Sữa nước B 180ml', unit: 'Hộp', unit_price: 9000, qty: 120, is_tracking: 1 },
  { product_id: 3, sku: '100021003', barcode_main: '8930003', name: 'Bỉm C size M', unit: 'Gói', unit_price: 320000, qty: 0, is_tracking: 1 },
  { product_id: 4, sku: '100021013', barcode_main: '', name: 'Sữa bột A 400g', unit: 'Hộp', unit_price: 250000, qty: 3, is_tracking: 1 },
]

const CUSTOMERS: RequestCustomer[] = [
  { code: 'KH001', name: 'Khách nội bộ', phone: '0900000001' },
  { code: 'KH002', name: 'Nguyễn Thị B', phone: '0900000002' },
]

/** Phiếu đã gửi lên (test đọc lại thân phiếu). */
export const savedRequests: { id: number; body: RequestInput }[] = []
let nextId = 900

export function resetWpDeNghiFake() {
  savedRequests.length = 0
  nextId = 900
}

/** Kiểm như handler AJAX, cùng thứ tự (tạo: chi nhánh → dòng → tồn; sửa: dòng → tồn → chi nhánh). Khách không bắt buộc (26/11). */
function problem(b: RequestInput, update: boolean): string | null {
  if (!update && !b.htsoft_srid_to) return 'Vui lòng chọn chi nhánh nhận.'
  const items = (b.items ?? []).filter((i) => String(i.sku ?? '').trim() && Number(i.quantity) > 0)
  if (!items.length) return 'Phiếu chưa có dòng sản phẩm hợp lệ.'
  const want: Record<string, number> = {}
  for (const i of items) want[i.sku] = (want[i.sku] ?? 0) + Number(i.quantity)
  for (const [sku, qty] of Object.entries(want)) {
    const stock = PRODUCTS.find((p) => p.sku === sku)?.qty ?? 0
    if (qty > stock) return update ? `${sku} chỉ còn ${stock}, không thể điều chuyển ${qty}.` : `Sản phẩm ${sku} chỉ còn ${stock}, không thể điều chuyển ${qty}.`
  }
  if (update && !b.htsoft_srid_to) return 'Vui lòng chọn chi nhánh nhận.'
  return null
}

export const wpDeNghiHandlers = [
  http.get(wpRestUrl('/transfer-requests/form-options'), () => HttpResponse.json(OPTIONS)),

  http.get(wpRestUrl('/transfer-requests/products'), ({ request }) => {
    const q = (new URL(request.url).searchParams.get('query') ?? '').trim().toLowerCase()
    const rows = PRODUCTS.filter((p) => !q || p.sku.toLowerCase().includes(q) || String(p.barcode_main).toLowerCase().includes(q) || p.name.toLowerCase().includes(q))
    return HttpResponse.json({ rows })
  }),

  http.get(wpRestUrl('/transfer-requests/customers'), ({ request }) => {
    const q = (new URL(request.url).searchParams.get('q') ?? '').trim().toLowerCase()
    if (q.length < 2) return HttpResponse.json({ rows: [] })
    return HttpResponse.json({ rows: CUSTOMERS.filter((c) => `${c.code} ${c.name} ${c.phone}`.toLowerCase().includes(q)) })
  }),

  http.post(wpRestUrl('/transfer-requests'), async ({ request }) => {
    const body = (await request.json()) as RequestInput
    const bad = problem(body, false)
    if (bad) return wpError(422, 'transfer_request_create_failed', bad)
    const id = nextId++
    savedRequests.push({ id, body })
    return HttpResponse.json({ po_id: id, po_code: `PCSH-261125-T${id}`, message: 'Đã tạo phiếu đề nghị điều chuyển thành công.', list_url: '/pos-transfer-request' })
  }),

  http.post(wpRestUrl('/transfer-requests/:id'), async ({ params, request }) => {
    if (!/^\d+$/.test(String(params.id))) return undefined // /delete-all: để wpKhoChuyen trả lời
    if (Number(params.id) !== 71) return wpError(403, 'transfer_request_update_failed', 'Chỉ sửa được phiếu của shop lập hôm nay và đang chờ duyệt.')
    const body = (await request.json()) as RequestInput
    const bad = problem(body, true)
    if (bad) return wpError(422, 'transfer_request_update_failed', bad)
    savedRequests.push({ id: 71, body })
    return HttpResponse.json({ message: 'Đã cập nhật phiếu.' })
  }),
]
