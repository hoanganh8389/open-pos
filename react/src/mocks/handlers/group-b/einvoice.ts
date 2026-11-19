import { HttpResponse, http } from 'msw'
import { taxBuyerRequirement, uuidv7 } from '@tgs/pos-core'
import { AJAX_ENDPOINT, einvoiceSaleUrl, validTaxCode, type EinvoiceItem, type EinvoiceReview } from '@/api/einvoice'
import { fallbackUrl } from '@/features/fallback/store'
import type { InvoiceBuyer, Order, OrderLine } from '@/api/types'
import { db } from '../../db'
import { isActive } from '../../scenarios'
import { fail, guard, ok, url } from '../../respond'

// 🧪 Hoá đơn điện tử giả: phía WP (tgs_pos einvoice/sale + AJAX của tgs-viettel-invoice) và phía PG (invoice-buyer).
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
    price: l.unitPrice,
    discount_amount: l.promoDiscount,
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

export const einvoiceHandlers = [
  // tgs_pos: đơn PG → phiếu bán bản sao
  http.get(einvoiceSaleUrl(), ({ params }) => {
    // Bản sao chính thức, hoặc bản dự phòng WP đã ghi (D4): hoá đơn phát hành được trong ngày.
    const order = db.orders.get(String(params.orderId)) ?? db.fallbackOrders.get(String(params.orderId))
    if (!order || order.status !== 'completed') {
      return HttpResponse.json({ orderId: String(params.orderId), saleLedgerId: null, zSaleLedgerId: null, mirrored: false })
    }
    const id = ledgerIdOf(order.id)
    return HttpResponse.json({ orderId: order.id, saleLedgerId: id, zSaleLedgerId: order.zBill ? id + 50000 : null, mirrored: true })
  }),

  // admin-ajax.php của WP
  http.post(AJAX_ENDPOINT, async ({ request }) => {
    const f = new URLSearchParams(await request.text())
    const action = f.get('action') ?? ''
    const ledgerId = Number(f.get('sale_ledger_id') ?? 0)
    // NT-BH-034: AJAX của tgs_pos — tra MST (bộ nhớ đệm website), cache kết quả trình duyệt tra, báo bill Zalo.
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
    const order = orderOfLedger(ledgerId)
    if (!action.startsWith('tgs_viettel_')) return HttpResponse.json({ success: false, data: { message: 'action lạ' } }, { status: 400 })
    if (!order) return err({ message: 'Không tìm thấy đơn bán hàng.' })
    const st = db.einvoices.get(ledgerId)

    if (action === 'tgs_viettel_pos_send_invoice_email') {
      if (st?.state !== 'done') return err({ message: 'Không tìm thấy hoá đơn đã phát hành.' })
      db.einvoiceEmails.push({ saleLedgerId: ledgerId, to: f.get('to_email') ?? '' })
      return okAjax({ message: 'Đã gửi email.' })
    }

    if (action === 'tgs_viettel_pos_get_items_for_review') return okAjax(reviewOf(order) as unknown as Record<string, unknown>)

    if (action === 'tgs_viettel_send_from_sale') {
      if (st?.state === 'done') return okAjax({ message: 'Hóa đơn đã được gửi CQT trước đó, hệ thống không phát hành lại.', mode: 'already_done', already_sent: true })
      if (st) return err({ message: 'Lần gửi trước chưa hoàn tất. Hãy dùng nút Gửi lại để tiếp tục mà không tạo hóa đơn trùng.', step: 'requires_retry', requires_retry: true }, 409)
      const review = reviewOf(order)
      if (review.nothing_to_send) return okAjax({ nothing_to_send: true, step: 'nothing_to_send', message: 'Đơn này không có dòng nào phải gửi thuế — toàn bộ nằm ở bill Z, xử lý nội bộ.' })
      if (review.has_under24_main && !f.get('force_under24')) {
        return err({ message: 'Đơn hàng có sản phẩm chính dưới 24 tháng tuổi. Nhân viên cần xác nhận để tiếp tục.', step: 'under24_warning', under24_skus: review.under24_main_skus, need_confirm: true })
      }
      const buyer = JSON.parse(f.get('customer_override') || '{}') as Record<string, string>
      const excluded = JSON.parse(f.get('excluded_item_ids') || '[]') as number[]
      // NT-BH-034: Viettel từ chối mã số thuế người mua (chưa phát hành — sửa người mua rồi gửi lại được).
      if (buyer.customer_tax_code && db.badBuyerTaxCodes.has(buyer.customer_tax_code)) {
        return err({ message: 'BUYER_TAX_CODE: Mã số thuế người mua không hợp lệ.', step: 'issue' })
      }
      if (isActive('einvoice_fail')) {
        db.einvoices.set(ledgerId, { state: 'cqt_error', buyer, excluded })
        return err({ message: 'Lỗi gửi CQT (giả).', step: 'send_cqt' })
      }
      const invoiceNo = String(db.nextInvoiceNo++)
      db.einvoices.set(ledgerId, { state: 'done', invoiceNo, buyer, excluded })
      return okAjax({ message: 'Phát hành và gửi CQT thành công!', invoice_no: invoiceNo, transaction_uuid: uuidv7() })
    }

    if (action === 'tgs_viettel_pos_retry_invoice') {
      if (!st) return err({ message: 'Đơn chưa phát hành lần nào.' })
      if (st.state !== 'done') {
        st.state = 'done'
        st.invoiceNo = String(db.nextInvoiceNo++)
      }
      return okAjax({ message: 'Đã gửi lại thành công.', invoice_no: st.invoiceNo })
    }
    return err({ message: `Fake chưa làm action ${action}` }, 400)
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
