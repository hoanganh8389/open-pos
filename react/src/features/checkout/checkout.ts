import { CORE_VERSION, checkOrderDraft, formatVnd, ruleMessage, type RuleDraft, type RuleItem, type Vnd } from '@tgs/pos-core'
import { ApiError, LOCAL_VOUCHER, LOCAL_VOUCHER_MESSAGE } from '@/api/client'
import type { OrderDraft, PaymentDraft, Product } from '@/api/types'
import { cleanInvoiceDraft, cleanReason, MANUAL_REASON_MAX, shipCollectAmount, tabTotals, type InvoiceTab } from '@/features/cart/cartLogic'
import { draftLines, isManualGiftKey, selectionsOf, type PricedLine, type PricedTab } from '@/features/promotions/pricing'
import { returnErrorMessage } from '@/features/returns/returnErrors'
import { promoQuotaMessage } from './promoQuota'
import { LIMIT_REASON, promoLimitErrorMessage } from '@/features/promotions/promoLimits'
import { voucherErrorMessage } from '@/features/voucher/shopVoucher'

// Luồng chốt đơn (docs 07 §4), phần không dính giao diện:
// kiểm trước khi gửi → dựng OrderDraft → gửi (src/api/orders.ts tự gửi lại cùng key) → phân loại kết quả.

export type CheckoutContext = {
  shiftId: string
  reservedCode?: string
  promotionsVersion: string
  minTotal: Vnd
  businessDate: string
  /** NT-BH-028: kho quà (KKM) của cửa hàng — bootstrap.warehouses.gift; null / không có = quà trừ kho bán. */
  giftWarehouse?: string | null
  /** NT-BH-031: kênh mặc định trên máy = bootstrap.saleSources[0].code — đơn chưa chọn kênh gửi kênh này (kế toán có thể xếp kênh khác lên đầu). */
  saleSource?: string
  /** [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111: công tắc tiền ship thu hộ (bootstrap.features.shipCollect) (đóng góp). */
  shipCollect?: boolean
  /** [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: công tắc kế toán phát hành hoá đơn (bootstrap.features.invoiceHold) — bật thì gửi kèm hoá đơn nháp (đóng góp). */
  invoiceHold?: boolean
}

export { localBusinessDate } from '@/core/businessDate'

// [2026-12-24 Võ Hoàng] G5 — shop nguồn `local` (WP ghi gốc đơn): trước G8 chỉ tiền mặt, không voucher / điểm, không đổi hàng (đóng góp)
/**
 * Lý do chưa cho thanh toán khi shop ở nguồn `local` (null = được). Chốt anh Hoàng 24/12: ý 3 chỉ tiền mặt (QR / chuyển khoản ở G8),
 * ý 8 voucher / điểm chặn kèm câu cho thu ngân; TGS không nợ (pos-khong-no-khong-du). Máy chủ WP kiểm lại đúng các luật này.
 */
// [2026-12-25 Võ Hoàng] G8 (chốt 25/12 ý 4): ghi nợ theo công tắc BH17 đã kéo về (`allowDebt` = bootstrap features.sellOnCredit; TGS tắt) (đóng góp)
// [2027-01-02 Võ Hoàng] G10: `voucher` = G10 bật (BOOT.localVoucher) — voucher / điểm được, WP gửi ngay đơn lên kế toán kiểm + trừ; đơn voucher
// không QR chờ tiền / ghi nợ / đổi hàng (cùng câu TGS_POS_Local_Voucher::MSG_PAYMENT / MSG_EXCHANGE); `qrMethods` = mã hình thức QR (đóng góp)
export function localPayBlock(tab: InvoiceTab, payment: PaymentDraft, vouchers: readonly string[] = [], allowDebt = false,
  g10: { voucher?: boolean; qrMethods?: readonly string[] } = { voucher: LOCAL_VOUCHER }): string | null {
  // [2026-12-25 Võ Hoàng] G8 (chốt 25/12 ý 3): đổi hàng đi WP (POST /pos/exchanges) — phần chênh không QR (exchangePayment), WP kiểm lại (đóng góp)
  if (usesVoucherOrPoints(tab, vouchers)) {
    if (!g10.voucher) return LOCAL_VOUCHER_MESSAGE
    if (tab.exchange) return LOCAL_VOUCHER_EXCHANGE
    const qr = new Set(g10.qrMethods ?? [])
    const parts = payment.mode === 'split' && 'parts' in payment ? ((payment as { parts?: { method: string; amount: number }[] }).parts ?? []) : []
    if (payment.mode === 'qr' || parts.some((p) => qr.has(p.method) && p.amount > 0) || ('debt' in payment ? (payment.debt ?? 0) : 0) > 0) return LOCAL_VOUCHER_PAYMENT
  }
  // [2026-12-25 Võ Hoàng] G8 (chốt 25/12 ý 2): QR / chuyển khoản / nhiều hình thức đi WP — WP tự xác nhận QR khi khớp sao kê (đóng góp)
  if (payment.mode !== 'cash' && payment.mode !== 'qr' && payment.mode !== 'split') return 'Cửa hàng đang bán độc lập (đơn ghi ở website): hình thức thu này chưa dùng được.'
  if (!allowDebt && ('debt' in payment ? (payment.debt ?? 0) : 0) > 0) return 'Cửa hàng đang bán độc lập: không ghi nợ — khách trả đủ tiền mặt.'
  if (shipCollectAmount(tab, false) > 0) return 'Cửa hàng đang bán độc lập: không thu tiền ship thu hộ — chọn "Shop trả ship".'
  return null
}

/** Đơn có voucher / đổi điểm / voucher đổi điểm (mã giảm giá của chương trình điểm). */
export function usesVoucherOrPoints(tab: InvoiceTab, vouchers: readonly string[] = []): boolean {
  return vouchers.length > 0 || !!tab.loyaltyRedeem?.length || !!tab.promo?.vouchers?.some((v) => tab.promo?.coupons.includes(v.code))
}
export const LOCAL_VOUCHER_PAYMENT = 'Đơn dùng voucher / điểm ở chế độ bán độc lập: thu tiền mặt, chuyển khoản hoặc thẻ (không QR chờ tiền, không ghi nợ).'
export const LOCAL_VOUCHER_EXCHANGE = 'Đổi hàng ở chế độ bán độc lập chưa dùng voucher / điểm — bỏ voucher / điểm khỏi đơn đổi.'
/** G10: lỗi luật WP mà phần tiền do kế toán tính (voucher / điểm) — bỏ qua như TGS_POS_Local_Voucher::relax (quà `lp:` đổi điểm cũng vậy). */
const KETOAN_PRICED = new Set(['TOTAL_MISMATCH', 'CASH_INSUFFICIENT', 'PAYMENT_MISMATCH', 'VOUCHER_NOT_AVAILABLE'])

// [2026-12-24 Võ Hoàng] G5 — kiểm trước bằng CÙNG luật máy chủ WP (pos-core orderRules == TGS_POS_Order_Rules, giỏ mẫu TS == PHP) (đóng góp)
/** Product của danh mục máy bán → RuleItem (cùng cách TGS_POS_Local_Orders::rule_item). */
export function ruleItemOf(p: Product): RuleItem {
  const units = (p.units ?? []).map((u) => ({ unit: u.unit, ratio: u.ratio, price: u.price }))
  if (!units.length && p.unitName) units.push({ unit: p.unitName, ratio: 1, price: p.price > 0 ? p.price : null })
  return { sku: p.sku, taxRate: p.taxRate, sellable: true, units }
}

/**
 * Shop nguồn `local`: chạy luật kiểm đơn của máy chủ WP ngay trên máy trước khi gửi, để thu ngân thấy lỗi (cùng câu báo RULE_MESSAGES)
 * mà không tốn một vòng mạng. Danh mục trên máy thiếu mã nào thì KHÔNG đoán (trả null, máy chủ tự kiểm). Máy chủ vẫn kiểm lại tất cả.
 * `allowManual` = bootstrap.manualPromo (WP tính theo vai trò, chốt 24/12 ý 3); `cashMethods` = mã hình thức tiền mặt của bootstrap.
 */
export function localRuleBlock(
  draft: OrderDraft,
  items: readonly Product[] | undefined,
  opts: { allowManual: boolean; cashMethods: readonly string[]; payMethods?: readonly string[]; qrMethods?: readonly string[]; minTotal: Vnd; allowDebt?: boolean; debtorReady?: boolean; ketoanPriced?: boolean },
): string | null {
  if (!items) return null
  const bySku = new Map(items.map((p) => [p.sku, p]))
  const catalog: Record<string, RuleItem> = {}
  for (const l of draft.lines) {
    const p = bySku.get(l.sku)
    if (!p) return null
    catalog[l.sku] = ruleItemOf(p)
  }
  // Phần OrderDraft luật đọc — cùng TGS_POS_Local_Orders::rule_draft.
  const src = draft as unknown as Record<string, unknown>
  const ruleDraft = { lines: draft.lines, payment: draft.payment, clientTotal: draft.clientTotal } as Record<string, unknown>
  for (const k of ['reservedCode', 'shipCollect', 'loyalty', 'giftEntitlements']) if (src[k] !== undefined && src[k] !== null) ruleDraft[k] = src[k]
  if (opts.debtorReady) ruleDraft.debtorReady = true // G8: khách đủ tên + SĐT để ghi nợ
  const res = checkOrderDraft(ruleDraft as unknown as RuleDraft, { catalog, allowManual: opts.allowManual, cashMethods: opts.cashMethods, payMethods: opts.payMethods ?? [], qrMethods: opts.qrMethods ?? [], minTotal: opts.minTotal, allowDebt: opts.allowDebt === true })
  // G10: đơn voucher / điểm — tổng / tiền khách trả / quà đổi điểm do kế toán tính lúc nhận đơn (WP cũng bỏ qua các lỗi này).
  const lpGift = new Set(draft.lines.filter((l) => (l as { giftKey?: string }).giftKey?.startsWith('lp:')).map((l) => l.lineId))
  const issues = opts.ketoanPriced ? res.issues.filter((i) => !KETOAN_PRICED.has(i.code) && !(i.code === 'GIFT_WITHOUT_POLICY' && lpGift.has(i.lineId ?? ''))) : res.issues
  const first = issues[0]
  return res.ok || !first ? null : ruleMessage(first.code, first.sku ?? '')
}

/** Lý do chưa cho thanh toán (null = được). Server vẫn kiểm lại; đây chỉ để báo sớm, đỡ một vòng mạng. */
/** `priced`: hoá đơn sau khuyến mãi (features/promotions); không có = tính như không có khuyến mãi. */
export function precheck(tab: InvoiceTab, ctx: Pick<CheckoutContext, 'minTotal'>, priced?: PricedTab): string | null {
  if (tab.lines.length === 0) return 'Giỏ hàng trống.'
  const totals = priced?.totals ?? tabTotals(tab)
  if (totals.untaxedSkus.length > 0) return `Mã ${totals.untaxedSkus.join(', ')} chưa khai thuế, chưa bán được.`
  // NT-BH-022 (17/11/2026): ĐVT chưa có giá ở cửa hàng thì không bán (trừ hàng Nội bộ / mã không gửi thuế).
  const noPrice = tab.lines.filter((l) => l.unitPrice <= 0 && l.product.variant !== 'internal' && l.product.sendTax !== false)
  if (noPrice.length > 0) return `${noPrice.map((l) => `${l.product.name} (${l.unit})`).join(', ')} chưa có giá ở cửa hàng — báo kế toán khai giá.`
  if (totals.total < ctx.minTotal) return `Tổng đơn phải từ ${formatVnd(ctx.minTotal)}đ.`
  // [2026-12-12 Võ Hoàng] NT-BH-121: quà Z luôn đi kèm hàng khách mua ở bill chính (máy chủ chặn POS_BILLZ_NEED_MAIN) — báo sớm (đóng góp)
  if (onlyZGifts(priced)) return 'Thêm hàng khách mua trước khi tặng quà Z.'
  return missingReason(tab, priced)
}

/** NT-BH-121: đơn có quà Z mà không có dòng hàng mua nào (đơn chỉ toàn quà / hàng 0đ). */
export function onlyZGifts(priced?: PricedTab): boolean {
  const lines = (priced?.lines ?? []).filter((l) => l.qty > 0)
  return lines.some((l) => l.zBill) && !lines.some((l) => !l.gift && l.unitPrice > 0)
}

// [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C5 / C6) — lý do bắt buộc (đóng góp): dòng giảm tay, quà ngoài CTKM, quà chương trình thu ngân hạ dưới mức.
/** Quà chương trình thu ngân tự hạ dưới mức được hưởng (không tính quà đổi điểm / quà tay / phần tồn quà tự cắt). */
export function isLoweredGift(l: PricedLine): boolean {
  const g = l.gift
  if (!g || g.key.startsWith('lp:') || isManualGiftKey(g.key) || g.sourceLineId) return false
  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): quà bị hạ vì hết hạn mức chương trình — máy tự ghi lý do, thu ngân không phải nhập (đóng góp).
  if (g.limitCut) return false
  return g.manual !== undefined && g.manual < g.entitled && l.qty < g.entitled
}

/** Câu báo khi còn dòng thiếu lý do (null = đủ). Máy chủ cũng kiểm (thiếu → lỗi kiểm dữ liệu khi online). */
export function missingReason(tab: InvoiceTab, priced?: PricedTab): string | null {
  const noDiscReason = tab.lines.filter((l) => l.manualDiscount && !cleanReason(l.manualReason))
  if (noDiscReason.length) return `Dòng giảm tay chưa có lý do: ${noDiscReason.map((l) => l.product.name).join(', ')}. Bỏ giảm hoặc nhập lại kèm lý do.`
  const noGiftReason = (tab.manualGifts ?? []).filter((g) => !cleanReason(g.reason))
  if (noGiftReason.length) return `Quà ngoài CTKM chưa có lý do: ${noGiftReason.map((g) => g.product.name).join(', ')}.`
  const lowered = (priced?.lines ?? []).filter((l) => isLoweredGift(l) && !cleanReason(tab.giftReason?.[l.gift!.key]))
  if (lowered.length) return `Đã hạ quà chương trình mà chưa nhập lý do: ${lowered.map((l) => `${l.name} (${l.qty}/${l.gift!.entitled})`).join(', ')}. Sửa lại số quà để nhập lý do.`
  return null
}

/** Lý do tặng thiếu của một dòng quà: thu ngân gõ, hoặc máy tự ghi khi tồn quà / kho quà chung không đủ. */
function shortfallReason(l: PricedLine, reasons: Readonly<Record<string, string>> | undefined): string | undefined {
  const typed = cleanReason(reasons?.[l.gift!.key])
  if (typed) return typed
  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): chương trình hết hạn mức số lượng quà (đóng góp).
  if (l.gift!.limitCut) return LIMIT_REASON
  if (l.gift!.cut === 'stock') return 'Tồn quà không đủ'
  if (l.gift!.cut === 'pool') return 'Kho quà chung không đủ'
  return undefined
}

/** NT-BH-034: MST / email / địa chỉ / tên công ty thu ngân sửa ở ô khách — gửi kèm đơn (chỉ ô có chữ; máy chủ cũ bỏ qua trường lạ). */
export function customerInvoiceInfo(c: { taxCode?: string; email?: string; address?: string; companyName?: string }) {
  const out: { taxCode?: string; email?: string; address?: string; companyName?: string } = {}
  for (const k of ['taxCode', 'email', 'address', 'companyName'] as const) {
    const v = c[k]?.trim()
    if (v) out[k] = v
  }
  return out
}

// [2026-12-04 Võ Hoàng] NT-BH-085 K7 (đóng góp): quà chương trình cho và số thực tặng — kế toán (BH18 thẻ Kiểm soát) báo đơn tặng thiếu.
// Chỉ mô tả: không đổi dòng, tiền, khuyến mại; máy chủ cũ không biết trường này thì bỏ qua.
/**
 * Quà theo chương trình của đơn: mỗi chương trình × mã quà một dòng — `entitled` (máy tính theo chương trình), `given` (thực tặng, hạ về 0 vẫn
 * có). Bỏ quà đổi điểm. [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C6, đóng góp): `given < entitled` thì kèm `reason` — lý do thu ngân gõ khi hạ quà
 * (`reasons` = tab.giftReason theo khoá suất quà), hoặc câu máy tự ghi khi tồn quà không đủ.
 */
export type GiftEntitlement = { policyKey: string; sku: string; entitled: number; given: number; reason?: string }
export function giftEntitlementsOf(priced?: PricedTab, reasons?: Readonly<Record<string, string>>): GiftEntitlement[] {
  const m = new Map<string, GiftEntitlement & { why: string[] }>()
  for (const l of priced?.lines ?? []) {
    const key = l.policyRef?.key
    if (!l.gift || !key || l.gift.key.startsWith('lp:') || isManualGiftKey(l.gift.key)) continue
    const id = `${key}|${l.sku}`
    const e = m.get(id) ?? { policyKey: key, sku: l.sku, entitled: 0, given: 0, why: [] }
    e.entitled += l.gift.entitled
    e.given += l.qty
    const why = l.qty < l.gift.entitled ? shortfallReason(l, reasons) : undefined
    if (why && !e.why.includes(why)) e.why.push(why)
    m.set(id, e)
  }
  return [...m.values()].map(({ why, ...e }) => {
    const reason = e.given < e.entitled ? why.join('; ').slice(0, MANUAL_REASON_MAX) : ''
    return reason ? { ...e, reason } : e
  })
}

/** `vouchers`: mã voucher TGS / hãng đã áp (NT-BH-026) — máy chủ kiểm và tính lại; `priced` đã gồm chiết khấu voucher TGS. */
export function buildDraft(tab: InvoiceTab, ctx: CheckoutContext, payment: PaymentDraft, priced?: PricedTab, vouchers: readonly string[] = []): OrderDraft {
  const ship = shipCollectAmount(tab, ctx.shipCollect === true)
  return {
    id: tab.id,
    ...(ctx.reservedCode ? { reservedCode: ctx.reservedCode } : {}),
    businessDate: ctx.businessDate,
    shiftId: ctx.shiftId,
    // Không còn chọn lý do xuất (tài khoản ngầm định); vẫn gửi XBA vì khuôn đơn của module pos còn đòi trường này.
    exportReasonCode: 'XBA',
    ...((tab.saleSource ?? ctx.saleSource) ? { saleSource: tab.saleSource ?? ctx.saleSource } : {}),
    // [2026-12-10 Võ Hoàng] NT-BH-109: hoá đơn ra từ đơn online chờ — máy chủ đóng đơn chờ cùng giao dịch ghi đơn.
    ...(tab.onlineOrderId ? { onlineOrderId: tab.onlineOrderId } : {}),
    customer: tab.customer?.id
      ? { partnerId: tab.customer.id, ...customerInvoiceInfo(tab.customer) }
      : tab.customer
        ? { phone: tab.customer.phone, name: tab.customer.name, ...customerInvoiceInfo(tab.customer) }
        : { retail: true },
    lines: priced
      ? draftLines(priced, ctx.giftWarehouse)
      : tab.lines.map((l) => ({
      lineId: l.lineId,
      productId: l.product.id,
      sku: l.product.sku,
      unitName: l.unit,
      unitQty: l.qty,
      clientUnitPrice: l.unitPrice,
      ...(l.manualDiscount ? { manualDiscount: l.manualDiscount, ...(l.manualReason ? { manualReason: l.manualReason } : {}) } : {}),
    })),
    promotionSelections: priced ? selectionsOf(tab) : [],
    ...(priced?.policyRefs?.length ? { policyRefs: priced.policyRefs } : {}),
    ...(giftEntitlementsOf(priced, tab.giftReason).length ? { giftEntitlements: giftEntitlementsOf(priced, tab.giftReason) } : {}),
    ...(tab.loyaltyRedeem?.length && tab.customer?.id ? { loyalty: { redeem: tab.loyaltyRedeem } } : {}),
    payment,
    ...(tab.note ? { note: tab.note } : {}),
    // NT-BH-111: khách trả ship → gửi kèm (không vào clientTotal); shop trả ship / đổi hàng / công tắc tắt → không gửi.
    ...(ship > 0 ? { shipCollect: { amount: ship } } : {}),
    // NT-BH-118: thông tin hoá đơn nháp khách muốn nhận — kế toán chốt + phát hành ở BH27; công tắc tắt thì không gửi.
    ...(ctx.invoiceHold && cleanInvoiceDraft(tab.einvoiceDraft) ? { einvoiceDraft: cleanInvoiceDraft(tab.einvoiceDraft) } : {}),
    clientTotal: (priced?.totals ?? tabTotals(tab)).total,
    coreVersion: CORE_VERSION,
    promotionsVersion: ctx.promotionsVersion,
    ...(vouchers.length ? { vouchers: [...vouchers] } : {}),
    // [2026-12-01 01:00 PM Võ Hoàng] NT-BH-077 (L3): khuyến mại lấy từ kết quả lưu lúc mất mạng / không tính được — ghi vào đơn (đóng băng).
    ...(priced?.offlinePromo && priced.offlinePromo.source !== 'core' ? { offlinePromo: priced.offlinePromo } : {}),
  } as OrderDraft
}

/** Mệnh giá gợi ý cho ô "khách đưa": đúng số tiền rồi làm tròn lên các mốc tiền mặt hay gặp. */
export function quickCashAmounts(total: Vnd): Vnd[] {
  const steps = [10_000, 50_000, 100_000, 200_000, 500_000]
  const amounts = [total, ...steps.map((s) => Math.ceil(total / s) * s)]
  return [...new Set(amounts)].filter((v) => v >= total).slice(0, 5)
}

/**
 * - rejected: server đã trả lời rõ là không nhận (hết tồn, sai giá…) → mở khoá giỏ để sửa, lần sau là key mới.
 * - uncertain: hết số lần tự gửi lại mà vẫn lỗi mạng / server → KHÔNG biết đơn đã tạo chưa; giữ nguyên key và
 *   đơn đã gửi, chỉ cho "Gửi lại" (server trả đơn cũ nếu đã tạo, không tạo trùng).
 */
export type CheckoutFailure = { kind: 'rejected' | 'uncertain'; code: string; message: string }

export function classifyFailure(err: unknown, nameOf: (sku: string) => string = (s) => s): CheckoutFailure {
  if (!(err instanceof ApiError)) return { kind: 'uncertain', code: 'UNKNOWN', message: 'Lỗi không xác định khi gửi đơn.' }
  if (err.retryable || err.code === 'BAD_RESPONSE' || err.code === 'BRANCH_CHANGED') {
    const message = err.requestId ? `${err.message} (Mã yêu cầu: ${err.requestId})` : err.message
    return { kind: 'uncertain', code: err.code, message }
  }
  let message = err.message
  if (err.code === 'OUT_OF_STOCK' && Array.isArray(err.details)) {
    const parts = (err.details as { sku: string; available: number }[]).map((d) => `${nameOf(d.sku)} còn ${Math.max(d.available, 0)}`)
    message = `${err.message} ${parts.join('; ')}.`
  }
  // Kế toán chặn bán mã chưa có giá ở cửa hàng (NT-BH-022, POS_NO_PRICE): nêu tên hàng + ĐVT.
  if (err.code === 'NO_PRICE' && Array.isArray(err.details) && err.details.length) {
    const parts = (err.details as { sku: string; unit: string }[]).map((d) => `${nameOf(d.sku)} (${d.unit})`)
    message = `Chưa có giá ở cửa hàng: ${parts.join('; ')}. Báo kế toán khai giá rồi bán lại.`
  }
  // Kế toán chặn bán quá tồn (NT-BH-021, POS_STOCK_SHORT): ghép tên hàng thay mã, kèm số cần / tồn.
  if (err.code === 'STOCK_SHORT' && Array.isArray(err.details) && err.details.length) {
    const parts = (err.details as { sku: string; need: number; have: number }[]).map((d) => `${nameOf(d.sku)} cần ${d.need}, tồn ${Math.max(d.have, 0)}`)
    message = `Không đủ tồn: ${parts.join('; ')}. Giảm số lượng hoặc bỏ dòng rồi thanh toán lại.`
  }
  // Chương trình khuyến mại hết lượt ở cửa hàng (kế toán NT-BH-025, POS_PROMO_QUOTA): nêu chương trình, đã dùng / hạn mức.
  if (err.code === 'PROMO_QUOTA' && Array.isArray(err.details) && err.details.length) {
    message = promoQuotaMessage(err.details as { key: string; quota: number; used: number }[])
  }
  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5): cùng mã POS_PROMO_QUOTA, details { policyKey, kind, remaining } — hết hạn mức SL quà / hàng được giảm (đóng góp).
  message = promoLimitErrorMessage(err.code, err.details) ?? message
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (đóng góp): người không có trong danh sách được tặng quà / giảm ngoài CTKM (POS_MANUAL_DISCOUNT); thiếu lý do.
  message = manualPromoErrorMessage(err.code, err.details) ?? message
  // Voucher bị kế toán từ chối (NT-BH-026): không thuộc khách, đã dùng ở đơn …, hết hạn, chưa đủ đơn tối thiểu…
  message = voucherErrorMessage(err.code, message) ?? message
  // Đổi hàng bị kế toán chặn (NT-BH-024): đơn có MST, quà đổi điểm, chưa có kho hàng lỗi — câu dễ hiểu.
  message = returnErrorMessage(err.code, err.details, nameOf) ?? message
  // Câu cố định của máy không nêu mã: ghép tên hàng từ details [{ sku }] (API giả và module pos của kế toán cùng khuôn).
  if ((err.code === 'TAX_NOT_DECLARED' || err.code === 'NOT_SELLABLE') && Array.isArray(err.details) && err.details.length) {
    const names = (err.details as { sku?: unknown }[]).flatMap((d) => (typeof d.sku === 'string' ? [nameOf(d.sku)] : []))
    if (names.length) message = `${err.message} ${names.join('; ')}.`
  }
  return { kind: 'rejected', code: err.code, message }
}

// [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 — câu tiếng Việt cho lỗi giảm tay / quà tay của máy chủ (đóng góp).
export function manualPromoErrorMessage(code: string, details: unknown): string | null {
  if (code === 'MANUAL_DISCOUNT') {
    return 'Tài khoản này chưa được kế toán chọn tặng quà / giảm ngoài chương trình khuyến mại (BH18 thẻ Kiểm soát). Bỏ dòng giảm tay / quà ngoài CTKM rồi thanh toán lại, hoặc nhờ người được chọn.'
  }
  if (code === 'GIFT_WITHOUT_POLICY') return 'Có dòng quà không theo chương trình khuyến mại mà máy chủ không nhận. Bỏ dòng quà đó rồi thanh toán lại.'
  if (code === 'VALIDATION_ERROR' && details && typeof details === 'object') {
    const text = JSON.stringify(details)
    if (/manualReason/.test(text)) return 'Dòng giảm tay / quà ngoài CTKM thiếu lý do (1–200 ký tự). Nhập lại lý do rồi thanh toán.'
    if (/giftEntitlements/.test(text)) return 'Đã hạ quà chương trình mà thiếu lý do. Sửa lại số quà để nhập lý do rồi thanh toán.'
  }
  return null
}
