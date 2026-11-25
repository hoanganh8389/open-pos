// [2026-11-25 Võ Hoàng] Giả REST WP của các màn kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ (đóng góp)
import { HttpResponse, http } from 'msw'
import type { TransferItem, TransferLogRow, TransferRequestRow, TransferTicket } from '@/api/khoChuyen'
import { wpRestUrl } from '@/api/wpRest'

// 🧪 Máy thật: tgs_pos REST tgs-pos/v1 (TGS_POS_Kho_Chuyen_Rest → đúng handler AJAX cũ). Khuôn REST của WP: thành công trả thẳng
// đối tượng, lỗi { code, message, data: { status, details } }. Mật khẩu ở đây là mật khẩu GIẢ (máy thật kiểm mật khẩu của nó).
// Chạy WP thật thì để `wpBackoffice` trong VITE_API_REAL.

/** Mật khẩu giả cho hủy / khôi phục / quay lại chờ duyệt / làm sạch (test dùng). */
export const FAKE_KHO_PASSWORD = 'matkhau-gia'

const wpError = (status: number, code: string, message: string) => HttpResponse.json({ code, message, data: { status } }, { status })

const iso = (offset: number) => {
  const d = new Date()
  d.setDate(d.getDate() + offset)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
const dmy = (s: string) => s.split('-').reverse().join('/')

type Raw = { id: number; code: string; dir: 'in' | 'out'; date: string; exp: 0 | 1; imp: 0 | 1 | 2; partner: string; partnerCode: string; note: string; items: TransferItem[] }

function seed(): Raw[] {
  const item = (id: number, sku: string, name: string, qty: number, price: number): TransferItem => ({
    item_id: id, sku, name, unit: 'Hộp', quantity: qty, received_qty: null, price, amount: qty * price, note: '', warehouse_zone: 'Kho chính', exp_date: '30/06/2027', is_gift: false,
  })
  const rows: Raw[] = [
    { id: 501, code: 'CK2611-0001', dir: 'out', date: iso(0), exp: 0, imp: 0, partner: 'Shop Vĩnh Tường', partnerCode: '2001', note: '', items: [item(9001, '100021001', 'Sữa bột A 800g', 6, 450000), item(9002, '100021002', 'Sữa nước B 180ml', 48, 9000)] },
    { id: 502, code: 'CK2611-0002', dir: 'in', date: iso(0), exp: 1, imp: 0, partner: 'Kho tổng', partnerCode: '1000', note: 'Hàng bổ sung tuần', items: [item(9003, '100021003', 'Bỉm C size M', 10, 320000)] },
    { id: 503, code: 'CK2611-0003', dir: 'in', date: iso(-1), exp: 1, imp: 2, partner: 'Shop Yên Lạc', partnerCode: '2002', note: '', items: [item(9004, '100021004', 'Sữa chua D', 24, 7000)] },
    { id: 504, code: 'CK2611-0004', dir: 'out', date: iso(-2), exp: 1, imp: 1, partner: 'Shop Yên Lạc', partnerCode: '2002', note: 'Đã giao', items: [item(9005, '100021001', 'Sữa bột A 800g', 2, 450000)] },
  ]
  for (let n = 0; n < 56; n++) {
    rows.push({ id: 600 + n, code: `CK2610-${String(100 + n)}`, dir: n % 2 ? 'in' : 'out', date: iso(-3), exp: 1, imp: 1, partner: 'Kho tổng', partnerCode: '1000', note: '', items: [item(9100 + n, '100021005', 'Hàng cũ', 1 + (n % 5), 10000)] })
  }
  return rows
}

let transfers = seed()

function header(t: Raw): TransferTicket {
  const out = t.dir === 'out'
  const [key, label, tone] =
    out
      ? t.exp === 0 ? ['pending', 'Chờ duyệt xuất', 'warning'] : t.imp === 2 ? ['rejected', 'Bên nhận từ chối', 'danger'] : t.imp === 1 ? ['approved', 'Đã giao xong', 'success'] : ['approved', 'Đã xuất · chờ nhận', 'info']
      : t.imp === 2 ? ['rejected', 'Đã từ chối', 'danger'] : t.imp === 1 ? ['approved', 'Đã nhận', 'success'] : ['pending', 'Chờ nhận', 'warning']
  const qty = t.items.reduce((s, i) => s + i.quantity, 0)
  return {
    ledger_id: t.id, code: t.code, code_source: 'BTSoft', title: t.note, direction: t.dir, direction_label: out ? 'Xuất đi' : 'Nhận về',
    flow: out ? 'Chuyển tới' : 'Nhận từ', partner_blog_id: 3, partner_name: `${t.partner} · Kho chính`, partner_code: t.partnerCode, partner_role: 'Cửa hàng',
    my_zone: 'Kho chính', ticket_date: dmy(t.date), note: t.note, total_amount: t.items.reduce((s, i) => s + (i.amount ?? 0), 0), line_count: t.items.length,
    total_quantity: qty, export_status: t.exp, import_status: t.imp, state: key as TransferTicket['state'], state_label: label, state_tone: tone, state_hint: '',
    can_approve: key === 'pending', can_reject: out ? t.imp !== 1 : t.imp !== 2, can_restore: !out && t.imp === 2,
    can_unapprove: out ? t.exp === 1 && t.imp === 0 : t.imp === 1, can_edit_note: true,
    action_label: key === 'pending' ? (out ? 'Duyệt xuất hàng' : 'Duyệt nhận hàng') : '',
  }
}

function filtered(url: URL) {
  const dir = url.searchParams.get('direction') ?? 'all'
  const st = url.searchParams.get('status') ?? 'all'
  const from = url.searchParams.get('date_from') ?? ''
  const to = url.searchParams.get('date_to') ?? ''
  return transfers
    .filter((t) => (dir === 'all' || t.dir === dir) && (!from || t.date >= from) && (!to || t.date <= to))
    .map(header)
    .filter((h) => st === 'all' || h.state === st)
}

function paginate<T>(rows: T[], url: URL, def = 50) {
  const per = Math.max(5, Math.min(100, Number(url.searchParams.get('per_page')) || def))
  const total = rows.length
  const pages = Math.max(1, Math.ceil(total / per))
  const page = Math.min(Math.max(1, Number(url.searchParams.get('page')) || 1), pages)
  const off = (page - 1) * per
  return { slice: rows.slice(off, off + per), pagination: { page, per_page: per, total, pages, from: total ? off + 1 : 0, to: Math.min(off + per, total) } }
}

const LOG: TransferLogRow[] = [
  { icon: '📥', tone: 'blue', title: 'Kéo về phiếu chuyển kho mới từ HTsoft', actor: 'htsoft', actor_label: 'HTsoft', pckcode: 'PCK0001', code: 'CK2611-0002', partner: 'Kho tổng', direction: 'in', direction_label: 'Nhận về', when: '5 phút trước', when_full: '2026-11-25 09:00:00', detail: '1 dòng hàng', diff: [], items: [{ sku: '100021003', name: 'Bỉm C size M', qty: 10 }], items_total: 1, ht: { ngay: '25/11/2026', submited_by: 'KT01' }, ledger_id: 502, raw: { event: 'created' } },
  { icon: '⚠️', tone: 'red', title: 'Kế toán HTsoft SỬA phiếu SAU khi shop đã duyệt — đã đồng bộ & điều chỉnh tồn', actor: 'htsoft', actor_label: 'HTsoft', pckcode: 'PCK0002', code: 'CK2611-0004', partner: 'Shop Yên Lạc', direction: 'out', direction_label: 'Xuất đi', when: '1 giờ trước', when_full: '2026-11-25 08:00:00', detail: 'Đổi SL 1 dòng', diff: [{ k: 'qty', sku: '100021001', name: 'Sữa bột A 800g', from: 3, to: 2 }], items: [], items_total: 1, ht: {}, ledger_id: 504, raw: { event: 'edited_after_approve' } },
  { icon: '✅', tone: 'green', title: 'Shop duyệt phiếu trên BTsoft (đẩy duyệt lên HTsoft)', actor: 'shop', actor_label: 'Shop (BTsoft)', code: 'CK2611-0004', partner: 'Shop Yên Lạc', direction: 'out', direction_label: 'Xuất đi', when: '2 giờ trước', when_full: '2026-11-25 07:00:00', detail: 'Người thao tác: Thu ngân 1', diff: [], items: [], items_total: 0, ht: {}, ledger_id: 504, raw: { event: 'shop_approved' } },
]

// ── Đề nghị chuyển kho ────────────────────────────────────────────────────────────────────────────────────────────────
function seedRequests(): TransferRequestRow[] {
  const today = `${iso(0)} 09:05:01`
  const base = { request_blog_name: 'Shop thử', transfer_blog_name: 'Shop thử', receive_blog_name: 'Shop Vĩnh Tường', htsoft_branch_to_code: null, htsoft_branch_to_name: null, note: '' }
  return [
    { ...base, po_id: 71, po_code: 'DN2611-0001', status: 'pending', htsoft_branch_to_code: '2001', htsoft_branch_to_name: 'CN Vĩnh Tường', total_items: 2, total_quantity: 30, created_at: today, editable: true },
    { ...base, po_id: 72, po_code: 'DN2611-0002', status: 'approved', total_items: 1, total_quantity: 5, created_at: today, editable: false },
    { ...base, po_id: 73, po_code: 'DN2610-0009', status: 'rejected', total_items: 3, total_quantity: 12, created_at: `${iso(-5)} 15:00:00`, editable: false },
  ]
}
let requests = seedRequests()

/** Cho test: đưa dữ liệu giả về ban đầu. */
export function resetKhoChuyenFake() {
  transfers = seed()
  requests = seedRequests()
}

const find = (id: unknown) => transfers.find((t) => t.id === Number(id))

export const wpKhoChuyenHandlers = [
  http.get(wpRestUrl('/internal-transfers'), ({ request }) => {
    const url = new URL(request.url)
    const from = url.searchParams.get('date_from') ?? ''
    if (from && !/^\d{4}-\d{2}-\d{2}$/.test(from)) return wpError(400, 'rest_invalid_param', 'Tham số không hợp lệ: date_from')
    const { slice, pagination } = paginate(filtered(url), url)
    const all = transfers.map(header)
    return HttpResponse.json({
      items: slice,
      pagination,
      summary: {
        in_total: all.filter((h) => h.direction === 'in').length,
        in_pending: all.filter((h) => h.direction === 'in' && h.state === 'pending').length,
        out_total: all.filter((h) => h.direction === 'out').length,
        out_pending: all.filter((h) => h.direction === 'out' && h.state === 'pending').length,
      },
    })
  }),

  http.get(wpRestUrl('/internal-transfers/log'), () => HttpResponse.json({ rows: LOG, count: LOG.length, retention_days: 10 })),

  http.get(wpRestUrl('/internal-transfers/report'), ({ request }) => {
    const url = new URL(request.url)
    const { slice, pagination } = paginate(filtered(url), url)
    const rows = slice.flatMap((h) =>
      (find(h.ledger_id)?.items ?? []).map((it) => ({
        ticket_date: h.ticket_date, code: h.code, direction: h.direction, direction_label: h.direction === 'out' ? 'Xuất kho' : 'Nhập kho', partner: h.partner_name,
        state: h.state, state_label: h.state_label, sku: it.sku, name: it.name, unit: it.unit, quantity: it.quantity, price: it.price, amount: it.amount,
        document_code: '', exp_date: it.exp_date, ticket_note: h.note, item_note: it.note,
      })),
    )
    return HttpResponse.json({
      rows,
      totals: { lines: rows.length, quantity: rows.reduce((s, r) => s + r.quantity, 0), amount: rows.reduce((s, r) => s + (r.amount ?? 0), 0) },
      pagination,
    })
  }),

  http.get(wpRestUrl('/internal-transfers/:id'), ({ params }) => {
    const t = find(params.id)
    if (!t) return wpError(404, 'transfer_detail_failed', 'Không thấy phiếu chuyển kho.')
    return HttpResponse.json({ ticket: header(t), items: t.items })
  }),

  http.post(wpRestUrl('/internal-transfers/:id/:op'), async ({ params, request }) => {
    const t = find(params.id)
    if (!t) return wpError(404, 'transfer_failed', 'Không thấy phiếu chuyển kho.')
    const body = (await request.json()) as { password?: string; note?: string; item_notes?: Record<string, string> }
    const op = String(params.op)
    const out = t.dir === 'out'
    if (['reject', 'restore', 'unapprove'].includes(op) && body.password !== FAKE_KHO_PASSWORD) {
      const msg = op === 'reject' ? 'Sai mật khẩu hủy phiếu. Nhập đúng mật khẩu để hủy.' : op === 'restore' ? 'Sai mật khẩu khôi phục. Nhập đúng mật khẩu để khôi phục phiếu.' : 'Sai mật khẩu. Nhập đúng mật khẩu để quay lại chờ duyệt.'
      return wpError(403, `transfer_${op}_failed`, msg)
    }
    switch (op) {
      case 'approve':
        if (out ? t.exp === 1 : t.imp === 1) return wpError(400, 'transfer_approve_failed', out ? 'Phiếu đã duyệt xuất rồi.' : 'Phiếu đã nhận rồi.')
        if (out) t.exp = 1
        else t.imp = 1
        return HttpResponse.json({ message: out ? 'Đã duyệt xuất — tồn kho shop đã trừ, bên nhận thấy phiếu chờ nhận.' : 'Đã duyệt nhận — tồn kho shop đã cộng.', warnings: [] })
      case 'reject':
        if (out) transfers = transfers.filter((x) => x !== t)
        else t.imp = 2
        return HttpResponse.json({ message: out ? 'Đã hủy phiếu chuyển kho.' : 'Đã từ chối nhận — hàng không tính vào tồn kho shop, bên xuất được trả lại tồn.', warnings: [] })
      case 'restore':
        if (out || t.imp !== 2) return wpError(400, 'transfer_restore_failed', 'Chỉ khôi phục được phiếu nhận đã từ chối.')
        t.imp = 1
        return HttpResponse.json({ message: 'Đã khôi phục — phiếu về ĐÃ NHẬN, tồn kho shop đã cộng.', warnings: [] })
      case 'unapprove':
        if (out) t.exp = 0
        else t.imp = 0
        return HttpResponse.json({ message: out ? 'Đã đưa phiếu về CHỜ DUYỆT XUẤT — hàng trả lại tồn kho shop.' : 'Đã đưa phiếu về CHỜ NHẬN — hàng tạm ra khỏi tồn kho shop.', warnings: [] })
      case 'notes':
        if (typeof body.note === 'string') t.note = body.note
        for (const it of t.items) if (body.item_notes && String(it.item_id) in body.item_notes) it.note = body.item_notes[String(it.item_id)] ?? ''
        return HttpResponse.json({ message: 'Đã lưu ghi chú.' })
      default:
        return wpError(404, 'rest_no_route', 'Không có đường này.')
    }
  }),

  http.get(wpRestUrl('/transfer-requests'), ({ request }) => {
    const url = new URL(request.url)
    const from = url.searchParams.get('created_from') ?? ''
    const to = url.searchParams.get('created_to') ?? ''
    if (from && to && from > to) return wpError(400, 'transfer_request_list_failed', 'Khoảng ngày tạo không hợp lệ.')
    const status = url.searchParams.get('status') ?? ''
    const code = (url.searchParams.get('code') ?? '').toLowerCase()
    const rows = requests.filter((r) => {
      const day = String(r.created_at ?? '').slice(0, 10)
      return (!from || day >= from) && (!to || day <= to) && (!status || r.status === status) && (!code || String(r.po_code ?? '').toLowerCase().includes(code))
    })
    return HttpResponse.json({ rows, pagination: { page: 1, per_page: 50, total: rows.length, total_pages: 1 } })
  }),

  http.post(wpRestUrl('/transfer-requests/delete-all'), async ({ request }) => {
    const { password } = (await request.json()) as { password?: string }
    if (password !== FAKE_KHO_PASSWORD) return wpError(403, 'transfer_request_delete_failed', 'Mật khẩu không đúng.')
    const n = requests.length
    requests = []
    return HttpResponse.json({ message: `Đã xóa vĩnh viễn ${n} phiếu (${n * 2} dòng sản phẩm).`, deleted_headers: n, deleted_items: n * 2 })
  }),

  http.get(wpRestUrl('/transfer-requests/:id'), ({ params }) => {
    const r = requests.find((x) => Number(x.po_id) === Number(params.id))
    if (!r) return wpError(422, 'transfer_request_detail_failed', 'Không tìm thấy phiếu.')
    return HttpResponse.json({
      header: { ...r, created_by_name: 'Thu ngân 1', htsoft_staff_id: 'NV01', htsoft_staff_name: 'Nguyễn Văn A', htsoft_kh_code: 'KH001', htsoft_kh_name: 'Khách nội bộ', htsoft_reason_code: 'XCKho', htsoft_reason_label: 'Xuất chuyển kho' },
      items: [
        { item_id: 1, product_sku: '100021001', product_name: 'Sữa bột A 800g', unit: 'Hộp', quantity: 10, current_stock: 25, note: '', lot_no: 'L01', exp_date: '2027-06-30' },
        { item_id: 2, product_sku: '100021002', product_name: 'Sữa nước B 180ml', unit: 'Hộp', quantity: 20, current_stock: 120, note: 'Gấp', lot_no: '', exp_date: null },
      ],
    })
  }),
]
