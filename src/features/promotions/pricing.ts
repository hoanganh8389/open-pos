import { cartTotals, type CartTotals, type LinePolicyRef, type PolicyRef, type PromoCartLine, type PromoGift, type PromoOutcome, type Vnd } from '@tgs/pos-core'
import type { ManualDiscount, OrderLineDraft, Product, PromotionSelection } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { promoId } from './promoLookups'
import { sendsTax } from '@/features/catalog/productUnits'
import type { CoreRefs } from './corePromotions'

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
  /** Tiền giảm do khuyến mãi (gồm thuế). */
  promoDiscount: Vnd
  /** Chương trình bán (Core, NT-BH-003) của dòng quà / dòng được giảm — module pos đòi căn cứ này. */
  policyRef?: LinePolicyRef
  /** promotionId = 0: quà đổi điểm (giftKey lp:…). */
  gift?: { key: string; promotionId: number; promoName: string; sourceLineId?: string; cut?: PromoGift['cut']; entitled: number; manual?: number }
}

/** policyRefs: bản chính sách máy đã dùng để tính (PHASE-031), gửi kèm đơn. */
export type PricedTab = { lines: PricedLine[]; totals: CartTotals; promoDiscount: Vnd; policyRefs?: PolicyRef[] }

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
  const gifts = (outcome?.gifts ?? []).filter((g) => g.qty > 0 || g.manual !== undefined || g.cut === 'pool')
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
      ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : {}),
      promoDiscount: l.manualDiscount ? 0 : (outcome?.lineDiscounts[l.lineId] ?? 0),
      ...(!l.manualDiscount && core?.lines[l.lineId] ? { policyRef: core.lines[l.lineId] } : {}),
    })
  }
  for (const g of gifts) {
    const source = g.sourceLineKey ? tab.lines.find((l) => l.lineId === g.sourceLineKey) : undefined
    const product = productBySku(g.sku)
    lines.push({
      // Khoá ổn định theo hoá đơn + suất quà: gửi lại đơn (cùng Idempotency-Key) phải ra đúng nội dung cũ.
      lineId: `${tab.id}:${g.key}`,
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
  const totals = cartTotals(
    lines.map((l) => ({
      sku: l.sku,
      unitPrice: l.unitPrice,
      qty: l.qty,
      taxRate: l.gift ? (l.taxRate ?? 0) : l.taxRate,
      ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : l.promoDiscount > 0 ? { manualDiscount: { kind: 'amount' as const, value: l.promoDiscount } } : {}),
    })),
  )
  return { lines, totals, promoDiscount: lines.reduce((t, l) => t + l.promoDiscount, 0), ...(core?.policyRefs.length ? { policyRefs: core.policyRefs } : {}) }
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

export function draftLines(priced: PricedTab): OrderLineDraft[] {
  return priced.lines.filter((l) => l.qty > 0).map((l) => ({
    lineId: l.lineId,
    productId: l.productId,
    sku: l.sku,
    unitName: l.unitName,
    unitQty: l.qty,
    clientUnitPrice: l.unitPrice,
    ...(l.manualDiscount ? { manualDiscount: l.manualDiscount } : {}),
    // Khuyến mại do Core tính: dòng mang chương trình + tiền giảm (module pos ghi đúng số này, cửa nạp kiểm lại).
    ...(l.policyRef ? { policyRef: l.policyRef } : {}),
    ...(l.policyRef && l.promoDiscount > 0 ? { promoDiscount: l.promoDiscount } : {}),
    ...(l.gift
      ? {
          isGift: true,
          giftKey: l.gift.key,
          ...(l.gift.promotionId ? { promotionId: l.gift.promotionId } : {}),
          ...(l.gift.sourceLineId ? { giftSourceLineId: l.gift.sourceLineId } : {}),
        }
      : {}),
  }))
}

export function selectionsOf(tab: InvoiceTab): PromotionSelection[] {
  return [
    ...Object.keys(tab.promo?.selected ?? {}).map((rowKey) => ({ kind: 'row' as const, rowKey })),
    ...(tab.promo?.coupons ?? []).map((code) => ({ kind: 'coupon' as const, code })),
    ...Object.entries(tab.giftQty ?? {}).map(([giftKey, qty]) => ({ kind: 'giftQty' as const, giftKey, qty })),
  ]
}
