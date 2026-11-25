// [2026-11-25 Võ Hoàng] Giả REST thao tác của màn "Kiểm tra gửi thuế" (TGS_POS_Einvoice_Thao_Tac_Rest) (đóng góp)
import { HttpResponse, http } from 'msw'
import type { EinvoiceItem } from '@/api/einvoice'
import type { ResendReview } from '@/api/einvoiceThaoTac'
import { wpRestUrl } from '@/api/wpRest'

// 🧪 Máy thật: REST tgs-pos/v1/einvoice/… chạy ĐÚNG handler AJAX của trang cũ (plugin tgs-viettel-invoice / tgs_pos). Khuôn lỗi
// REST WP: { code: einvoice_failed, message, data: { status, details } }, details = nguyên `data` của handler. Chạy WP thật thì để
// `wpBackoffice` trong VITE_API_REAL. Bám phiếu giả của danh sách (wpPayments.ts: 9101–9105, phiếu điều chỉnh queue 77 / hoàn 8801).
// Mật khẩu xác nhận GIẢ: 'mat-khau-gia' (mật khẩu thật chỉ máy chủ biết).

export const FAKE_CONFIRM_PASSWORD = 'mat-khau-gia'

const restErr = (status: number, data: Record<string, unknown>) =>
  HttpResponse.json({ code: 'einvoice_failed', message: String(data.message ?? ''), data: { status, details: data } }, { status })

/** Lời gọi ghi đã nhận (test đọc). */
export const thaoTacCalls = {
  dangerFlags: [] as { id: number; flags: unknown }[],
  resend: [] as { id: number; customer: Record<string, string>; excludedItemIds: number[] }[],
  recover: [] as { id: number; manualInvoiceNo?: string; compensate?: boolean }[],
  replacement: [] as { id: number; replacementInvoiceNo: string }[],
  invoiceDate: [] as { id: number; invoiceDate: string }[],
  confirm: [] as number[],
}
let bookClose = { active: false, label: '' }

export function setFakeBookClose(label: string) {
  bookClose = { active: label !== '', label }
}

export function resetEinvoiceThaoTacMock() {
  for (const v of Object.values(thaoTacCalls)) v.length = 0
  bookClose = { active: false, label: '' }
}

const line = (o: Partial<EinvoiceItem> & Pick<EinvoiceItem, 'item_id' | 'name' | 'sku'>): EinvoiceItem => ({
  unit_name: 'Hộp', quantity: 1, price: 0, discount_amount: 0, tax_percent: 8, is_kct: 0, tax_amount: 0, is_gift: false, is_under24_promo_danger: false, is_no_tax: false, ...o,
})

const CUSTOMER = { name: 'Nguyễn Thị Lan', phone: '0901234567', address: '', tax_code: '', company_name: '', email: '' }

/** 9103: có sữa dưới 24 tháng (phải xác nhận lần hai) + quà 0đ + phiếu Z tách riêng. 9105: đơn thường. 9104: đã có số, CQT lỗi. */
function reviewOf(id: number): ResendReview | null {
  if (![9103, 9104, 9105].includes(id)) return null
  const under24 = id === 9103
  const main = [
    line({ item_id: id * 10 + 1, name: under24 ? 'Sữa bột Optimum 1 400g' : 'Sữa tươi ít đường 180ml', sku: under24 ? 'SUA-U24' : 'SUA-002', price: 320000, quantity: under24 ? 2 : 12 }),
  ]
  const gifts = [line({ item_id: id * 10 + 2, name: 'Bình nước tặng', sku: 'BINH-01', is_gift: true, gift_scope: 'order', gift_parent_resolution: 'order' })]
  return {
    main_items: main,
    gift_items: gifts,
    all_items: [...main, ...gifts],
    has_under24_main: under24,
    under24_main_skus: under24 ? ['SUA-U24'] : [],
    nothing_to_send: false,
    sale_code: `26002BT1010${id - 9100}`,
    sale_date: '2026-11-25 11:30:00',
    customer: CUSTOMER,
    promo_split: under24 ? { sale_code: '26002BT10103Z', items: [line({ item_id: 99001, name: 'Khăn sữa Z', sku: 'KHAN-01Z', is_no_tax: true })] } : null,
    is_promo_split_sale: false,
  }
}

const body = async <T,>(r: Request) => ((await r.json().catch(() => ({}))) ?? {}) as T

export const wpEinvoiceThaoTacHandlers = [
  http.get(wpRestUrl('/einvoice/book-close'), () => HttpResponse.json(bookClose)),

  // Sau handler của máy bán (einvoice.ts) — nó nhường các phiếu không phải đơn của máy bán giả.
  http.get(wpRestUrl('/einvoice/:id/review'), ({ params }) => {
    const r = reviewOf(Number(params.id))
    return r ? HttpResponse.json(r) : restErr(422, { message: 'Không tìm thấy đơn bán hàng.' })
  }),

  http.post(wpRestUrl('/einvoice/:id/danger-flags'), async ({ request, params }) => {
    const b = await body<{ flags?: unknown[] }>(request)
    thaoTacCalls.dangerFlags.push({ id: Number(params.id), flags: b.flags ?? [] })
    return HttpResponse.json({ message: `Đã cập nhật ${(b.flags ?? []).length} dòng.`, updated: (b.flags ?? []).length })
  }),

  http.post(wpRestUrl('/einvoice/:id/resend'), async ({ request, params }) => {
    const id = Number(params.id)
    const b = await body<{ customer?: Record<string, string>; excludedItemIds?: number[] }>(request)
    thaoTacCalls.resend.push({ id, customer: b.customer ?? {}, excludedItemIds: b.excludedItemIds ?? [] })
    if (id === 9105) return restErr(400, { message: 'Không kết nối được Viettel (cURL error 28).', step: 'issue' })
    if (id === 9104) return HttpResponse.json({ message: 'Đã gửi lại CQT thành công.', mode: 'send_cqt_only', invoice_no: 'C26MPT00125' })
    return HttpResponse.json({ message: 'Phát hành và gửi CQT thành công!', mode: 'full_flow', invoice_no: 'C26MPT00200' })
  }),

  http.post(wpRestUrl('/einvoice/:id/recover-no'), async ({ request, params }) => {
    const id = Number(params.id)
    const b = await body<{ manualInvoiceNo?: string; compensate?: boolean }>(request)
    thaoTacCalls.recover.push({ id, ...b })
    const no = (b.manualInvoiceNo ?? '').trim()
    if (b.compensate && !no) return restErr(400, { message: 'Chưa nhập số hóa đơn Viettel.' })
    if (b.compensate && !/^C\d{2}[A-Z]{3}\d+$/.test(no)) {
      return restErr(400, { message: `Không tra thấy hóa đơn số ${no} trên Viettel — kiểm tra lại số hóa đơn. Chưa đổi gì trên đơn.`, step: 'compensate_not_found' })
    }
    if (!no) return restErr(400, { message: 'Chưa tự tra được số.', step: 'no_invoice_no', allow_manual: true })
    return HttpResponse.json({ message: `Đã lấy số hóa đơn ${no} về và chốt "Thành công" (hóa đơn đã có trên Viettel).`, invoice_no: no, cqt_ok: true, sale_ledger_id: id })
  }),

  http.post(wpRestUrl('/einvoice/:id/replacement'), async ({ request, params }) => {
    const b = await body<{ replacementInvoiceNo?: string; password?: string }>(request)
    if (b.password !== FAKE_CONFIRM_PASSWORD) return restErr(403, { message: 'Mật khẩu không đúng.' })
    if (!b.replacementInvoiceNo) return restErr(400, { message: 'Thiếu phiếu hoặc số hoá đơn thay thế.' })
    thaoTacCalls.replacement.push({ id: Number(params.id), replacementInvoiceNo: b.replacementInvoiceNo })
    return HttpResponse.json({ success: true, message: `Đã gắn hoá đơn thay thế ${b.replacementInvoiceNo}.` })
  }),

  http.post(wpRestUrl('/einvoice/:id/invoice-date'), async ({ request, params }) => {
    const b = await body<{ invoiceDate?: string; password?: string }>(request)
    if (b.password !== FAKE_CONFIRM_PASSWORD) return restErr(403, { message: 'Mật khẩu không đúng.' })
    const d = b.invoiceDate ?? ''
    if (!/^\d{4}-\d{2}-\d{2}$/.test(d) && !/^\d{1,2}\/\d{1,2}\/\d{4}$/.test(d)) return restErr(400, { message: 'Ngày hóa đơn không hợp lệ (dùng dd/mm/yyyy).' })
    thaoTacCalls.invoiceDate.push({ id: Number(params.id), invoiceDate: d })
    return HttpResponse.json({ message: 'Đã cập nhật ngày hóa đơn.' })
  }),

  http.get(wpRestUrl('/einvoice/:id/logs'), ({ params }) =>
    HttpResponse.json({
      latest_invoice: { local_viettel_invoice_id: 1, sale_ledger_id: Number(params.id), invoice_state: 'issue_error', issue_transaction_uuid: 'tx-gia-0001', issue_http_code: 0, cqt_http_code: '' },
      logs: [
        { local_viettel_invoice_log_id: 2, step_name: 'issue', http_code: 0, endpoint: 'https://example.invalid/InvoiceAPI/createInvoice', error_message: 'cURL error 28: Operation timed out', response_payload: '', created_at: '2026-11-25 14:19:30' },
        { local_viettel_invoice_log_id: 1, step_name: 'build_payload', http_code: 200, endpoint: '', error_message: '', response_payload: '{"ok":true}', created_at: '2026-11-25 14:19:00' },
      ],
    }),
  ),

  http.get(wpRestUrl('/einvoice/:id/bill'), ({ params }) =>
    HttpResponse.json({
      id: Number(params.id), code: `26002BT1010${Number(params.id) - 9100}`, customer_name: 'Nguyễn Thị Lan', customer_phone: '0901234567', customer_tax_code: '',
      total: 200000, discount: 0, created_at: '2026-11-25 09:10:00', cashier_name: 'Thu ngân 1', payment_method_label: 'Tiền mặt', order_note: '',
      items: [{ name: 'Sữa tươi ít đường 180ml', sku: 'SUA-002', qty: 12, unit_quantity: 12, unit_name: 'Hộp', price: 16667, display_line_total: 200000 }],
      promo_split: Number(params.id) === 9102 ? { sale_code: '26002BT10102Z' } : null, parent_sale: null,
    }),
  ),

  http.get(wpRestUrl('/einvoice/return/:id/bill'), ({ params }) =>
    Number(params.id) === 8801
      ? HttpResponse.json({
          header: { code: 'PHH-85075817', created_at: '2026-11-25 15:00:00', sale_code: '26002BT10101', cashier_name: 'Thu ngân 1', customer_name: 'Khách lẻ', customer_phone: '', total_amount: 50000, reason: 'Khách đổi ý' },
          items: [{ product_name: 'Sữa tươi ít đường 180ml', product_sku: 'SUA-002', display_quantity: 3, unit_name: 'Hộp', display_unit_price_after_tax: 16667, line_total_after_tax: 50000 }],
        })
      : restErr(404, { message: 'Không tìm thấy phiếu hoàn.' }),
  ),

  http.get(wpRestUrl('/einvoice/return/:id/pdf'), ({ params }) =>
    HttpResponse.json({ message: 'Đã lấy PDF hóa đơn điều chỉnh.', file_name: `dieu-chinh-${String(params.id)}.pdf`, mime_type: 'application/pdf', invoice_no: 'C26MPT00300', file_bytes_base64: btoa('%PDF-1.4\n% gia\n') }),
  ),

  http.get(wpRestUrl('/einvoice/return-adjustment/:queueId'), ({ params }) => {
    const id = Number(params.queueId)
    if (id !== 77) return restErr(404, { message: 'Không tìm thấy yêu cầu điều chỉnh của shop hiện tại.' })
    return HttpResponse.json({
      id,
      status: 'preview_required',
      message: 'Kiểm tra hóa đơn điều chỉnh giảm trước khi gửi Viettel/CQT.',
      preview: {
        return_code: 'PHH-85075817', return_scope_label: 'Hoàn một phần hóa đơn', original_template_code: '1/1156', original_invoice_series: 'C26MPT',
        original_invoice_no: 'C26MPT00123', original_issue_date: '25/11/2026', payment_method_name: 'TM/CK',
        seller: { name: 'Shop thử (giả)', tax_code: '0101234567', address: '1 Phố Giả', phone: '0240000000' },
        buyer: { name: 'Bán cho người tiêu dùng', company_name: '', tax_code: '', address: '', phone: '' },
        items: [
          { itemName: 'Sữa tươi ít đường 180ml', itemCode: 'SUA-002', itemNote: 'Điều chỉnh giảm số lượng', unitName: 'Hộp', quantity: 3, unitPrice: 15432, itemTotalAmountWithoutTax: 46296, taxPercentage: 8, taxAmount: 3704, itemTotalAmountWithTax: 50000 },
          { itemName: '', quantity: 0 },
        ],
        totals: { total_before_tax: 46296, total_tax: 3704, total_after_tax: 50000 },
        adjusted_note: 'Khách trả hàng', invoice_note: 'Điều chỉnh giảm cho hóa đơn C26MPT00123',
      },
    })
  }),

  http.post(wpRestUrl('/einvoice/return-adjustment/:queueId/confirm'), ({ params }) => {
    const id = Number(params.queueId)
    thaoTacCalls.confirm.push(id)
    return HttpResponse.json({ id, status: 'done', invoice_no: 'C26MPT00300', message: 'Đã gửi hóa đơn điều chỉnh giảm lên CQT thành công.' })
  }),
]
