import type { Vnd } from '../money'
import { buildGifts, lineDiscounts, lineDiscountsByPromotion, promotionDiscountTotal, type LinePromotion, type PromoGift } from './apply'
import { applyCoupon, getApplicablePromotions } from './engine'
import { applyLoyaltyVoucher, type LoyaltyVoucher } from './loyaltyVoucher'
import { buildAppliedPromotions, buildSelectionRows, normalizeSelection, refreshSelection, type AppliedPromotion, type Selected, type SelectionDisplay, type SelectionRow } from './selection'
import type { PromoContext, PromoCustomer, PromoLookups, PromoPolicy, PromotionResult } from './types'

// Một lượt tính khuyến mãi cho cả giỏ: engine → dòng chọn → lựa chọn (giữ cái cũ, tự tick dòng giá) → mã đã nhập →
// tiền giảm từng dòng + quà. Máy bán gọi mỗi khi giỏ đổi; server (module pos / fake API) gọi lại với đúng lựa chọn
// máy gửi lên để tự tính và so (D14: cùng một code chạy hai đầu).

export type PromoCartLine = {
  key: string
  productId: number
  sku: string
  name: string
  unitName: string
  unitRatio: number
  /** Giá trọn 1 ĐVT bán (gồm thuế). */
  unitPrice: Vnd
  /** Số lượng theo ĐVT bán. */
  qty: number
  /** Dòng có giảm giá tay: không đưa vào khuyến mãi (như POS cũ với dòng khuyến mại thủ công). */
  excluded?: boolean
  /** Mã lô đã quét, mỗi mã = 1 đơn vị nhỏ nhất (chương trình giá theo lô). */
  lotBarcodes?: string[]
}

export type PromoInput = {
  policies: readonly PromoPolicy[]
  lookups: PromoLookups
  now: PromoContext['now']
  storeId: number
  orderType?: string
  customer?: PromoCustomer
  lines: readonly PromoCartLine[]
  /** Lựa chọn trước đó (khoá dòng chọn). */
  selected?: Selected
  /**
   * Tự tick chương trình đổi giá cho mã chưa có lựa chọn (mặc định có). Như POS cũ: chạy khi GIỎ ĐỔI, không chạy khi
   * thu ngân vừa bỏ tick; server tính lại thì tắt — dùng đúng lựa chọn máy gửi lên.
   */
  autoSelect?: boolean
  coupons?: readonly string[]
  /** Tồn quà theo đơn vị nhỏ nhất; undefined = không biết (không kẹp). */
  stock?: (sku: string) => number | undefined
  /** Voucher đổi điểm đã tra được (theo mã); mã trong `coupons` khớp voucher thì áp voucher, không tra chương trình. */
  vouchers?: readonly LoyaltyVoucher[]
  /** Id khách của đơn — kiểm chủ voucher. */
  customerRef?: string
  /** Số quà thu ngân sửa tay theo khoá suất (PromotionSelection kind giftQty). */
  giftQty?: Readonly<Record<string, number>>
}

export type PromoOutcome = {
  available: PromotionResult[]
  rows: SelectionRow[]
  selected: Selected
  applied: AppliedPromotion[]
  /** Mã đã nhập không áp được: mã → lý do. */
  couponErrors: Record<string, string>
  /** Tiền giảm (gồm thuế) theo khoá dòng giỏ. */
  lineDiscounts: Record<string, Vnd>
  /** Tiền giảm từng dòng tách theo chương trình (tổng = lineDiscounts của dòng). */
  linePromotions: Record<string, LinePromotion[]>
  discountTotal: Vnd
  gifts: PromoGift[]
}

export function computePromotions(input: PromoInput): PromoOutcome {
  const eligible = input.lines.filter((l) => !l.excluded && l.qty > 0)
  const cartTotal = input.lines.reduce((t, l) => t + l.unitPrice * l.qty, 0)
  const ctx: PromoContext = {
    storeId: input.storeId,
    now: input.now,
    cartTotal,
    ...(input.orderType ? { orderType: input.orderType } : {}),
    ...(input.customer ? { customer: input.customer } : {}),
    items: eligible.map((l) => ({
      key: l.key,
      productId: l.productId,
      sku: l.sku,
      name: l.name,
      price: l.unitPrice,
      saleQty: l.qty,
      unitName: l.unitName,
      unitRatio: l.unitRatio,
      ...(l.lotBarcodes?.length ? { lotBarcodes: l.lotBarcodes } : {}),
    })),
  }
  const available = getApplicablePromotions(input.policies, ctx, input.lookups).map((p) =>
    p.type === 'batch_price' ? withBatchDiscount(p, input.policies, eligible, input.lookups) : p,
  )
  const rows = buildSelectionRows(available, displayFor(input))
  const selected = input.autoSelect === false ? normalizeSelection(keep(rows, input.selected ?? {}), rows) : refreshSelection(rows, input.selected ?? {})

  const couponErrors: Record<string, string> = {}
  const coupons: AppliedPromotion[] = []
  const skuTotals: Record<string, number> = {}
  for (const l of eligible) skuTotals[l.sku] = (skuTotals[l.sku] ?? 0) + l.unitPrice * l.qty
  for (const code of input.coupons ?? []) {
    // Như POS cũ: tra voucher đổi điểm trước, không có mới tra mã của chương trình khuyến mãi.
    const voucher = input.vouchers?.find((v) => v.code.toUpperCase() === code.trim().toUpperCase())
    const r = voucher
      ? applyLoyaltyVoucher(voucher, { cartTotal, now: new Date(input.now.unix * 1000), skuTotals, ...(input.customerRef ? { customerId: input.customerRef } : {}) })
      : applyCoupon(input.policies, code, ctx, input.lookups)
    if (typeof r === 'string') couponErrors[code] = r
    else if (!coupons.some((c) => c.id === r.id)) coupons.push({ ...r, viaCoupon: true })
  }
  // Mã nhập tay thắng dòng tự áp của cùng chương trình (POS cũ bỏ chương trình trùng id khỏi danh sách tự áp).
  const couponIds = new Set(coupons.map((c) => c.id))
  const applied = buildAppliedPromotions(
    available.filter((p) => !couponIds.has(p.id)),
    rows,
    selected,
    coupons,
  )

  const saleLines = input.lines.map((l) => ({ key: l.key, sku: l.sku, unitPrice: l.unitPrice, qty: l.qty, excluded: !!l.excluded }))
  return {
    available,
    rows,
    selected,
    applied,
    couponErrors,
    lineDiscounts: lineDiscounts(applied, saleLines),
    linePromotions: lineDiscountsByPromotion(applied, saleLines),
    discountTotal: promotionDiscountTotal(applied),
    gifts: buildGifts(applied, {
      ...(input.stock ? { stock: input.stock } : {}),
      lines: input.lines.map((l) => ({ key: l.key, sku: l.sku, unitPrice: l.unitPrice, qty: l.qty, unitRatio: l.unitRatio })),
      ...(input.giftQty ? { manualQty: input.giftQty } : {}),
    }),
  }
}

/**
 * Giá theo lô GIẢM TIỀN THẬT (Q23 điểm 2, chốt 02/11; POS cũ: engine trả discount_amount = 0 nên chọn rồi vẫn không
 * giảm). Mỗi mã lô thuộc lô được áp = 1 đơn vị nhỏ nhất bán với giá batch_price: giảm (giá 1 đơn vị nhỏ nhất − giá lô),
 * không âm. Luật áp là luật batch_price ĐẦU TIÊN có lô khớp — đúng luật engine chọn.
 */
export function withBatchDiscount(promo: PromotionResult, policies: readonly PromoPolicy[], lines: readonly PromoCartLine[], lk: PromoLookups): PromotionResult {
  const policy = policies.find((p) => p.id === promo.id)
  for (const rule of policy?.rules ?? []) {
    if (rule.type !== 'batch_price') continue
    const ids = new Set((Array.isArray(rule.batch_ids) ? rule.batch_ids : []).map(Number).filter((x) => x > 0))
    const price = Number(rule.price) || 0
    if (!ids.size || price <= 0) continue
    const discountLines: Record<string, number> = {}
    let lots = 0
    for (const l of lines) {
      const hits = (l.lotBarcodes ?? []).filter((b) => ids.has(lk.lotBatch(b.trim()) ?? 0)).length
      if (!hits) continue
      lots += hits
      const perBase = Math.max(0, l.unitPrice / (l.unitRatio || 1) - price)
      if (perBase > 0) discountLines[l.sku] = (discountLines[l.sku] ?? 0) + perBase * hits
    }
    if (!lots) continue
    const amount = Object.values(discountLines).reduce((t, v) => t + v, 0)
    return { ...promo, calculated_result: { ...promo.calculated_result, discount_amount: amount, discount_lines: discountLines } }
  }
  return promo
}

function keep(rows: readonly SelectionRow[], selected: Selected): Selected {
  const out: Record<string, true> = {}
  for (const r of rows) if (selected[r.rowKey]) out[r.rowKey] = true
  return out
}

function displayFor(input: PromoInput): SelectionDisplay {
  const lineOf = (sku: string) => input.lines.find((l) => l.sku === sku)
  return {
    productName: (sku, id) => lineOf(sku)?.name ?? input.lookups.productBySku(sku)?.name ?? input.lookups.productById(id)?.name ?? sku,
    retailPrice: (sku, unitName) => {
      const configs = input.lookups.units(sku)
      const byName = unitName ? configs.find((c) => c.unit.trim().toLowerCase() === unitName.trim().toLowerCase()) : undefined
      if (byName?.hasPrice) return byName.unitPrice
      const line = lineOf(sku)
      return line ? line.unitPrice / (byName && line.unitRatio ? line.unitRatio / byName.ratio : 1) : 0
    },
    unitName: (sku, preferred, ratio) => {
      if (preferred.trim()) return preferred.trim()
      const configs = input.lookups.units(sku)
      const c = ratio ? configs.find((x) => x.ratio === ratio) : configs.find((x) => x.isDefault)
      return c?.unit ?? lineOf(sku)?.unitName ?? ''
    },
    skuQty: (sku) => input.lines.filter((l) => l.sku === sku).reduce((t, l) => t + l.qty, 0),
    productId: (sku) => lineOf(sku)?.productId ?? input.lookups.productBySku(sku)?.id ?? 0,
  }
}
