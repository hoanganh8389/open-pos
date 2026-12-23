import { customerInvoiceInfo } from '@/features/checkout/checkout'
import { HttpResponse, http } from 'msw'
import { checkPolicyRefs, computePromotions, findSaleUnit, policyRefOf, type LedgerEntry, isFullPhone, lineAmounts, normalizePhone, requestHash, validateSplitParts, type ErrorCode, type PromoCartLine } from '@tgs/pos-core'
import type { CreateOrderResult, Customer, Order, OrderDraft, OrderLine, PromotionPolicy, QrNotify, ReturnDraft, ReturnOrder } from '@/api/types'
import { messageFor } from '@/core/messages/vi'
import { productUnits, sendsTax } from '@/features/catalog/productUnits'
import { splitZBill, zBillCode } from '@/core/zBill'
import { giftTaxMessage, giftTaxOffenders } from '@/core/giftTax'
import { buildPromoLookups, promoId, promoNow } from '@/features/promotions/promoLookups'
import { settleLoyalty } from '../../fakeLoyalty'
import { MIN_TOTAL, PAYMENT_METHODS, findSaleSource, availableQty, currentPromotions, db, recordPromotionUsage, releaseReservations, takeSaleCode } from '../../db'
import { deviceIdOf, fail, guard, ok, url } from '../../respond'
import { createCustomer, findByPhone } from './customers'
import { isActive } from '../../scenarios'
import { holdQr, qrPartOf, renewQr, settleQr, type QrFail } from '../../qr'
import { createReturn, currentBranch, findOrder, once, returnableOf, rollbackReturn, seedRemoteOrders } from './backoffice'
import { refundFor } from '@/features/returns/refund'
import { applyShopVouchers, type VoucherUse } from '@/features/voucher/shopVoucher'
import { issuedFor, markUsed, takeVouchers } from '../../fakeShopVouchers'

// 🧪 FAKE nhóm B (docs 06 §2.5, §3). Hành vi bám docs 04 §5 và 13 §2:
// - cùng Idempotency-Key + cùng nội dung → trả lại response cũ, header Idempotent-Replayed;
// - cùng key, đang xử lý → 409 IN_PROGRESS; cùng key, khác nội dung → 422 IDEMPOTENCY_MISMATCH;
// - trùng id đơn (key khác) → trả đơn đã có;
// - lỗi 5xx không được ghi nhớ, client gửi lại được.
// Fake hỗ trợ cash / credit / qr / split (tối đa một phần QR). Đơn có phần QR: src/mocks/qr.ts.

const PRICE_BUMP_FOR_SCENARIO = 1000

type Outcome = { status: number; body: unknown }

export const orderHandlers = [
  // Trước GET /pos/orders/:id ("lookup" không phải id đơn).
  http.get(url('/pos/orders/lookup'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    seedRemoteOrders()
    const code = new URL(request.url).searchParams.get('code')?.trim().toUpperCase() ?? ''
    const order = [...db.orders.values(), ...db.remoteOrders.values()].find((o) => o.code.toUpperCase() === code)
    return order ? ok(order) : fail('NOT_FOUND', { code }, 'Không tìm thấy đơn ở shop nào của công ty', 404)
  }),

  http.post(url('/pos/orders'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked

    const key = request.headers.get('Idempotency-Key')
    if (!key) return fail('VALIDATION_ERROR', { header: 'Idempotency-Key' }, 'Thiếu Idempotency-Key')
    const draft = (await request.json()) as OrderDraft
    const hash = await requestHash(draft)

    const seen = db.idempotency.get(key)
    if (seen && seen.hash !== hash) return fail('IDEMPOTENCY_MISMATCH')
    if (seen?.state === 'processing') return fail('IN_PROGRESS')
    if (seen?.state === 'done') {
      return HttpResponse.json(seen.body as object, { status: seen.status, headers: { 'Idempotent-Replayed': 'true' } })
    }
    if (isActive('in_progress') && !db.inProgressSeen.has(key)) {
      db.inProgressSeen.add(key)
      return fail('IN_PROGRESS')
    }

    db.idempotency.set(key, { hash, state: 'processing' })
    const outcome = createOrder(draft, deviceIdOf(request))
    if (outcome.status >= 500) db.idempotency.delete(key)
    else db.idempotency.set(key, { hash, state: 'done', ...outcome })

    // Đơn đã tạo nhưng "mất" response lần đầu: lần gửi lại cùng key sẽ nhận bản replay.
    if (isActive('lost_response') && !db.lostResponseSeen.has(key)) {
      db.lostResponseSeen.add(key)
      return HttpResponse.error()
    }
    // G1: kế toán ghi đơn xong nhưng phản hồi bị sửa tổng (kế toán bị chiếm quyền / proxy sửa) — máy bán phải ra "chưa rõ".
    if (isActive('corrupt_order') && outcome.status < 300) {
      const body = structuredClone(outcome.body) as { data: { order: { total: number } } }
      body.data.order.total += 1_000_000
      return HttpResponse.json(body, { status: outcome.status })
    }
    return HttpResponse.json(outcome.body as object, { status: outcome.status })
  }),

  http.get(url('/pos/orders/:id'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const order = db.orders.get(String(params.id))
    return order ? ok(order) : fail('NOT_FOUND', undefined, 'Không tìm thấy đơn', 404)
  }),

  http.post(url('/pos/orders/:id/lines/:lineId/move-to-z'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const order = db.orders.get(String(params.id))
    if (!order) return fail('NOT_FOUND', undefined, 'Không tìm thấy đơn', 404)
    const line = order.lines.find((l) => l.lineId === String(params.lineId))
    if (!line) {
      // Gọi lại sau khi đã chuyển (mất phản hồi lần đầu) → trả đơn như đã chuyển.
      if (order.zBill?.lines.some((l) => l.lineId === String(params.lineId))) return ok(order)
      return fail('NOT_FOUND', undefined, 'Không có dòng này ở bill chính', 404)
    }
    if (line.amount + line.taxAmount !== 0) return fail('CONFLICT', { lineId: line.lineId }, 'Chỉ chuyển được dòng 0đ sang bill Z (dòng đã thu tiền phải lên hoá đơn)')
    if (order.status !== 'completed') return fail('CONFLICT', { status: order.status }, 'Chỉ chuyển dòng của đơn đã hoàn tất')
    order.lines = order.lines.filter((l) => l !== line)
    order.zBill = { code: order.zBill?.code ?? `${order.code}Z`, lines: [...(order.zBill?.lines ?? []), line] }
    return ok(order)
  }),

  http.post(url('/pos/orders/:id/cancel'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const order = db.orders.get(String(params.id))
    if (!order) return fail('NOT_FOUND', undefined, 'Không tìm thấy đơn', 404)
    if (order.status === 'awaiting_payment') {
      releaseReservations(order.id)
      db.qrQty.delete(order.id)
      order.status = 'cancelled'
    } else if (order.status !== 'cancelled') {
      return fail('CONFLICT', { status: order.status }, 'Chỉ huỷ được đơn đang chờ thanh toán')
    }
    return ok(order)
  }),

  // Đổi hàng (#22): phiếu hoàn + đơn mới trong một giao dịch; tiền hoàn đối trừ vào đơn mới. Một bên hỏng → không ghi gì.
  http.post(url('/pos/exchanges'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = (await request.json()) as { id: string; return: ReturnDraft; order: OrderDraft }
    const deviceId = deviceIdOf(request)
    return once(request, body, () => {
      const src = findOrder(body.return.orderId)
      if (!src) return { status: 404, body: { ok: false, error: { code: 'NOT_FOUND', message: 'Không tìm thấy đơn gốc' } } }
      const info = returnableOf(src)
      const refund = body.return.lines.reduce((t, x) => {
        const l = info.lines.find((y) => y.lineId === x.lineId)
        return t + (l ? refundFor(l, x.qty) : 0)
      }, 0)
      // Đổi phải bằng hoặc cao hơn giá trị hàng trả (họp 04/11). Thấp hơn → làm hoàn tiền thường + bán mới.
      if (body.order.clientTotal < refund) {
        return { status: 422, body: { ok: false, error: { code: 'VALIDATION_ERROR', message: `Đổi hàng phải bằng hoặc cao hơn giá trị hàng trả (${refund}). Trường hợp đặc biệt: hoàn tiền rồi bán đơn mới.`, details: { refund, total: body.order.clientTotal } } } }
      }
      const r = createReturn({ ...body.return, refundMethod: 'doi_tru' }, { exchange: true })
      if (r.status >= 300) return r
      const ret = (r.body as { data: ReturnOrder }).data
      const o = createOrder(body.order, deviceId, { offset: ret.refundTotal })
      if (o.status >= 300) {
        rollbackReturn(ret.id)
        return o
      }
      const result = (o.body as { data: CreateOrderResult }).data
      ret.exchangeOrderId = result.order.id
      return { status: 201, body: { ok: true, data: { return: ret, order: result } } }
    })
  }),

  http.post(url('/pos/orders/:id/qr/renew'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const order = db.orders.get(String(params.id))
    if (!order) return fail('NOT_FOUND', undefined, 'Không tìm thấy đơn', 404)
    return reply(renewQr(order))
  }),

  // NT-BH-009: máy bán chuyển tiếp xác nhận tiền về (ngân hàng báo / bấm tay) cho module pos — fake dùng lại settleQr.
  http.post(url('/pos/orders/:id/qr/confirm'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = (await request.json()) as { amount: number; paymentRef?: string }
    return reply(settleQr({ orderId: String(params.id), paymentRef: body.paymentRef ?? `may-ban-${String(params.id)}`, amount: body.amount, paidAt: new Date().toISOString() }))
  }),

  // Máy chủ ↔ máy chủ: chỉ cổng WP gọi (bản thật kiểm chữ ký HMAC; fake gọi thẳng settleQr từ cổng giả).
  http.post(url('/pos/payments/qr/notify'), async ({ request }) => {
    const blocked = await guard(request, { anonymous: true })
    if (blocked) return blocked
    return reply(settleQr((await request.json()) as QrNotify))
  }),
]

function reply(r: QrFail | Order) {
  return 'error' in r ? fail(r.error, r.details, r.message, r.error === 'NOT_FOUND' ? 404 : undefined) : ok(r)
}

// Lỗi nghiệp vụ được ghi nhớ theo Idempotency-Key như response thành công, nên dựng body tại đây.
function error(code: ErrorCode, status: number, details?: unknown, message?: string): Outcome {
  return { status, body: { ok: false, error: { code, message: message ?? messageFor(code), details } } }
}

// [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (đóng góp): số quà / hàng được giảm theo chương trình có hạn mức của đơn (fake: số lượng theo ĐVT gửi lên).
function promoLimitUse(draft: OrderDraft): { policyKey: string; kind: 'gift' | 'discountQty'; qty: number; remaining: number | null }[] {
  const out: { policyKey: string; kind: 'gift' | 'discountQty'; qty: number; remaining: number | null }[] = []
  for (const lim of db.promoLimits) {
    const own = draft.lines.filter((l) => l.policyRef?.key === lim.policyKey)
    const gift = own.filter((l) => l.isGift && l.policyRef?.line === 'gift').reduce((t, l) => t + l.unitQty, 0)
    const disc = own.filter((l) => !l.isGift && l.policyRef?.line === 'discount' && (l.promoDiscount ?? 0) > 0).reduce((t, l) => t + (l.promoQty ?? l.unitQty), 0)
    if (gift > 0) out.push({ policyKey: lim.policyKey, kind: 'gift', qty: gift, remaining: lim.gift.remaining })
    if (disc > 0) out.push({ policyKey: lim.policyKey, kind: 'discountQty', qty: disc, remaining: lim.discountQty.remaining })
  }
  return out
}

/** `offset`: đổi hàng — đơn phải có phần thanh toán doi_tru đúng bằng số này (tiền hàng trả lại). */
function createOrder(draft: OrderDraft, deviceId: string, opts: { offset?: number } = {}): Outcome {
  const existing = db.orders.get(draft.id)
  if (existing) return { status: 200, body: { ok: true, data: resultOf(existing, []) } }

  const offline = Boolean(draft.offlineCreatedAt)
  if (!draft.lines?.length) return error('VALIDATION_ERROR', 422, { field: 'lines' }, 'Giỏ hàng trống')
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C1 / C5 / C6 / C10, như module pos — đóng góp): dòng giảm tay / quà tay bắt lý do 1–200 ký tự; người không được chọn
  // → POS_MANUAL_DISCOUNT (đơn mất mạng gửi bù vẫn nhận); hạ quà chương trình thiếu lý do → lỗi kiểm dữ liệu.
  const manualLines = draft.lines.filter((x) => x.manualDiscount || x.giftKey?.startsWith('tay:'))
  const badReason = (r: string | undefined) => !r || r.trim().length < 1 || r.trim().length > 200
  if (!offline) {
    const noReason = manualLines.find((x) => badReason(x.manualReason))
    if (noReason) return error('VALIDATION_ERROR', 422, { field: 'manualReason', lineId: noReason.lineId }, 'Dòng giảm tay / quà ngoài CTKM phải có lý do (1–200 ký tự)')
    if (manualLines.length && (!db.manualPromo || isActive('no_manual_promo'))) return error('VALIDATION_ERROR', 422, { reason: 'POS_MANUAL_DISCOUNT', items: manualLines.map((x) => ({ sku: x.sku })) }, 'Người bán chưa được chọn tặng quà / giảm ngoài CTKM')
    const short = (draft.giftEntitlements ?? []).find((e) => e.given < e.entitled && badReason(e.reason))
    if (short) return error('VALIDATION_ERROR', 422, { field: 'giftEntitlements', policyKey: short.policyKey, sku: short.sku }, 'Hạ quà chương trình phải có lý do')
  }
  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5 / D8, như module pos — đóng góp): đơn online vượt phần còn lại của hạn mức SL quà / hàng được giảm
  // → POS_PROMO_QUOTA { policyKey, kind, remaining }; đơn mất mạng gửi bù vẫn nhận. Đơn nhận thì trừ phần còn lại.
  const limitUse = promoLimitUse(draft)
  if (!offline) {
    const over = limitUse.find((u) => u.remaining !== null && u.qty > u.remaining)
    if (over) return error('VALIDATION_ERROR', 422, { reason: 'POS_PROMO_QUOTA', policyKey: over.policyKey, kind: over.kind, remaining: over.remaining }, 'Chương trình đã hết hạn mức số lượng')
  }
  // Chưa mở ca (đã chốt ca cũ) → không nhận đơn mới. Đơn mang mã ca cũ mà đang có ca mở (gửi lại sau khi tải trang /
  // đổi ca) thì vẫn nhận, tính vào ca đang mở: đơn đó khách đã trả tiền. Đơn offline luôn nhận.
  if (!offline && !db.shift) return error('CONFLICT', 409, { field: 'shiftId' }, 'Ca bán đã chốt, mở ca mới để bán tiếp')

  // Giá và thuế do "server" quyết định; client chỉ gửi giá để so lệch.
  type Priced = { draft: OrderDraft['lines'][number]; name: string; unitName: string; unitRatio: number; unitPrice: number; taxRate: number }
  const sale: Priced[] = []
  const priceChanges: { sku: string; price: number }[] = []
  const untaxed: string[] = []
  for (const l of draft.lines.filter((x) => !x.isGift)) {
    const product = db.productsBySku.get(l.sku)
    if (!product) return error('VALIDATION_ERROR', 422, { sku: l.sku }, `Không có mã ${l.sku}`)
    if (product.taxRate === null) untaxed.push(l.sku)
    // ĐVT nhận theo TÊN (không theo tỉ lệ: hai ĐVT cùng tỉ lệ là bình thường); giá là giá trọn 1 ĐVT đó, chưa khai = 0.
    const unit = findSaleUnit(productUnits(product), l.unitName)
    if (!unit) return error('VALIDATION_ERROR', 422, { sku: l.sku, unitName: l.unitName }, `Mã ${l.sku} không bán theo ĐVT "${l.unitName}"`)
    const unitPrice = (unit.price ?? 0) + (isActive('price_changed') ? PRICE_BUMP_FOR_SCENARIO : 0)
    if (unitPrice !== l.clientUnitPrice) priceChanges.push({ sku: l.sku, price: unitPrice })
    sale.push({ draft: l, name: product.name, unitName: unit.unit, unitRatio: unit.ratio, unitPrice, taxRate: product.taxRate ?? 0 })
  }

  // Khuyến mãi: tính lại bằng CÙNG code với máy (D14), đúng lựa chọn máy gửi (không tự tick thêm).
  // Quà khuyến mãi (giftKey của chương trình) và quà đổi điểm (giftKey lp:…) kiểm riêng.
  const giftDrafts = draft.lines.filter((x) => x.isGift && !x.giftKey?.startsWith('lp:') && !x.giftKey?.startsWith('tay:'))
  const manualGiftDrafts = draft.lines.filter((x) => x.isGift && x.giftKey?.startsWith('tay:'))
  const rewardDrafts = draft.lines.filter((x) => x.isGift && x.giftKey?.startsWith('lp:'))
  const carved = (lineId: string) => giftDrafts.filter((g) => g.giftSourceLineId === lineId).reduce((t, g) => t + g.unitQty, 0)
  const promoLines: PromoCartLine[] = sale.map((p) => ({
    key: p.draft.lineId,
    productId: promoId(p.draft.sku),
    sku: p.draft.sku,
    name: p.name,
    unitName: p.unitName,
    unitRatio: p.unitRatio,
    unitPrice: p.unitPrice,
    qty: p.draft.unitQty + carved(p.draft.lineId),
    excluded: !!p.draft.manualDiscount,
  }))
  const promoCustomer = promotionCustomer(draft.customer)
  const couponCodes = draft.promotionSelections.flatMap((x) => (x.kind === 'coupon' ? [x.code] : []))
  // Voucher đổi điểm: tra ở kho voucher trước (như POS cũ), không có mới là mã của chương trình.
  const vouchers = couponCodes.flatMap((c) => db.vouchers.get(c.trim().toUpperCase()) ?? [])
  const promo = computePromotions({
    policies: currentPromotions(),
    lookups: buildPromoLookups(db.products, { hclSkus: {} }, availableQty),
    now: promoNow(),
    storeId: 2,
    ...(promoCustomer ? { customer: promoCustomer } : {}),
    lines: promoLines,
    selected: Object.fromEntries(draft.promotionSelections.flatMap((x) => (x.kind === 'row' ? [[x.rowKey, true as const]] : []))),
    coupons: couponCodes,
    vouchers,
    ...('partnerId' in draft.customer ? { customerRef: draft.customer.partnerId } : {}),
    autoSelect: false,
    stock: availableQty,
    giftQty: Object.fromEntries(draft.promotionSelections.flatMap((x) => (x.kind === 'giftQty' ? [[x.giftKey, x.qty]] : []))),
  })

  // Mã không dùng được lúc lưu (voucher đổi điểm đã dùng / hết hạn / của khách khác; mã CTKM hết lượt vì quầy khác vừa
  // dùng lượt cuối…) → chặn đơn, nói rõ lý do. Máy đã kiểm lúc áp mã, nhưng chỉ lúc lưu mới chắc (giới hạn lượt).
  for (const code of couponCodes) {
    const reason = promo.couponErrors[code]
    if (reason && !offline) return error('VALIDATION_ERROR', 422, { field: 'promotionSelections', code }, `${code}: ${reason}`)
  }
  // NT-BH-031: như module pos — mã lạ → 400 POS_SALE_SOURCE; không gửi = Gần shop; máy cũ gửi tên thì nhận theo tên.
  const source = findSaleSource(draft.saleSource)
  if (!source) return error('VALIDATION_ERROR', 400, { reason: 'POS_SALE_SOURCE', field: 'saleSource', saleSource: draft.saleSource, cause: 'unknown' }, `Không có kênh bán "${draft.saleSource}" trong danh mục Kênh bán hàng`)
  const saleSource = source.code

  const lines: OrderLine[] = []
  for (const p of sale) {
    const promoDiscount = p.draft.manualDiscount ? 0 : (promo.lineDiscounts[p.draft.lineId] ?? 0)
    const discount = p.draft.manualDiscount ?? (promoDiscount > 0 ? { kind: 'amount' as const, value: promoDiscount } : undefined)
    const a = lineAmounts({ unitPrice: p.unitPrice, qty: p.draft.unitQty, manualDiscount: discount, taxRate: p.taxRate })
    const promotions = promoDiscount > 0 ? (promo.linePromotions[p.draft.lineId] ?? []) : []
    lines.push({ ...p.draft, unitName: p.unitName, name: p.name, unitRatio: p.unitRatio, unitPrice: p.unitPrice, taxRate: p.taxRate, amount: a.net, taxAmount: a.tax, promoDiscount, promotions })
  }
  // Dòng quà: phải đúng suất được hưởng (khoá suất, mã, không quá số lượng).
  let giftMismatch = false
  for (const g of giftDrafts) {
    const entitled = promo.gifts.find((x) => x.key === g.giftKey && x.sku === g.sku)
    const product = db.productsBySku.get(g.sku)
    if (!entitled || !product || g.unitQty > entitled.qty) {
      giftMismatch = true
      continue
    }
    lines.push({ ...g, name: product.name, unitRatio: entitled.unitRatio, unitPrice: 0, taxRate: product.taxRate ?? 0, amount: 0, taxAmount: 0, promoDiscount: 0, promotions: [], promotionId: entitled.promoId })
  }
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quà ngoài CTKM — dòng 0đ, ĐVT bán của mã, kho quà (đóng góp).
  for (const g of manualGiftDrafts) {
    const product = db.productsBySku.get(g.sku)
    if (!product) return error('VALIDATION_ERROR', 422, { sku: g.sku }, `Không có mã ${g.sku}`)
    const unit = findSaleUnit(productUnits(product), g.unitName)
    lines.push({ ...g, name: product.name, unitRatio: unit?.ratio ?? 1, unitPrice: 0, clientUnitPrice: 0, taxRate: product.taxRate ?? 0, amount: 0, taxAmount: 0, promoDiscount: 0, promotions: [] })
  }
  // Quà đổi điểm: giá 0, ĐVT gốc; đủ điểm / đúng quà kiểm ở settleLoyalty.
  for (const g of rewardDrafts) {
    const product = db.productsBySku.get(g.sku)
    if (!product) return error('VALIDATION_ERROR', 422, { sku: g.sku }, `Không có mã ${g.sku}`)
    lines.push({ ...g, name: product.name, unitRatio: 1, unitPrice: 0, taxRate: product.taxRate ?? 0, amount: 0, taxAmount: 0, promoDiscount: 0, promotions: [] })
  }
  // Ô Gửi lên thuế / item_id của mặt hàng chụp vào từng dòng lúc bán: bill Z, hoá đơn, hoàn hàng đọc từ đây.
  for (const l of lines) {
    const product = db.productsBySku.get(l.sku)
    l.sendTax = sendsTax(product)
    if (product?.itemId) l.itemId = product.itemId
  }
  // Quà phải là mã không gửi thuế (tgs_pos TGS_POS_Gift_Tax_Guard): chế độ chặn thì từ chối, cảnh báo thì vẫn nhận
  // và ghi vào đơn. Đơn offline luôn nhận (khách đã cầm hàng).
  const giftTaxWarnings = giftTaxOffenders(lines)
  if (giftTaxWarnings.length && db.giftTaxMode === 'block' && !offline) return error('GIFT_TAX_SKU', 422, giftTaxWarnings, giftTaxMessage(giftTaxWarnings, true))
  // Đơn offline vẫn nhận mã chưa khai thuế (tính 0%) để không mất đơn; kế toán xử lý sau.
  if (untaxed.length && !offline) return error('TAX_NOT_DECLARED', 422, untaxed.map((sku) => ({ sku })))
  const subtotal = lines.reduce((sum, l) => sum + l.amount, 0)
  const taxTotal = lines.reduce((sum, l) => sum + l.taxAmount, 0)
  // Voucher TGS / hãng giả (kế toán NT-BH-026): TGS trừ vào tổng (API giả không chia lại thuế từng dòng), hãng là dòng thanh toán.
  const draftVouchers = (draft as { vouchers?: string[] }).vouchers ?? []
  const voucherPhone = 'phone' in draft.customer ? draft.customer.phone : 'partnerId' in draft.customer ? (db.customers.find((c) => c.id === (draft.customer as { partnerId: string }).partnerId)?.phone ?? '') : ''
  let voucherUses: VoucherUse[] = []
  let total = subtotal + taxTotal
  if (draftVouchers.length && !offline) {
    if (!voucherPhone) return error('VALIDATION_ERROR', 422, { field: 'customer' }, 'Đơn dùng voucher phải chọn khách (voucher gắn SĐT khách)')
    const taken = takeVouchers(draftVouchers, voucherPhone, lines.map((l) => l.sku), total)
    if (typeof taken === 'string') return error('VALIDATION_ERROR', 422, { field: 'vouchers' }, taken)
    const pseudo = { lines: lines.map((l) => ({ lineId: l.lineId, productId: '', sku: l.sku, name: l.name, unitName: l.unitName, unitRatio: l.unitRatio, unitPrice: l.amount + l.taxAmount, qty: 1, taxRate: l.taxRate, sendTax: true, promoDiscount: 0 })), totals: { subtotal, tax: taxTotal, total, untaxedSkus: [] }, promoDiscount: 0 }
    const applied = applyShopVouchers(pseudo, taken)
    const firstError = Object.values(applied.errors)[0]
    if (firstError) return error('VALIDATION_ERROR', 422, { field: 'vouchers' }, firstError)
    voucherUses = applied.uses
    total = applied.priced.totals.total
  }
  const voucherPaid = voucherUses.filter((u) => u.issuer === 'brand').reduce((t, u) => t + u.amount, 0)

  // Đơn offline: khách đã trả tiền và cầm hàng, nên luôn nhận và gắn cờ (docs 06 §3, Q19).
  const promoMismatch = priceChanges.length > 0 || giftMismatch || total !== draft.clientTotal
  if (promoMismatch && !offline) return error('PRICE_CHANGED', 409, giftMismatch && !priceChanges.length ? [{ promotions: true }] : priceChanges)
  if (total < MIN_TOTAL && !offline) return error('BELOW_MIN_TOTAL', 422, { minTotal: MIN_TOTAL })

  const qtyBySku = new Map<string, number>()
  // Tồn theo đơn vị nhỏ nhất: 2 Lốc_4 = 8 hộp.
  for (const l of lines) qtyBySku.set(l.sku, (qtyBySku.get(l.sku) ?? 0) + l.unitQty * l.unitRatio)
  const shortages = [...qtyBySku]
    .map(([sku, qty]) => ({ sku, qty, available: isActive('out_of_stock') ? 0 : availableQty(sku) }))
    .filter((s) => s.qty > s.available)
  if (shortages.length && !offline) {
    return error('OUT_OF_STOCK', 409, shortages.map(({ sku, available }) => ({ sku, available })))
  }

  const p = draft.payment
  let payment: Order['payment'] = p
  if (p.mode === 'cash') {
    if (p.cashGiven < total - voucherPaid) return error('CASH_INSUFFICIENT', 422, { total, cashGiven: p.cashGiven })
    payment = { ...p, change: p.cashGiven - (total - voucherPaid) }
  } else if (p.mode === 'split') {
    // Một phần QR được (chờ ngân hàng báo, như POS cũ); ghi thu sau không nằm trong chia tiền. Đối trừ chỉ khi đổi hàng.
    const usable = PAYMENT_METHODS.filter((m) => m.kind !== 'credit' && (m.kind !== 'offset' || opts.offset !== undefined))
    const invalid = validateSplitParts(p.parts, usable, total - voucherPaid)
    if (invalid) return error('VALIDATION_ERROR', 422, { field: 'payment.parts' }, invalid)
  }
  if (opts.offset !== undefined) {
    const off = p.mode === 'split' ? p.parts.filter((x) => x.method === 'doi_tru').reduce((t, x) => t + x.amount, 0) : 0
    if (off !== opts.offset) return error('VALIDATION_ERROR', 422, { field: 'payment.parts', expected: opts.offset, got: off }, `Phần đối trừ phải đúng tiền hàng trả lại ${opts.offset}`)
  }

  const customer = resolveCustomer(draft.customer)
  if (typeof customer === 'string') return error('VALIDATION_ERROR', 422, { field: 'customer' }, customer)

  // Điểm thành viên: chỉ khách đã có hồ sơ. Đổi điểm sai (không đủ điểm, quà không còn) → chặn đơn; tích điểm tự tính.
  const loyaltyCustomer = customer && 'partnerId' in draft.customer ? customer : undefined
  if (!loyaltyCustomer && (draft.loyalty?.redeem.length || rewardDrafts.length)) {
    return error('VALIDATION_ERROR', 422, { field: 'loyalty' }, 'Đổi điểm cần chọn khách có hồ sơ điểm')
  }
  let loyalty: Order['loyalty']
  let loyaltyAppend: LedgerEntry[] = []
  if (loyaltyCustomer) {
    const settled = settleLoyalty({
      customerId: loyaltyCustomer.id,
      entries: db.loyalty.get(loyaltyCustomer.id) ?? [],
      orderTotal: total,
      items: lines.filter((l) => !l.isGift).map((l) => ({ sku: l.sku, qty: l.unitQty * l.unitRatio })),
      redeem: draft.loyalty?.redeem ?? [],
      rewardGiftQty: new Map(rewardDrafts.map((g) => [g.giftKey!, g.unitQty])),
      orderRef: { id: draft.id, code: draft.reservedCode ?? '' },
    })
    if ('error' in settled) return error('VALIDATION_ERROR', 422, { field: 'loyalty' }, settled.error)
    loyaltyAppend = settled.append
    loyalty = settled.loyalty
  }
  // Chốt điểm xong mới lấy số phiếu: đổi điểm lỗi thì không tiêu mất số.
  const [code, nextReservedCodes] = takeSaleCode(deviceId, draft.reservedCode)
  if (loyaltyCustomer && loyaltyAppend.length) {
    const withCode = loyaltyAppend.map((e) => (e.ref ? { ...e, ref: { ...e.ref, code } } : e))
    db.loyalty.set(loyaltyCustomer.id, [...(db.loyalty.get(loyaltyCustomer.id) ?? []), ...withCode])
  }
  // Voucher phát khi đổi điểm vào kho voucher; voucher đã áp vào đơn này đánh dấu đã dùng (cùng transaction với đơn).
  for (const v of loyalty?.vouchers ?? []) {
    db.vouchers.set(v.code, { ...v, name: `Voucher ${v.discountValue.toLocaleString('vi-VN')}đ`, customerId: loyaltyCustomer?.id ?? null, discountType: v.discountType === 'percent' ? 'percent' : 'fixed', status: 'active' })
  }
  const usedVouchers = promo.applied.filter((a) => a.calculated_result.loyalty_voucher).map((a) => String(a.calculated_result.voucher_code))
  for (const c of usedVouchers) {
    const v = db.vouchers.get(c)
    if (v) db.vouchers.set(c, { ...v, status: 'used', usedOrderCode: code })
  }
  // Bill Z theo ô Gửi lên thuế, cùng luật với POS cũ và bán dự phòng (core/zBill.ts).
  const { main: mainLines, z: zLines } = splitZBill(lines)
  const policies = currentPromotions()
  const promotions = orderPromotions(promo.applied, lines, couponCodes, policies)
  // Tham chiếu chính sách (PHASE-031): bản server dùng khi tính lại; so với bản máy gửi → cảnh báo, không chặn.
  const policyRefs = promotions.map((x) => ({ key: x.policyKey!, version: x.policyVersion!, ...(x.contentHash ? { hash: x.contentHash } : {}) }))
  const policyFindings = checkPolicyRefs(draft.policyRefs, policyRefs)
  for (const l of lines) {
    const ref = linePolicyRef(l, promotions)
    if (ref) l.policyRef = ref
  }
  // NT-BH-088: trừ phần còn lại của hạn mức số lượng (không xuống dưới 0).
  for (const u of limitUse) {
    const lim = db.promoLimits.find((x) => x.policyKey === u.policyKey)
    const slot = lim?.[u.kind]
    if (slot && slot.remaining !== null) slot.remaining = Math.max(0, slot.remaining - u.qty)
  }
  // Lượt dùng mã CTKM ghi cùng lúc với đơn (POS cũ: record_voucher_usage sau khi lưu phiếu).
  recordPromotionUsage(promotions.filter((x) => x.viaCoupon).map((x) => x.promotionId), customer?.id)
  const qrPart = qrPartOf(payment)
  const qrAmount = qrPart < 0 ? total - voucherPaid : qrPart
  markUsed(voucherUses, code)
  const issuedVouchers = issuedFor(draft.id, voucherPhone)
  const order: Order = {
    id: draft.id,
    code,
    status: qrAmount > 0 ? 'awaiting_payment' : 'completed',
    businessDate: draft.businessDate,
    createdAt: new Date().toISOString(),
    // NT-BH-034: MST / email / địa chỉ / tên công ty thu ngân sửa ở ô khách — lưu trên đơn như module pos kế toán.
    customer: { id: customer?.id ?? '', name: customer?.name ?? 'Khách lẻ', phone: customer?.phone ?? '', ...(customer ? customerInvoiceInfo(draft.customer as { taxCode?: string }) : {}) },
    lines: mainLines,
    ...(zLines.length ? { zBill: { code: zBillCode(code), lines: zLines } } : {}),
    subtotal,
    taxTotal,
    total,
    payment,
    flags: { oversold: shortages.length > 0, promoMismatch },
    saleSource,
    saleSourceName: source.name,
    branch: currentBranch(),
    promotions,
    ...(policyRefs.length ? { policyRefs } : {}),
    ...(policyFindings.length ? { policyFindings } : {}),
    ...(giftTaxWarnings.length ? { giftTaxWarnings } : {}),
    ...(loyalty ? { loyalty } : {}),
    ...(usedVouchers.length ? { usedVouchers } : {}),
    ...(voucherUses.length ? { voucherUses } : {}),
    ...(issuedVouchers.length ? { issuedVouchers } : {}),
    mirror: { status: 'pending' },
    ...(qrAmount > 0 ? { qr: { amount: qrAmount, status: 'waiting' as const, expiresAt: '' } } : {}),
  }

  // Bên giữ tồn trừ tồn (D11). Đơn có phần QR chỉ giữ chỗ, hết 5 phút chưa trả thì nhả (đơn vẫn chờ, src/mocks/qr.ts).
  if (order.qr) holdQr(order, [...qtyBySku])
  else for (const [sku, qty] of qtyBySku) db.stock.set(sku, (db.stock.get(sku) ?? 0) - qty)

  db.orders.set(order.id, order)
  if (customer) {
    customer.orderCount += 1
    customer.lastOrderAt = order.createdAt
  }
  return { status: 201, body: { ok: true, data: resultOf(order, nextReservedCodes) } }
}

/**
 * Khách trên đơn: khách lẻ → null; theo id → khách đã có; theo SĐT + tên → khách có SĐT đó, chưa có thì tạo
 * (tạo nhanh tại quầy, docs 06 §3). Trả chuỗi = lý do không nhận.
 */
/** Khách để xét khuyến mãi theo khách (sinh nhật, hạng): chỉ khách đã có hồ sơ (Q17: kế toán giữ). */
function promotionCustomer(c: OrderDraft['customer']) {
  if (!('partnerId' in c)) return undefined
  const found = db.customers.find((x) => x.id === c.partnerId)
  return found ? { id: promoId(found.id), birthday: found.birthday ?? null, memberLevel: found.memberLevel ?? null } : undefined
}

function resolveCustomer(c: OrderDraft['customer']): Customer | null | string {
  if ('retail' in c) return null
  if ('partnerId' in c) return db.customers.find((x) => x.id === c.partnerId) ?? `Không có khách ${c.partnerId}`
  if (!isFullPhone(normalizePhone(c.phone))) return 'SĐT khách phải có 10 số, bắt đầu bằng 0'
  if (!c.name.trim()) return 'Thiếu tên khách'
  return findByPhone(c.phone) ?? createCustomer({ name: c.name, phone: c.phone })
}

/** Bản chụp chương trình đã áp: tiền giảm cộng từ dòng (đúng số đã trừ), số quà cộng từ dòng quà. */
/** Dòng quà → chính sách sinh ra nó; dòng có giảm giá → chương trình giảm nhiều nhất trên dòng đó. */
function linePolicyRef(l: OrderLine, promotions: NonNullable<Order['promotions']>): OrderLine['policyRef'] {
  const byId = (id: number | undefined) => promotions.find((x) => x.promotionId === id)
  if (l.isGift && l.promotionId) {
    const p = byId(l.promotionId)
    return p ? { key: p.policyKey!, version: p.policyVersion!, line: 'gift' } : undefined
  }
  const top = [...l.promotions].sort((a, b) => b.amount - a.amount)[0]
  const p = top ? byId(top.promotionId) : undefined
  return p ? { key: p.policyKey!, version: p.policyVersion!, line: 'discount' } : undefined
}

function orderPromotions(applied: ReturnType<typeof computePromotions>['applied'], lines: OrderLine[], couponCodes: string[], policies: readonly PromotionPolicy[]): NonNullable<Order['promotions']> {
  return applied
    .filter((a) => !a.calculated_result.loyalty_voucher)
    .map((a) => {
      const discount = lines.flatMap((l) => l.promotions).filter((x) => x.promotionId === a.id).reduce((t, x) => t + x.amount, 0)
      const giftQty = lines.filter((l) => l.isGift && l.promotionId === a.id).reduce((t, l) => t + l.unitQty, 0)
      const couponCode = a.viaCoupon ? couponCodes.find((c) => c.trim().toUpperCase() === String(a.code ?? '').toUpperCase()) : undefined
      const ref = policyRefOf(policies.find((p) => p.id === a.id) ?? { id: a.id, code: String(a.code ?? '') })
      return {
        promotionId: a.id, code: String(a.code ?? ''), name: a.name, type: a.type, viaCoupon: !!a.viaCoupon, ...(couponCode ? { couponCode } : {}), discount, giftQty,
        policyKey: ref.key, policyVersion: ref.version, ...(ref.hash ? { contentHash: ref.hash } : {}),
      }
    })
    .filter((x) => x.discount > 0 || x.giftQty > 0)
}

function resultOf(order: Order, nextReservedCodes: string[]): CreateOrderResult {
  return { order, nextReservedCodes, einvoiceReview: { required: false, lines: [], warnings: [] } }
}
