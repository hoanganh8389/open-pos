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

/** Phần tiền giảm của một chương trình trên một dòng. */
export type LinePromotion = { promotionId: number; amount: Vnd }

/**
 * Tách tiền giảm từng dòng (lineDiscounts) theo chương trình, để chứng từ / báo cáo ghi chi phí từng CTKM. Tiền dòng
 * giữ nguyên như POS cũ; chỉ chia nó theo phần mỗi chương trình giảm cho mã đó, nên tổng các phần luôn đúng bằng
 * tiền giảm của dòng. POS cũ không tách (chỉ có cột CK của dòng).
 */
export function lineDiscountsByPromotion(applied: readonly AppliedPromotion[], lines: readonly PromoSaleLine[]): Record<string, LinePromotion[]> {
  const perLine = lineDiscounts(applied, lines)
  const shares = applied.map((p) => ({ id: p.id, bySku: discountBySku([p], lines) }))
  const out: Record<string, LinePromotion[]> = {}
  for (const [key, total] of Object.entries(perLine)) {
    const sku = lines.find((l) => l.key === key)?.sku.trim() ?? ''
    const weights = shares.filter((s) => (s.bySku[sku] ?? 0) > 0).map((s) => ({ key: String(s.id), weight: s.bySku[sku]! }))
    const parts = allocateAcrossKeys(weights, total)
    const list = weights.filter((w) => parts[w.key]).map((w) => ({ promotionId: Number(w.key), amount: parts[w.key]! }))
    if (list.length) out[key] = list
  }
  return out
}


/* ------------------------------------------------------------------ */
/* Quà                                                            */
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
  /** Số suất (theo ĐVT quà) được tặng sau khi chia kho quà chung và kẹp tồn. */
  qty: number
  /** Mức chương trình cho (trần), trước sửa tay / chia kho / kẹp tồn. */
  entitled: number
  /** Số thu ngân sửa tay (nếu có). */
  manual?: number
  /** 'order' = quà theo tổng đơn. */
  scope: string
  /** Quà "món rẻ nhất": tách từ chính dòng bán này, không lấy thêm hàng. */
  sourceLineKey?: string
  /** Kho quà chung mà suất này tham gia chia. */
  poolKey?: string
  /** Vì sao ít hơn số muốn tặng (mức chương trình hoặc số sửa tay). */
  cut?: 'stock' | 'pool'
}

/** Dòng bán dùng để chia kho quà chung: giá trọn 1 ĐVT bán, số lượng theo ĐVT bán. */
export type GiftSaleLine = { key: string; sku: string; unitPrice: Vnd; qty: number; unitRatio: number }

export type GiftOptions = {
  /** Tồn quà theo đơn vị nhỏ nhất; undefined = không biết (không kẹp). */
  stock?: (sku: string) => number | undefined
  /** Dòng bán trong giỏ (đủ số lượng, kể cả phần tách làm quà "món rẻ nhất"). */
  lines?: readonly GiftSaleLine[]
  /** Số quà thu ngân sửa tay theo khoá suất. Suất đã sửa được ưu tiên khi chia kho chung. */
  manualQty?: Readonly<Record<string, number>>
  /**
   * NT-BH-028: `stock` là tồn của kho quà riêng (KKM) — quà cùng mã hàng bán không dùng chung tồn với dòng bán, nên không trừ số
   * đang bán trong giỏ. Không bật = như cũ (hàng cùng mã đang bán dùng trước).
   */
  giftStockSeparate?: boolean
}

/** Thông tin chia kho quà chung của một suất (giftThreshold, buyQtyRequired… của POS cũ). */
type PoolMeta = { ownPoolKey: string; poolMode: string; buySku: string; threshold: number; buyQty: number; perTime: number; sourceSaleQty: number; lowest: boolean }

/**
 * Quà của các chương trình đã chọn: dựng suất (getGiftProducts), chia kho quà chung theo quyền lợi bán hàng
 * (_calculateSharedGiftPoolAllocation), rồi kẹp theo tồn quà — hàng cùng mã đang bán dùng trước, cấp lần lượt cho từng
 * suất (_allocateGiftQuantities). Thu ngân được hạ số quà (quầy không đủ hàng lành); không được vượt mức chương trình.
 */
export function buildGifts(applied: readonly AppliedPromotion[], opts: GiftOptions = {}): PromoGift[] {
  const gifts: PromoGift[] = []
  const meta = new Map<PromoGift, PoolMeta>()
  const manual = opts.manualQty ?? {}
  const push = (g: Omit<PromoGift, 'qty' | 'entitled'>, entitled: number, m: PoolMeta) => {
    const own = manual[g.key]
    const gift: PromoGift = { ...g, qty: entitled, entitled, ...(own !== undefined ? { manual: Math.max(0, Math.floor(own)) } : {}) }
    gifts.push(gift)
    meta.set(gift, m)
  }

  for (const p of applied) {
    const r = p.calculated_result
    if (p.type === 'buy_any_lowest_gift' && Array.isArray(r.lowest_gift_allocations)) {
      ;(r.lowest_gift_allocations as Calc[]).forEach((a, i) => {
        const q = Math.max(0, num(a.gift_quantity))
        if (!q || !num(a.product_id)) return
        push(
          {
            key: `${p.id}_lowest_${i}`,
            promoId: p.id,
            promoName: p.name,
            productId: num(a.product_id),
            sku: s(a.sku),
            name: s(a.product_name) || s(a.sku),
            unitName: s(a.unit_name),
            unitRatio: num(a.unit_ratio) || 1,
            scope: '',
            sourceLineKey: s(a.source_cart_key),
          },
          q,
          {
            ownPoolKey: s(r.gift_pool_key).trim(),
            poolMode: s(r.gift_pool_mode).toLowerCase(),
            buySku: '',
            threshold: 0,
            buyQty: num(r.required_quantity) || 4,
            perTime: 1,
            sourceSaleQty: num(a.source_sale_quantity) || q,
            lowest: true,
          },
        )
      })
      continue
    }
    if (p.type !== 'buy_x_get_y') continue
    // Nhóm chính mang thông tin kho quà của chương trình; nhóm phụ (extra_gifts) không mang — như POS cũ.
    const group = (g: Calc, groupId: string, main: boolean) => {
      const scope = s(g.gift_scope).toLowerCase() === 'order' || s(r.gift_scope).toLowerCase() === 'order' ? 'order' : 'line'
      const base = {
        ownPoolKey: main ? s(r.gift_pool_key).trim() : '',
        poolMode: main ? s(r.gift_pool_mode).toLowerCase() : '',
        buySku: s(g.buy_sku),
        threshold: num(g.gift_threshold) || num(r.gift_threshold),
        buyQty: num(g.buy_qty_required),
        sourceSaleQty: num(g.source_sale_quantity) || num(r.source_sale_quantity),
        lowest: false,
      }
      const add = (key: string, src: Calc, qty: number, perTime: number) => {
        if (!(qty > 0)) return
        push(
          {
            key,
            promoId: p.id,
            promoName: p.name,
            productId: num(src.product_id ?? src.free_product_id),
            sku: s(src.sku ?? src.free_product_sku),
            name: s(src.product_name ?? src.free_product_name) || 'Quà tặng',
            unitName: s(src.unit_name),
            unitRatio: num(src.unit_ratio) || 1,
            scope,
          },
          qty,
          { ...base, perTime: perTime || 1 },
        )
      }
      if (num(g.free_items) > 0 && num(g.free_product_id)) add(`${groupId}_fixed`, g, num(g.free_items), num(g.gift_qty_per_time))
      if (Array.isArray(g.gift_options)) {
        const qtys = p.giftOptionQtys?.[groupId] ?? []
        ;(g.gift_options as Calc[]).forEach((opt, i) => add(`${groupId}_opt${i}`, opt, (qtys[i] ?? 0) * (num(opt.qty) || 1), num(opt.qty) || num(g.gift_qty_per_time)))
      }
    }
    group(r, String(p.id), true)
    if (Array.isArray(r.extra_gifts)) (r.extra_gifts as Calc[]).forEach((g, i) => group(g, `${p.id}_eg${i}`, false))
  }

  const desired = (g: PromoGift) => Math.min(g.entitled, g.manual ?? g.entitled)
  const pooled = allocateSharedPool(gifts, meta, opts.lines ?? [], desired, (g) => g.manual !== undefined)
  for (const g of gifts) {
    const want = desired(g)
    const alloc = pooled.get(g)
    g.qty = alloc === undefined ? want : Math.min(want, alloc)
    const pool = alloc === undefined ? undefined : poolOf(g, gifts, meta)
    if (pool) g.poolKey = pool
    if (g.qty < want) g.cut = 'pool'
  }

  // Tồn quà: hàng cùng mã đang bán trong giỏ dùng trước; quà "món rẻ nhất" lấy từ chính dòng bán nên không trừ tồn.
  const stock = opts.stock ?? (() => undefined)
  const sold = new Map<string, number>()
  if (!opts.giftStockSeparate) for (const l of opts.lines ?? []) sold.set(l.sku, (sold.get(l.sku) ?? 0) + l.qty * l.unitRatio)
  const stockLeft = new Map<string, number>()
  for (const g of gifts) {
    if (g.sourceLineKey) continue
    if (!stockLeft.has(g.sku)) {
      const st = stock(g.sku)
      stockLeft.set(g.sku, st === undefined ? Number.POSITIVE_INFINITY : Math.max(0, st - (sold.get(g.sku) ?? 0)))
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

/** Kho mà suất quà tham gia: kho riêng của nó, hoặc kho chung duy nhất của giỏ (quà của chương trình khác không khai kho). */
function poolOf(g: PromoGift, gifts: readonly PromoGift[], meta: ReadonlyMap<PromoGift, PoolMeta>): string | undefined {
  const own = meta.get(g)!.ownPoolKey
  if (own) return own
  const keys = new Set(gifts.map((x) => meta.get(x)!).filter((m) => m.poolMode === 'shared' && m.ownPoolKey).map((m) => m.ownPoolKey))
  return keys.size === 1 ? [...keys][0] : undefined
}

/**
 * Chia kho quà chung (port _calculateSharedGiftPoolAllocation). Kho chung không phải một con số quà cố định: mỗi suất
 * tiêu một phần quyền lợi bán hàng — quà theo dòng tiêu số lượng + giá trị hàng kích hoạt (buyQty / giftQtyPerTime đơn
 * vị nhỏ nhất của dòng nguồn), quà theo bill tiêu một bậc doanh thu (giftThreshold). Ngân sách tiền = tổng tiền hàng
 * trước giảm. Cấp từng suất một: suất thu ngân đã sửa trước, rồi xoay vòng giữa các suất trong kho.
 * Trả về số được cấp của các suất có tham gia kho (không tham gia thì không có trong Map).
 */
function allocateSharedPool(
  gifts: readonly PromoGift[],
  meta: ReadonlyMap<PromoGift, PoolMeta>,
  lines: readonly GiftSaleLine[],
  desiredOf: (g: PromoGift) => number,
  touchedOf: (g: PromoGift) => boolean,
): Map<PromoGift, number> {
  const out = new Map<PromoGift, number>()
  const hasShared = gifts.some((g) => {
    const m = meta.get(g)!
    return m.poolMode === 'shared' && m.ownPoolKey !== ''
  })
  if (!hasShared) return out

  const basePrice = (l: GiftSaleLine) => Math.max(0, l.unitPrice / Math.max(1, l.unitRatio || 1))
  const sourceOf = (g: PromoGift, m: PoolMeta) => {
    if (g.sourceLineKey) {
      const exact = lines.find((l) => l.key === g.sourceLineKey)
      if (exact) return exact
    }
    if (m.buySku.trim()) {
      const matched = lines.filter((l) => l.sku.trim() === m.buySku.trim())
      if (matched.length === 1) return matched[0]
    }
    return undefined
  }

  let money = Math.max(0, lines.reduce((t, l) => t + l.unitPrice * l.qty, 0))
  const sourceLeft = new Map<string, number>()
  for (const l of lines) sourceLeft.set(l.key, (sourceLeft.get(l.key) ?? 0) + Math.max(0, l.qty * Math.max(1, l.unitRatio || 1)))

  type Entry = { gift: PromoGift; desired: number; allocated: number; touched: boolean; sourceKey: string; unitsPerGift: number; cost: number }
  const byPool = new Map<string, Entry[]>()
  for (const g of gifts) {
    const pool = poolOf(g, gifts, meta)
    if (!pool) continue
    const m = meta.get(g)!
    const source = sourceOf(g, m)
    const isOrder = g.scope === 'order'
    // Mua 1 tặng 1 có free_items = số lần × 1 (tổng quyền lợi), nên chi phí 1 suất tính theo một lần kích hoạt:
    // buyQty / giftQtyPerTime. Quà "món rẻ nhất" thì engine đã chia sẵn số hàng bán cho từng suất (source_sale_quantity).
    const unitsPerGift = !isOrder && source ? (m.lowest && m.sourceSaleQty > 0 ? m.sourceSaleQty / Math.max(1, g.entitled) : m.buyQty > 0 ? m.buyQty / Math.max(1, m.perTime) : 0) : 0
    const cost = isOrder ? m.threshold : unitsPerGift > 0 && source ? basePrice(source) * unitsPerGift : 0
    const entry: Entry = { gift: g, desired: desiredOf(g), allocated: 0, touched: touchedOf(g), sourceKey: source?.key ?? '', unitsPerGift, cost }
    out.set(g, 0)
    if (!byPool.has(pool)) byPool.set(pool, [])
    byPool.get(pool)!.push(entry)
  }

  const allocateOne = (e: Entry) => {
    if (e.allocated >= e.desired) return false
    if (e.sourceKey && e.unitsPerGift > 0 && (sourceLeft.get(e.sourceKey) ?? 0) + 1e-9 < e.unitsPerGift) return false
    if (e.cost > 0 && money + 1e-9 < e.cost) return false
    e.allocated += 1
    out.set(e.gift, e.allocated)
    if (e.sourceKey && e.unitsPerGift > 0) sourceLeft.set(e.sourceKey, Math.max(0, (sourceLeft.get(e.sourceKey) ?? 0) - e.unitsPerGift))
    if (e.cost > 0) money = Math.max(0, money - e.cost)
    return true
  }

  for (const entries of byPool.values()) {
    let cursor = 0
    while (entries.some((e) => e.allocated < e.desired)) {
      const touched = entries.filter((e) => e.touched && e.allocated < e.desired)
      if (touched.length) {
        let progressed = false
        for (const e of touched) if (allocateOne(e)) progressed = true
        if (progressed) continue
      }
      let progressed = false
      for (let offset = 0; offset < entries.length; offset++) {
        const e = entries[(cursor + offset) % entries.length]!
        if (allocateOne(e)) {
          cursor = (cursor + offset + 1) % entries.length
          progressed = true
          break
        }
      }
      if (!progressed) break
    }
  }
  return out
}
