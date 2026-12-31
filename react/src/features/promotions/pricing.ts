import { applyLoyaltyVoucher, cartTotals, type CartTotals, type LoyaltyVoucher, type LinePolicyRef, type PolicyRef, type PromoCartLine, type PromoGift, type PromoOutcome, type Vnd } from '@tgs/pos-core'
import type { ManualDiscount, OrderLineDraft, Product, PromotionSelection } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { promoId } from './promoLookups'
import { sendsTax } from '@/features/catalog/productUnits'
import type { CoreRefs, LotPart, PricedCombo } from './corePromotions'

// Hoá đơn sau khuyến mãi: dòng bán (tiền giảm KM, phần quà "món rẻ nhất" tách ra) + dòng quà giá 0. Màn hình, kiểm
// trước khi thanh toán và dựng đơn gửi server đọc từ đây, để tổng máy thấy = tổng gửi = tổng server tính lại.

export type PricedLine = {
  lineId: string
  productId: string
  sku: string
  name: string
  unitName: string
  unitRatio: number
  unitPrice: Vnd
  /** Số lượng tính tiền (dòng bán đã trừ phần tặng "món rẻ nhất"). */
  qty: number
  taxRate: number | null
  /** Ô Gửi lên thuế của mặt hàng (false = không lên hoá đơn thuế; dòng 0đ sang bill Z). */
  sendTax: boolean
  manualDiscount?: ManualDiscount
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: lý do dòng giảm tay / quà tay (gõ tự do) — gửi `manualReason` (đóng góp). */
  manualReason?: string
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quà tay — giá niêm yết 1 ĐVT, gửi `clientUnitPrice` để kế toán xem (tiền quà vẫn 0) (đóng góp). */
  listPrice?: Vnd
  /** Tiền giảm do khuyến mãi (gồm thuế). */
  promoDiscount: Vnd
  /** [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): chương trình hết hạn mức SL hàng được giảm — số đơn vị gốc còn được giảm; chỉ có khi bị kẹp (đóng góp). */
  promoQty?: number
  /** Chương trình bán (Core, NT-BH-003) của dòng quà / dòng được giảm — module pos đòi căn cứ này. */
  policyRef?: LinePolicyRef
  /** NT-BH-064: lô được giảm + lô dự kiến cả dòng (Core) — máy chủ ghi lô lên phiếu bán. */
  lots?: { promoLots: LotPart[]; lotPlan: LotPart[] }
  /** [2026-12-25 Võ Hoàng] NT-BH-144: bộ combo giá cố định dòng góp hàng vào (Core) — gửi `combo`, bill in "Combo <tên> × n"; không đổi tiền (đóng góp). */
  combo?: PricedCombo[]
  /** Tiền giảm của voucher đổi điểm chia vào dòng (gồm thuế, máy nối kế toán — NT-BH-020). Không gửi lên: máy chủ tự chia theo mã voucher. */
  voucherDiscount?: Vnd
  /** promotionId = 0: quà đổi điểm (giftKey lp:…). */
  /** [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): limitCut = quà bị hạ vì chương trình hết hạn mức số lượng quà (đóng góp). */
  gift?: { key: string; promotionId: number; promoName: string; sourceLineId?: string; cut?: PromoGift['cut']; entitled: number; manual?: number; limitCut?: boolean }
  /** [2026-12-12 Võ Hoàng] NT-BH-121: quà của chương trình có mã tích Z → tách sang bill Z, không lên hoá đơn (gửi `zBill`) (đóng góp). */
  zBill?: boolean
}

/** policyRefs: bản chính sách máy đã dùng để tính (PHASE-031), gửi kèm đơn. */
/** offlinePromo (NT-BH-077): khuyến mại lấy từ kết quả lưu lúc mất mạng (`cache`) / không tính được (`none`) — ghi vào đơn. */
export type PricedTab = { lines: PricedLine[]; totals: CartTotals; promoDiscount: Vnd; policyRefs?: PolicyRef[]; offlinePromo?: { source: 'core' | 'cache' | 'none'; evaluatedAt?: string; policiesEtag?: string } }

/** Máy chủ (module pos) nhận lineId tối đa 64 ký tự. */
const LINE_ID_MAX = 64

/** FNV-1a 32 bit, base36 — băm ngắn, cố định cho cùng chuỗi. */
function shortHash(s: string): string {
  let h = 0x811c9dc5
  for (let i = 0; i < s.length; i++) {
    h ^= s.charCodeAt(i)
    h = Math.imul(h, 0x01000193) >>> 0
  }
  return h.toString(36)
}

/**
 * Mã dòng quà: hoá đơn + suất quà, cố định (gửi lại đơn cùng Idempotency-Key ra đúng nội dung cũ). Khoá suất quà của chương
 * trình Core (`core:<mã chương trình>:<mã hàng>`) dài theo mã chương trình — vượt 64 ký tự thì thay khoá bằng băm ngắn.
 */
export function giftLineId(tabId: string, giftKey: string): string {
  const id = `${tabId}:${giftKey}`
  return id.length <= LINE_ID_MAX ? id : `${tabId}:g:${shortHash(giftKey)}`
}

/** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: khoá suất quà của quà ngoài CTKM (đóng góp). */
export const MANUAL_GIFT_PREFIX = 'tay:'
export const manualGiftKey = (lineId: string) => `${MANUAL_GIFT_PREFIX}${lineId}`
export const isManualGiftKey = (key: string | undefined | null) => !!key?.startsWith(MANUAL_GIFT_PREFIX)

/** Dòng giỏ đưa vào engine (đủ số lượng, kể cả phần sẽ tách làm quà). */
export function promoCartLines(tab: InvoiceTab): PromoCartLine[] {
  return tab.lines.map((l) => ({
    key: l.lineId,
    productId: promoId(l.product.sku),
    sku: l.product.sku,
    name: l.product.name,
    unitName: l.unit,
    unitRatio: l.ratio,
    unitPrice: l.unitPrice,
    qty: l.qty,
    excluded: !!l.manualDiscount,
  }))
}

export function priceTab(tab: InvoiceTab, outcome: PromoOutcome | null, productBySku: (sku: string) => Product | undefined, core?: CoreRefs): PricedTab {
  // Suất thu ngân hạ về 0 hoặc bị kho quà chung cắt hết vẫn giữ dòng (SL 0) để thấy và chỉnh lại được; dòng SL 0 không
  // gửi lên server. Hết tồn quà thì không hiện dòng (bảng khuyến mãi đã báo hết).
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C6): quà chương trình Core (khoá core:…) — số thu ngân hạ (tab.giftQty) áp ở đây, không vượt mức Core cho (đóng góp).
  const coreQty = (g: PromoGift): PromoGift => {
    const m = core && g.key.startsWith('core:') ? tab.giftQty?.[g.key] : undefined
    return m === undefined ? g : { ...g, manual: m, qty: Math.max(0, Math.min(m, g.qty)) }
  }
  const gifts = (outcome?.gifts ?? []).map(coreQty).filter((g) => g.qty > 0 || g.manual !== undefined || g.cut === 'pool')
  const carved = (lineId: string) => gifts.filter((g) => g.sourceLineKey === lineId).reduce((t, g) => t + g.qty, 0)
  const lines: PricedLine[] = []
  for (const l of tab.lines) {
    const qty = Math.max(0, l.qty - carved(l.lineId))
    if (qty <= 0) continue
    lines.push({
      lineId: l.lineId,
      productId: l.product.id,
      sku: l.product.sku,
      name: l.product.name,
      unitName: l.unit,
      unitRatio: l.ratio,
      unitPrice: l.unitPrice,
      qty,
      taxRate: l.product.taxRate,
      sendTax: sendsTax(l.product),
      ...(l.manualDiscount ? { manualDiscount: l.manualDiscount, ...(l.manualReason ? { manualReason: l.manualReason } : {}) } : {}),
      promoDiscount: l.manualDiscount ? 0 : (outcome?.lineDiscounts[l.lineId] ?? 0),
      ...(!l.manualDiscount && core?.lines[l.lineId] ? { policyRef: core.lines[l.lineId] } : {}),
      ...(!l.manualDiscount && core?.lots?.[l.lineId] ? { lots: core.lots[l.lineId] } : {}),
      ...(!l.manualDiscount && core?.combos?.[l.lineId]?.length ? { combo: core.combos[l.lineId] } : {}),
      // [2026-12-25 Võ Hoàng] NT-BH-144 chốt 25/12 B2: dòng combo chỉ phần thuộc bộ được giảm — promoQty = Σ SL thuộc bộ của chính chương trình
      //   (Core trả, đơn vị gốc) khi ít hơn cả dòng; máy chủ đếm hạn mức "SL hàng được giảm" theo số này (đóng góp).
      ...(!l.manualDiscount ? comboPromoQty(core?.combos?.[l.lineId], core?.lines[l.lineId]?.key, l.qty * l.ratio) : {}),
    })
  }
  for (const g of gifts) {
    const source = g.sourceLineKey ? tab.lines.find((l) => l.lineId === g.sourceLineKey) : undefined
    const product = productBySku(g.sku)
    lines.push({
      // Khoá ổn định theo hoá đơn + suất quà: gửi lại đơn (cùng Idempotency-Key) phải ra đúng nội dung cũ.
      lineId: giftLineId(tab.id, g.key),
      productId: source?.product.id ?? product?.id ?? g.sku,
      sku: g.sku,
      name: g.name,
      unitName: source?.unit ?? (g.unitName || product?.unitName || ''),
      unitRatio: g.unitRatio,
      unitPrice: 0,
      qty: g.qty,
      taxRate: source?.product.taxRate ?? product?.taxRate ?? 0,
      sendTax: sendsTax(product),
      promoDiscount: 0,
      ...(core?.gifts[g.key] ? { policyRef: core.gifts[g.key] } : {}),
      ...(core?.zGifts?.[g.key] ? { zBill: true } : {}),
      gift: {
        key: g.key,
        promotionId: g.promoId,
        promoName: g.promoName,
        entitled: g.entitled,
        ...(g.sourceLineKey ? { sourceLineId: g.sourceLineKey } : {}),
        ...(g.cut ? { cut: g.cut } : {}),
        ...(g.manual !== undefined ? { manual: g.manual } : {}),
      },
    })
  }
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quà ngoài CTKM — dòng quà 0đ, không chương trình, kèm lý do (đóng góp).
  for (const m of tab.manualGifts ?? []) {
    lines.push({
      lineId: m.lineId,
      productId: m.product.id,
      sku: m.product.sku,
      name: m.product.name,
      unitName: m.unit,
      unitRatio: m.ratio,
      unitPrice: 0,
      listPrice: m.listPrice,
      qty: m.qty,
      taxRate: m.product.taxRate ?? 0,
      sendTax: sendsTax(m.product),
      promoDiscount: 0,
      manualReason: m.reason,
      gift: { key: manualGiftKey(m.lineId), promotionId: 0, promoName: 'Quà ngoài CTKM', entitled: m.qty },
    })
  }
  const totals = pricedTotals(lines)
  return { lines, totals, promoDiscount: lines.reduce((t, l) => t + l.promoDiscount, 0), ...(core?.policyRefs.length ? { policyRefs: core.policyRefs } : {}) }
}

/** SL thuộc bộ combo của chương trình trên dòng (đơn vị gốc), chỉ khi ít hơn cả dòng. */
function comboPromoQty(combos: readonly PricedCombo[] | undefined, key: string | undefined, base: number): { promoQty?: number } {
  const own = (combos ?? []).filter((c) => c.key === key && c.qty !== undefined)
  if (!key || !own.length) return {}
  const q = Math.round(own.reduce((t, c) => t + c.qty!, 0) * 10_000) / 10_000
  return q < base - 1e-9 ? { promoQty: q } : {}
}

/** Tổng hoá đơn từ các dòng đã tính khuyến mãi. [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088: tách ra để tính lại sau khi kẹp hạn mức (đóng góp). */
export function pricedTotals(lines: readonly PricedLine[]): CartTotals {
  return cartTotals(
    lines.map((l) => ({
      sku: l.sku,
      unitPrice: l.unitPrice,
      qty: l.qty,
      taxRate: l.gift ? (l.taxRate ?? 0) : l.taxRate,
      ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : l.promoDiscount > 0 ? { manualDiscount: { kind: 'amount' as const, value: l.promoDiscount } } : {}),
    })),
  )
}

/**
 * Voucher đổi điểm trên máy nối kế toán (NT-BH-020 bước 2): giảm cả đơn sau khuyến mại Core, chia vào dòng theo thành tiền (phần
 * nguyên, dư dồn dòng lớn nhất) để cột CK cộng ra đúng tổng. Máy chủ (module pos) tự kiểm voucher và chia lại theo mã gửi trong
 * promotionSelections — tổng khách trả luôn bằng tổng trước voucher trừ tiền voucher. Trả lý do nếu voucher không dùng được.
 */
export function withLoyaltyVoucher(priced: PricedTab, voucher: LoyaltyVoucher, customerId: string | undefined, now = new Date()): { priced: PricedTab; error?: string } {
  const r = applyLoyaltyVoucher(voucher, { cartTotal: priced.totals.total, ...(customerId ? { customerId } : {}), now, skuTotals: {} })
  if (typeof r === 'string') return { priced, error: r }
  const amount = Math.round(Number(r.calculated_result.discount_amount))
  const gross = (l: PricedLine) => (l.gift ? 0 : Math.max(0, l.unitPrice * l.qty - l.promoDiscount - (l.manualDiscount?.kind === 'amount' ? l.manualDiscount.value : l.manualDiscount ? (l.unitPrice * l.qty * l.manualDiscount.value) / 100 : 0)))
  const weights = priced.lines.map(gross)
  const sum = weights.reduce((t, w) => t + w, 0)
  if (!(amount > 0) || sum <= 0) return { priced, error: 'Voucher chưa đủ điều kiện áp dụng' }
  const shares = weights.map((w) => Math.floor((amount * w) / sum))
  let rest = amount - shares.reduce((t, x) => t + x, 0)
  for (const i of weights.map((w, i) => [w, i] as const).sort((a, b) => b[0] - a[0]).map(([, i]) => i)) { if (rest <= 0) break; if (weights[i]! > 0) { shares[i]! += 1; rest -= 1 } }
  const lines = priced.lines.map((l, i) => (shares[i] ? { ...l, voucherDiscount: shares[i] } : l))
  const totals = cartTotals(lines.map((l) => {
    const disc = l.manualDiscount ? 0 : l.promoDiscount + (l.voucherDiscount ?? 0)
    return { sku: l.sku, unitPrice: l.unitPrice, qty: l.qty, taxRate: l.taxRate, ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : disc > 0 ? { manualDiscount: { kind: 'amount' as const, value: disc } } : {}) }
  }))
  // Dòng giảm tay: voucher cộng vào phần giảm tay không gộp được trong cartTotals — trừ thẳng ở tổng.
  const manualShare = lines.reduce((t, l) => t + (l.manualDiscount ? (l.voucherDiscount ?? 0) : 0), 0)
  return { priced: { ...priced, lines, totals: manualShare ? { ...totals, total: totals.total - manualShare } : totals } }
}

/** Quà đổi điểm thành dòng quà giá 0 (giftKey lp:<index>) — không đổi tổng tiền. */
export function addRewardGifts(
  priced: PricedTab,
  tabId: string,
  gifts: readonly { index: string; sku: string; name: string; qty: number }[],
  productBySku: (sku: string) => Product | undefined,
): PricedTab {
  if (!gifts.length) return priced
  const extra: PricedLine[] = gifts.map((g) => {
    const p = productBySku(g.sku)
    return {
      lineId: `${tabId}:lp:${g.index}`,
      productId: p?.id ?? g.sku,
      sku: g.sku,
      name: p?.name ?? g.name,
      unitName: p?.unitName ?? '',
      unitRatio: 1,
      unitPrice: 0,
      qty: g.qty,
      taxRate: p?.taxRate ?? 0,
      sendTax: sendsTax(p),
      promoDiscount: 0,
      gift: { key: `lp:${g.index}`, promotionId: 0, promoName: `Đổi điểm: ${g.name}`, entitled: g.qty },
    }
  })
  return { ...priced, lines: [...priced.lines, ...extra] }
}

/**
 * Dòng đơn gửi máy chủ. `giftWarehouse` (NT-BH-028): kho quà KKM của cửa hàng (bootstrap.warehouses.gift) — dòng quà ghi kho này
 * (quà cùng mã hàng bán, trừ tồn ở kho quà); máy chủ quyết lại theo cài đặt. Không có = như cũ.
 */
export function draftLines(priced: PricedTab, giftWarehouse?: string | null): OrderLineDraft[] {
  return priced.lines.filter((l) => l.qty > 0).map((l) => ({
    lineId: l.lineId,
    productId: l.productId,
    sku: l.sku,
    unitName: l.unitName,
    unitQty: l.qty,
    // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: quà tay gửi giá niêm yết (chỉ để xem, tiền quà 0) + lý do; dòng giảm tay gửi lý do (đóng góp).
    clientUnitPrice: l.gift && l.listPrice !== undefined ? l.listPrice : l.unitPrice,
    ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : {}),
    ...((l.manualDiscount || isManualGiftKey(l.gift?.key)) && l.manualReason ? { manualReason: l.manualReason } : {}),
    // Khuyến mại do Core tính: dòng mang chương trình + tiền giảm (module pos ghi đúng số này, cửa nạp kiểm lại).
    ...(l.policyRef ? { policyRef: l.policyRef } : {}),
    ...(l.policyRef && l.promoDiscount > 0 ? { promoDiscount: l.promoDiscount } : {}),
    // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): hết hạn mức SL hàng được giảm — chỉ `promoQty` đơn vị gốc được giảm (gửi khi bị kẹp, hoặc dòng
    //   combo chỉ một phần thuộc bộ — NT-BH-144 B2) (đóng góp).
    ...(l.policyRef && l.promoDiscount > 0 && l.promoQty !== undefined ? { promoQty: l.promoQty } : {}),
    // [2026-11-29 02:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-064: dòng giảm theo lô gửi kèm lô Core đã tính (thu ngân không chọn lô) (đóng góp)
    ...(l.policyRef && l.promoDiscount > 0 && l.lots ? { promoLots: l.lots.promoLots, lotPlan: l.lots.lotPlan } : {}),
    // [2026-12-25 Võ Hoàng] NGHIEM-THU — NT-BH-144: dòng thuộc bộ combo giá cố định — chỉ để in bill / truy vết (R-COMBO-4), tiền vẫn ở promoDiscount (đóng góp)
    ...(l.policyRef && l.promoDiscount > 0 && l.combo?.length ? { combo: l.combo.map((c) => ({ key: c.key, code: c.code, name: c.name, times: c.times, ...(c.qty !== undefined ? { qty: c.qty } : {}), ...(c.amount !== undefined ? { amount: c.amount } : {}) })) } : {}),
    ...(l.gift
      ? {
          isGift: true,
          giftKey: l.gift.key,
          ...(l.gift.promotionId ? { promotionId: l.gift.promotionId } : {}),
          ...(l.gift.sourceLineId ? { giftSourceLineId: l.gift.sourceLineId } : {}),
          ...(giftWarehouse ? { warehouseCode: giftWarehouse } : {}),
          // NT-BH-121: quà Z theo chương trình — máy chủ tách sang bill Z (mã đơn + Z), dòng sổ kho cờ không hoá đơn.
          ...(l.zBill ? { zBill: true } : {}),
        }
      : {}),
  }))
}

export function selectionsOf(tab: InvoiceTab): PromotionSelection[] {
  return [
    ...Object.keys(tab.promo?.selected ?? {}).map((rowKey) => ({ kind: 'row' as const, rowKey })),
    ...(tab.promo?.coupons ?? []).map((code) => ({ kind: 'coupon' as const, code })),
    // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: số hạ của quà Core (core:…) đi theo dòng quà + giftEntitlements, không gửi ở đây (giữ khuôn cũ) (đóng góp).
    ...Object.entries(tab.giftQty ?? {}).filter(([giftKey]) => !giftKey.startsWith('core:')).map(([giftKey, qty]) => ({ kind: 'giftQty' as const, giftKey, qty })),
  ]
}
