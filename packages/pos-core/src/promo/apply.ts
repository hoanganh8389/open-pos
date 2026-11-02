import type { Vnd } from '../money'
import type { AppliedPromotion } from './selection'

// Áp chương trình đã chọn vào giỏ: tiền giảm từng dòng + dòng quà. Port pos-cart.js (getPromotionDiscountMapBySku,
// allocateDiscountAcrossKeys, getCartItemPromotionDiscount) và phần dựng quà của pos-promotion.js (getGiftProducts,
// kẹp theo tồn quà, kho quà dùng chung). Client và server (module pos / fake API) cùng gọi để ra cùng số.

type Calc = Record<string, unknown>
const num = (v: unknown) => (Number.isFinite(Number(v)) ? Number(v) : 0)
const s = (v: unknown) => (v === null || v === undefined ? '' : String(v))

/** Dòng giỏ bán (không gồm dòng quà). `excluded`: dòng có giảm giá tay — không nhận khuyến mãi (như POS cũ). */
export type PromoSaleLine = { key: string; sku: string; unitPrice: Vnd; qty: number; excluded?: boolean }

/**
 * Chia một khoản tiền (đồng) theo trọng số: phần nguyên trước, phần dư cho phần lẻ lớn nhất → trọng số lớn → khoá
 * nhỏ (allocateDiscountAcrossKeys của POS cũ). Tổng các phần luôn đúng bằng khoản tiền.
 */
export function allocateAcrossKeys(entries: readonly { key: string; weight: number }[], target: number): Record<string, Vnd> {
  const total = Math.max(0, Math.round(target))
  const list = entries.map((e) => ({ key: e.key, weight: Math.max(0, e.weight) })).filter((e) => e.key)
  if (!(total > 0) || !list.length) return {}
  const sum = list.reduce((t, e) => t + e.weight, 0)
  if (!(sum > 0)) return {}
  const parts = list.map((e) => {
    const raw = total * (e.weight / sum)
    const floored = Math.floor(raw)
    return { ...e, floored, fraction: raw - floored }
  })
  let remainder = total - parts.reduce((t, e) => t + e.floored, 0)
  parts.sort((a, b) => (b.fraction !== a.fraction ? b.fraction - a.fraction : b.weight !== a.weight ? b.weight - a.weight : a.key.localeCompare(b.key)))
  for (let i = 0; i < parts.length && remainder > 0; i++, remainder--) parts[i]!.floored += 1
  const out: Record<string, Vnd> = {}
  for (const p of parts) if (p.floored > 0) out[p.key] = p.floored
  return out
}

function scopeSkus(promo: AppliedPromotion): string[] {
  const r = promo.calculated_result
  const collect = (v: unknown) => (Array.isArray(v) ? v : [v]).map((x) => s(x).trim()).filter(Boolean)
  const selected = collect(r.selected_scope_skus ?? [])
  if (selected.length) return [...new Set(selected)]
  return [...new Set([...collect(r.buy_skus ?? []), ...collect(r.matched_skus ?? []), ...collect(r.buy_sku ?? [])])]
}

/** Tổng giảm của các chương trình (mỗi chương trình làm tròn riêng, như cột CK cộng ra đúng dòng "Chiết khấu"). */
export function promotionDiscountTotal(applied: readonly AppliedPromotion[]): Vnd {
  let total = 0
  for (const p of applied) {
    if (p.type === 'loyalty_points') continue
    total += Math.round(num(p.calculated_result.discount_amount))
  }
  return Math.max(0, total)
}

/** Tiền giảm theo SKU: mỗi chương trình làm tròn rồi chia theo discount_lines (không có thì theo thành tiền các mã trong phạm vi). */
export function discountBySku(applied: readonly AppliedPromotion[], lines: readonly PromoSaleLine[]): Record<string, Vnd> {
  const out: Record<string, Vnd> = {}
  const eligible = lines.filter((l) => !l.excluded)
  for (const p of applied) {
    if (p.type === 'loyalty_points') continue
    const amount = Math.max(0, Math.round(num(p.calculated_result.discount_amount)))
    if (!(amount > 0)) continue
    const exact = p.calculated_result.discount_lines
    let bySku: Record<string, Vnd>
    if (exact && typeof exact === 'object' && !Array.isArray(exact)) {
      bySku = allocateAcrossKeys(
        Object.entries(exact as Calc).map(([sku, v]) => ({ key: sku.trim(), weight: num(v) })).filter((e) => e.key && e.weight > 0),
        amount,
      )
    } else {
      const scope = scopeSkus(p)
      if (!scope.length) continue
      const weights: Record<string, number> = {}
      for (const l of eligible) if (scope.includes(l.sku.trim()) && l.unitPrice * l.qty > 0) weights[l.sku] = (weights[l.sku] ?? 0) + l.unitPrice * l.qty
      bySku = allocateAcrossKeys(Object.entries(weights).map(([key, weight]) => ({ key, weight })), amount)
    }
    for (const [sku, v] of Object.entries(bySku)) out[sku] = (out[sku] ?? 0) + Math.max(0, Math.round(v))
  }
  return out
}

/** Tiền giảm của từng dòng: tiền theo SKU chia tiếp cho các dòng cùng mã theo thành tiền. */
export function lineDiscounts(applied: readonly AppliedPromotion[], lines: readonly PromoSaleLine[]): Record<string, Vnd> {
  const bySku = discountBySku(applied, lines)
  const out: Record<string, Vnd> = {}
  for (const [sku, total] of Object.entries(bySku)) {
    const same = lines.filter((l) => !l.excluded && l.sku.trim() === sku && l.qty > 0)
    if (!same.length) continue
    if (same.length === 1) {
      out[same[0]!.key] = Math.min(Math.round(total), Math.round(same[0]!.unitPrice * same[0]!.qty))
      continue
    }
    const parts = allocateAcrossKeys(same.map((l) => ({ key: l.key, weight: l.unitPrice * l.qty })), total)
    for (const l of same) if (parts[l.key]) out[l.key] = Math.min(parts[l.key]!, Math.round(l.unitPrice * l.qty))
  }
  return out
}

/* ------------------------------------------------------------------ */
/* Quà                                                                 */
/* ------------------------------------------------------------------ */

export type PromoGift = {
  /** Khoá suất quà: chương trình + nhóm + lựa chọn. */
  key: string
  promoId: number
  promoName: string
  productId: number
  sku: string
  name: string
  unitName: string
  unitRatio: number
  /** Số suất (theo ĐVT quà) được hưởng sau khi kẹp tồn / kho quà chung. */
  qty: number
  /** Số suất theo luật, trước khi kẹp. */
  entitled: number
  /** 'order' = quà theo tổng đơn. */
  scope: string
  /** Quà "món rẻ nhất": tách từ chính dòng bán này, không lấy thêm hàng. */
  sourceLineKey?: string
  poolKey?: string
  /** Vì sao ít hơn mức được hưởng. */
  cut?: 'stock' | 'pool'
}

/**
 * Quà của các chương trình đã chọn, đã kẹp theo tồn quà (trừ phần hàng cùng mã đang bán trong giỏ) và theo kho quà
 * dùng chung (gift_pool_key: tổng các suất trong cùng kho không vượt mức được hưởng lớn nhất trong kho).
 * Bản POS cũ còn cho thu ngân giảm số quà và chọn lô quà — làm ở màn hình, không đổi luật ở đây.
 */
export function buildGifts(applied: readonly AppliedPromotion[], stock: (sku: string) => number | undefined, soldBase: (sku: string) => number = () => 0): PromoGift[] {
  const gifts: PromoGift[] = []
  for (const p of applied) {
    const r = p.calculated_result
    if (p.type === 'buy_any_lowest_gift' && Array.isArray(r.lowest_gift_allocations)) {
      ;(r.lowest_gift_allocations as Calc[]).forEach((a, i) => {
        const q = Math.max(0, num(a.gift_quantity))
        if (!q || !num(a.product_id)) return
        gifts.push({
          key: `${p.id}_lowest_${i}`,
          promoId: p.id,
          promoName: p.name,
          productId: num(a.product_id),
          sku: s(a.sku),
          name: s(a.product_name) || s(a.sku),
          unitName: s(a.unit_name),
          unitRatio: num(a.unit_ratio) || 1,
          qty: q,
          entitled: q,
          scope: '',
          sourceLineKey: s(a.source_cart_key),
          ...(s(r.gift_pool_mode) === 'shared' && s(r.gift_pool_key) ? { poolKey: s(r.gift_pool_key) } : {}),
        })
      })
      continue
    }
    if (p.type !== 'buy_x_get_y') continue
    const group = (g: Calc, groupId: string) => {
      const pool = s(g.gift_pool_mode ?? r.gift_pool_mode) === 'shared' ? s(g.gift_pool_key ?? r.gift_pool_key) : ''
      const scope = s(g.gift_scope ?? r.gift_scope).toLowerCase()
      const add = (key: string, src: Calc, qty: number) => {
        if (!(qty > 0)) return
        gifts.push({
          key,
          promoId: p.id,
          promoName: p.name,
          productId: num(src.product_id ?? src.free_product_id),
          sku: s(src.sku ?? src.free_product_sku),
          name: s(src.product_name ?? src.free_product_name) || 'Quà tặng',
          unitName: s(src.unit_name),
          unitRatio: num(src.unit_ratio) || 1,
          qty,
          entitled: qty,
          scope,
          ...(pool ? { poolKey: pool } : {}),
        })
      }
      if (num(g.free_items) > 0 && num(g.free_product_id)) add(`${groupId}_fixed`, g, num(g.free_items))
      if (Array.isArray(g.gift_options)) {
        const qtys = p.giftOptionQtys?.[groupId] ?? []
        ;(g.gift_options as Calc[]).forEach((opt, i) => add(`${groupId}_opt${i}`, opt, (qtys[i] ?? 0) * (num(opt.qty) || 1)))
      }
    }
    group(r, String(p.id))
    if (Array.isArray(r.extra_gifts)) (r.extra_gifts as Calc[]).forEach((g, i) => group(g, `${p.id}_eg${i}`))
  }

  // Kho quà chung: mức của kho = mức được hưởng lớn nhất trong kho; chia theo thứ tự chương trình.
  const poolLeft = new Map<string, number>()
  for (const g of gifts) if (g.poolKey) poolLeft.set(g.poolKey, Math.max(poolLeft.get(g.poolKey) ?? 0, g.entitled))
  // Tồn quà: hàng cùng mã đang bán trong giỏ dùng trước; quà "món rẻ nhất" lấy từ chính dòng bán nên không trừ tồn.
  const stockLeft = new Map<string, number>()
  for (const g of gifts) {
    if (g.poolKey) {
      const left = poolLeft.get(g.poolKey) ?? 0
      if (g.qty > left) {
        g.qty = Math.max(0, left)
        g.cut = 'pool'
      }
      poolLeft.set(g.poolKey, left - g.qty)
    }
    if (g.sourceLineKey) continue
    if (!stockLeft.has(g.sku)) {
      const st = stock(g.sku)
      stockLeft.set(g.sku, st === undefined ? Number.POSITIVE_INFINITY : Math.max(0, st - soldBase(g.sku)))
    }
    const leftBase = stockLeft.get(g.sku)!
    const maxQty = Math.floor(leftBase / g.unitRatio)
    if (g.qty > maxQty) {
      g.qty = Math.max(0, maxQty)
      g.cut = 'stock'
    }
    stockLeft.set(g.sku, leftBase - g.qty * g.unitRatio)
  }
  return gifts
}
