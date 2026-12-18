import { HttpResponse, http } from 'msw'
import { taxBuyerRequirement, uuidv7 } from '@tgs/pos-core'
import { AJAX_ENDPOINT, einvoiceReturnUrl, einvoiceSaleUrl, validTaxCode, type EinvoiceItem, type EinvoiceReview } from '@/api/einvoice'
import { wpRestUrl } from '@/api/wpRest'
import { fallbackUrl } from '@/application/fallbackStore'
import type { InvoiceBuyer, Order, OrderLine } from '@/api/types'
import { db } from '../../db'
import { isActive } from '../../scenarios'
import { fail, guard, ok, url } from '../../respond'

// 🧪 Hoá đơn điện tử giả: phía WP (tgs_pos einvoice/sale + REST einvoice/{id}/… chạy handler của tgs-viettel-invoice) và phía PG (invoice-buyer).
// Bám hành vi plugin thật (tgs-viettel-invoice.php): không phát hành lại phiếu đã xong; hàng chính dưới 24 tháng phải
// xác nhận (step under24_warning); lần trước dở dang thì chỉ "Gửi lại"; bill chính không còn dòng gửi thuế → nothing_to_send.
// Kịch bản `einvoice_fail`: lần phát hành đầu lỗi ở bước gửi CQT (để thử nút Gửi lại).

function ledgerIdOf(orderId: string): number {
  let id = db.einvoiceLedger.get(orderId)
  if (!id) {
    id = 7000 + db.einvoiceLedger.size + 1
    db.einvoiceLedger.set(orderId, id)
  }
  return id
}

function orderOfLedger(ledgerId: number): Order | undefined {
  for (const [orderId, id] of db.einvoiceLedger) if (id === ledgerId) return db.orders.get(orderId) ?? db.fallbackOrders.get(orderId)
  return undefined
}

function itemOf(l: OrderLine, i: number): EinvoiceItem {
  return {
    item_id: 90000 + i,
    name: l.name,
    sku: l.sku,
    unit_name: l.unitName,
    quantity: l.unitQty,
    // [2026-12-05 08:40 AM Võ Hoàng] Như plugin thật: giá review là giá CHƯA VAT sau giảm (amount), thuế để riêng ở tax_amount (đóng góp)
    price: l.unitQty > 0 ? l.amount / l.unitQty : 0,
    discount_amount: 0,
    tax_percent: l.taxRate ?? 0,
    is_kct: 0,
    tax_amount: l.taxAmount,
    is_gift: !!l.isGift,
    is_under24_promo_danger: false,
    is_no_tax: l.sendTax === false,
  }
}

function reviewOf(order: Order): EinvoiceReview {
  const items = order.lines.map(itemOf)
  const main = items.filter((x) => !x.is_gift)
  const under24 = [...new Set(main.filter((x) => db.under24Skus.has(x.sku)).map((x) => x.sku))]
  const b = order.invoiceBuyer
  return {
    main_items: main,
    gift_items: items.filter((x) => x.is_gift).map((x) => ({ ...x, is_under24_promo_danger: !!b?.excludedSkus?.includes(x.sku) })),
    all_items: items,
    has_under24_main: under24.length > 0,
    under24_main_skus: under24,
    nothing_to_send: items.every((x) => x.is_no_tax),
    sale_code: order.code,
    sale_date: order.createdAt,
    customer: {
      name: b?.name ?? order.customer.name,
      phone: b?.phone ?? order.customer.phone,
      address: b?.address ?? '',
      tax_code: b?.taxCode ?? '',
      company_name: b?.companyName ?? '',
      email: b?.email ?? '',
    },
  }
}

const err = (data: Record<string, unknown>, status = 200) => HttpResponse.json({ success: false, data }, { status })
const okAjax = (data: Record<string, unknown>) => HttpResponse.json({ success: true, data })
/** Lỗi REST WP của endpoint gọi lại handler AJAX: handler không đặt mã HTTP → 422. */
const restErr = (data: Record<string, unknown>, status = 422) =>
  HttpResponse.json({ code: 'einvoice_failed', message: String(data.message ?? ''), data: { status, details: data } }, { status })

export const einvoiceHandlers = [
  // tgs_pos: đơn PG → phiếu bán bản sao
  // Phiếu hoàn: bản giả chưa dựng hàng chờ điều chỉnh → báo đã đồng bộ, chưa có phiếu điều chỉnh.
  http.get(einvoiceReturnUrl(), ({ params }) =>
    HttpResponse.json({ returnId: String(params.returnId), returnLedgerId: null, saleLedgerId: null, mirrored: false, saleInvoice: null, adjustment: null }),
  ),
  http.get(einvoiceSaleUrl(), ({ params }) => {
    // Bản sao chính thức, hoặc bản dự phòng WP đã ghi (D4): hoá đơn phát hành được trong ngày.
    const order = db.orders.get(String(params.orderId)) ?? db.fallbackOrders.get(String(params.orderId))
    if (!order || order.status !== 'completed') {
      return HttpResponse.json({ orderId: String(params.orderId), saleLedgerId: null, zSaleLedgerId: null, mirrored: false })
    }
    const id = ledgerIdOf(order.id)
    return HttpResponse.json({ orderId: order.id, saleLedgerId: id, zSaleLedgerId: order.zBill ? id + 50000 : null, mirrored: true })
  }),

  // admin-ajax.php của WP — chỉ còn AJAX của chính tgs_pos (NT-BH-034): tra MST (bộ nhớ đệm website), cache kết quả trình duyệt
  // tra, báo bill Zalo. Phần plugin Viettel đi REST tgs-pos/v1/einvoice/{saleLedgerId}/… (bên dưới).
  http.post(AJAX_ENDPOINT, async ({ request }) => {
    const f = new URLSearchParams(await request.text())
    const action = f.get('action') ?? ''
    const ledgerId = Number(f.get('sale_ledger_id') ?? 0)
    if (action === 'tgs_pos_lookup_tax_code') {
      const code = (f.get('tax_code') ?? '').replace(/\D/g, '')
      if (code.length === 12) return okAjax({ personal: true, message: 'Mã căn cước cá nhân — không tra được tên đơn vị.' })
      const hit = db.taxRegistry.get(code.slice(0, 10))
      if (!hit) return err({ message: 'Mã số thuế không tồn tại.' })
      return okAjax({ found: true, tax_code: code, ...hit, is_active: hit.status.includes('Đang hoạt động'), from_cache: false })
    }
    if (action === 'tgs_pos_cache_tax_code') return okAjax({ found: true })
    if (action === 'tgs_pos_sale_bill_zalo_notify') {
      db.zaloNotifies.push({ saleLedgerId: ledgerId, taxState: f.get('tax_state') ?? '', clientError: f.get('client_error') ?? '' })
      return okAjax({ queued: true })
    }
    return err({ message: `Fake chưa làm action ${action}` }, 400)
  }),

  // [2026-11-25 Võ Hoàng] REST tgs-pos/v1/einvoice/{saleLedgerId}/… — chạy handler AJAX của plugin Viettel; lỗi theo khuôn REST
  // WP, `data.details` = nguyên `data` của handler. Luật giả giữ như bản AJAX trước.
  http.get(wpRestUrl('/einvoice/:id/review'), ({ params }) => {
    const order = orderOfLedger(Number(params.id))
    // Phiếu không phải đơn của máy bán giả: nhường handler màn "Kiểm tra gửi thuế" (wpEinvoiceThaoTac.ts), hết thì báo không có.
    if (!order) return undefined
    return HttpResponse.json(reviewOf(order))
  }),

  http.post(wpRestUrl('/einvoice/:id/email'), async ({ request, params }) => {
    const ledgerId = Number(params.id)
    const b = (await request.json()) as { email?: string }
    if (!orderOfLedger(ledgerId)) return restErr({ message: 'Không tìm thấy đơn bán hàng.' })
    if (db.einvoices.get(ledgerId)?.state !== 'done') return restErr({ message: 'Không tìm thấy hoá đơn đã phát hành.' })
    db.einvoiceEmails.push({ saleLedgerId: ledgerId, to: b.email ?? '' })
    return HttpResponse.json({ message: 'Đã gửi email.' })
  }),

  http.post(wpRestUrl('/einvoice/:id/issue'), async ({ request, params }) => {
    const ledgerId = Number(params.id)
    const order = orderOfLedger(ledgerId)
    if (!order) return restErr({ message: 'Không tìm thấy đơn bán hàng.' })
    const b = (await request.json()) as { customer?: Record<string, string>; excludedItemIds?: number[]; forceUnder24?: boolean }
    const st = db.einvoices.get(ledgerId)
    if (st?.state === 'done') return HttpResponse.json({ message: 'Hóa đơn đã được gửi CQT trước đó, hệ thống không phát hành lại.', mode: 'already_done', already_sent: true })
    if (st) return restErr({ message: 'Lần gửi trước chưa hoàn tất. Hãy dùng nút Gửi lại để tiếp tục mà không tạo hóa đơn trùng.', step: 'requires_retry', requires_retry: true }, 409)
    const review = reviewOf(order)
    if (review.nothing_to_send) return HttpResponse.json({ nothing_to_send: true, step: 'nothing_to_send', message: 'Đơn này không có dòng nào phải gửi thuế — toàn bộ nằm ở bill Z, xử lý nội bộ.' })
    if (review.has_under24_main && !b.forceUnder24) {
      return restErr({ message: 'Đơn hàng có sản phẩm chính dưới 24 tháng tuổi. Nhân viên cần xác nhận để tiếp tục.', step: 'under24_warning', under24_skus: review.under24_main_skus, need_confirm: true })
    }
    const buyer = b.customer ?? {}
    const excluded = b.excludedItemIds ?? []
    // NT-BH-034: Viettel từ chối mã số thuế người mua (chưa phát hành — sửa người mua rồi gửi lại được).
    if (buyer.customer_tax_code && db.badBuyerTaxCodes.has(buyer.customer_tax_code)) {
      return restErr({ message: 'BUYER_TAX_CODE: Mã số thuế người mua không hợp lệ.', step: 'issue' })
    }
    if (isActive('einvoice_fail')) {
      db.einvoices.set(ledgerId, { state: 'cqt_error', buyer, excluded })
      return restErr({ message: 'Lỗi gửi CQT (giả).', step: 'send_cqt' })
    }
    const invoiceNo = String(db.nextInvoiceNo++)
    db.einvoices.set(ledgerId, { state: 'done', invoiceNo, buyer, excluded })
    return HttpResponse.json({ message: 'Phát hành và gửi CQT thành công!', invoice_no: invoiceNo, transaction_uuid: uuidv7() })
  }),

  http.post(wpRestUrl('/einvoice/:id/retry'), async ({ request, params }) => {
    const ledgerId = Number(params.id)
    if (!orderOfLedger(ledgerId)) return restErr({ message: 'Không tìm thấy đơn bán hàng.' })
    const st = db.einvoices.get(ledgerId)
    if (!st) return restErr({ message: 'Đơn chưa phát hành lần nào.' })
    // [2026-12-05 08:40 AM Võ Hoàng] Như plugin: chưa phát hành xong thì chạy lại cả luồng với dòng loại trừ + người mua gửi kèm (đóng góp)
    const b = ((await request.json().catch(() => ({}))) ?? {}) as { customer?: Record<string, string>; excludedItemIds?: number[] }
    db.einvoiceRetries.push({ saleLedgerId: ledgerId, excluded: b.excludedItemIds ?? null })
    if (st.state !== 'done') {
      if (Array.isArray(b.excludedItemIds)) st.excluded = b.excludedItemIds
      if (b.customer && Object.keys(b.customer).length) st.buyer = b.customer
      st.state = 'done'
      st.invoiceNo = String(db.nextInvoiceNo++)
    }
    return HttpResponse.json({ message: 'Đã gửi lại thành công.', invoice_no: st.invoiceNo })
  }),

  // tgs_pos fallback-orders (D4): WP ghi đơn dự phòng vào local_ledger tạm (khoá pg:<uuid>, ghi đè khi gửi lại).
  http.post(fallbackUrl(), async ({ request }) => {
    const b = (await request.json()) as { order: Order }
    if (!b.order?.id || b.order.status !== 'completed') return HttpResponse.json({ code: 'invalid', message: 'Thiếu đơn' }, { status: 422 })
    db.fallbackOrders.set(b.order.id, b.order)
    return HttpResponse.json({ orderId: b.order.id, ledgerIds: { sale: ledgerIdOf(b.order.id) }, skipped: false })
  }),

  // PG: người mua + dòng không gửi thuế
  http.post(url('/pos/orders/:id/invoice-buyer'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const order = db.orders.get(String(params.id))
    if (!order) return fail('NOT_FOUND', undefined, 'Không tìm thấy đơn', 404)
    const b = (await request.json()) as InvoiceBuyer
    if (b.taxCode && !validTaxCode(b.taxCode)) return fail('VALIDATION_ERROR', { field: 'taxCode' }, 'Mã số thuế phải có 10 số, 12 số nếu là căn cước công dân, hoặc 13 số nếu là chi nhánh')
    // NT-BH-034: máy chủ kế toán kiểm cùng luật người mua như POS cũ (POS_INVOICE_BUYER).
    const need = taxBuyerRequirement(b)
    if (need.field) return fail('VALIDATION_ERROR', { reason: 'POS_INVOICE_BUYER', field: need.field }, need.message)
    const skus = new Set(order.lines.map((l) => l.sku))
    const bad = (b.excludedSkus ?? []).filter((s) => !skus.has(s))
    if (bad.length) return fail('VALIDATION_ERROR', { field: 'excludedSkus', skus: bad }, 'Mã không có trong đơn')
    order.invoiceBuyer = b
    order.mirror = { status: 'pending' }
    return ok(order)
  }),
]
