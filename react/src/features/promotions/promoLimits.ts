import { toVnd } from '@tgs/pos-core'
import type { LotPart } from './corePromotions'
import { pricedTotals, type PricedLine, type PricedTab } from './pricing'

// [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5 / D6 / D8) — hạn mức số lượng quà / hàng được giảm của chương trình khuyến mại (đóng góp).
// Máy chủ (module pos) trả phần còn lại của từng chương trình có hạn mức ở GET /pos/promo/limits — đã lấy số nhỏ hơn giữa mức tổng và mức
// của cửa hàng; null = không giới hạn. Sau khi Core tính khuyến mại, máy kẹp theo phần còn lại (cộng dồn mọi dòng của giỏ):
// - quà: hạ dòng quà về phần còn lại (có thể 0), tự ghi lý do hạ quà "Hết hạn mức chương trình" (giftEntitlements[].reason, NT-BH-087);
// - hàng được giảm: chỉ phần còn lại được giảm — dòng gửi `promoQty` (số đơn vị gốc được giảm), tiền giảm chia theo tỷ lệ; còn 0 thì
//   dòng không giảm, không mang chương trình.
// Chương trình không còn dòng nào trên đơn thì coi như không áp (bỏ khỏi policyRefs). Mất mạng: kẹp theo số lưu gần nhất; máy chủ nhận
// đơn gửi bù vượt mức và đánh dấu "vượt khi mất mạng". Máy bán không hiện ngân sách / giá vốn.
// [2026-12-25 Võ Hoàng] NT-BH-144 chốt 25/12 B2 (đóng góp): chương trình combo giá cố định (dòng mang `combo` của chính chương trình, kèm `amount`
// Core chia cho từng bộ) kẹp theo TRỌN BỘ — đếm theo SL thuộc bộ, bộ nào không đủ phần còn lại thì bỏ cả bộ (không giảm nửa bộ); dòng giữ
// `promoQty` = SL thuộc các bộ còn giữ, tiền giảm = phần của các bộ còn giữ, `combo` chỉ còn các bộ còn giữ (bill in đúng số bộ).

export type PromoLimit = { policyKey: string; gift: { remaining: number | null }; discountQty: { remaining: number | null } }

/** Lý do hạ quà máy tự ghi khi chương trình hết hạn mức số lượng quà. */
export const LIMIT_REASON = 'Hết hạn mức chương trình'

const asRemaining = (v: unknown): number | null => (typeof v === 'number' && Number.isFinite(v) ? Math.max(0, Math.floor(v)) : null)

/** Đọc phản hồi máy chủ (bỏ dòng hỏng); thiếu ô = không giới hạn. */
export function normalizeLimits(items: unknown): PromoLimit[] {
  if (!Array.isArray(items)) return []
  return items.flatMap((x) => {
    const o = x as { policyKey?: unknown; gift?: { remaining?: unknown }; discountQty?: { remaining?: unknown } } | null
    if (!o || typeof o.policyKey !== 'string' || !o.policyKey) return []
    return [{ policyKey: o.policyKey, gift: { remaining: asRemaining(o.gift?.remaining) }, discountQty: { remaining: asRemaining(o.discountQty?.remaining) } }]
  })
}

/** Lấy `qty` đơn vị đầu của danh sách lô được giảm (lô hạn gần trước như Core trả). */
function trimLots(lots: readonly LotPart[], qty: number): LotPart[] {
  const out: LotPart[] = []
  let left = qty
  for (const p of lots) {
    if (left <= 0) break
    const take = Math.min(p.qty, left)
    out.push({ ...p, qty: take })
    left -= take
  }
  return out
}

export type LimitResult = { priced: PricedTab; notes: string[]; dropped: string[] }

/** Kẹp hoá đơn sau khuyến mại Core theo phần còn lại của hạn mức số lượng. Không có hạn mức → giữ nguyên. */
export function applyPromoLimits(priced: PricedTab, limits: readonly PromoLimit[] | undefined): LimitResult {
  if (!limits?.length) return { priced, notes: [], dropped: [] }
  const byKey = new Map(limits.map((l) => [l.policyKey, l]))
  const usedGift = new Map<string, number>()
  const usedDisc = new Map<string, number>()
  const cutGift = new Set<string>()
  const cutDisc = new Set<string>()
  const comboKeep = comboWhole(priced.lines, byKey, usedDisc, cutDisc)
  let lines: PricedLine[] = priced.lines.map((l) => {
    const key = l.policyRef?.key
    const lim = key ? byKey.get(key) : undefined
    if (!key || !lim) return l
    const ratio = l.unitRatio > 0 ? l.unitRatio : 1
    if (l.gift && l.policyRef?.line === 'gift' && !l.gift.sourceLineId) {
      const rem = lim.gift.remaining
      if (rem === null) return l
      const used = usedGift.get(key) ?? 0
      const qty = Math.min(l.qty, Math.floor(Math.max(0, rem - used) / ratio))
      usedGift.set(key, used + qty * ratio)
      if (qty >= l.qty) return l
      cutGift.add(key)
      return { ...l, qty, gift: { ...l.gift, limitCut: true } }
    }
    const keep = !l.gift && l.policyRef?.line === 'discount' && l.promoDiscount > 0 ? comboKeep.get(key) : undefined
    if (keep && l.combo?.some((c) => c.key === key)) return keepBundles(l, key, keep)
    if (!l.gift && l.policyRef?.line === 'discount' && l.promoDiscount > 0) {
      const rem = lim.discountQty.remaining
      if (rem === null) return l
      const base = l.qty * ratio
      const used = usedDisc.get(key) ?? 0
      const allowed = Math.min(base, Math.max(0, rem - used))
      usedDisc.set(key, used + allowed)
      if (allowed >= base) return l
      cutDisc.add(key)
      if (allowed <= 0) {
        const out: PricedLine = { ...l, promoDiscount: 0 }
        delete out.policyRef
        delete out.lots
        delete out.promoQty
        return out
      }
      return {
        ...l,
        promoQty: allowed,
        // Tiền VND nguyên đồng (pos-core toVnd): tiền giảm của dòng × phần được giảm / cả dòng.
        promoDiscount: toVnd((l.promoDiscount * allowed) / base),
        ...(l.lots ? { lots: { ...l.lots, promoLots: trimLots(l.lots.promoLots, allowed) } } : {}),
      }
    }
    return l
  })
  if (!cutGift.size && !cutDisc.size) return { priced, notes: [], dropped: [] }
  // Chương trình bị kẹp mà không còn dòng nào (quà 0 + không dòng giảm) → không áp: bỏ dòng quà 0 và bản chương trình.
  const alive = new Set(lines.filter((l) => l.policyRef && l.qty > 0).map((l) => l.policyRef!.key))
  const dropped = [...new Set([...cutGift, ...cutDisc])].filter((k) => !alive.has(k))
  if (dropped.length) lines = lines.filter((l) => !(l.gift && l.policyRef && dropped.includes(l.policyRef.key)))
  const notes = [
    ...dropped.map((k) => `Chương trình ${k} hết hạn mức, không áp cho đơn này`),
    ...[...cutGift].filter((k) => !dropped.includes(k)).map((k) => `Chương trình ${k} hết hạn mức, còn tặng ${usedGift.get(k) ?? 0}`),
    ...[...cutDisc].filter((k) => !dropped.includes(k)).map((k) => `Chương trình ${k} hết hạn mức, còn giảm ${usedDisc.get(k) ?? 0} sản phẩm (phần còn lại giá thường)`),
  ]
  const policyRefs = priced.policyRefs?.filter((p) => !dropped.includes(p.key))
  const next: PricedTab = { ...priced, lines, totals: pricedTotals(lines), promoDiscount: lines.reduce((t, l) => t + l.promoDiscount, 0) }
  if (policyRefs?.length) next.policyRefs = policyRefs
  else delete next.policyRefs
  return { priced: next, notes, dropped }
}

const r4 = (n: number) => Math.round(n * 10_000) / 10_000

/**
 * Số bộ được giữ của từng chương trình combo có hạn mức SL hàng được giảm: xét bộ theo thứ tự gặp trên giỏ, mỗi bộ giữ tối đa số bộ mà SL thuộc bộ
 * (đơn vị gốc) còn nằm trong phần còn lại. Chỉ xét khi mọi bộ của chương trình có `amount` (Core mới); thiếu → kẹp theo dòng như cũ.
 */
function comboWhole(lines: readonly PricedLine[], byKey: ReadonlyMap<string, PromoLimit>, usedDisc: Map<string, number>, cutDisc: Set<string>): Map<string, Map<string, number>> {
  const out = new Map<string, Map<string, number>>()
  for (const [key, lim] of byKey) {
    const rem0 = lim.discountQty.remaining
    if (rem0 === null) continue
    const own = lines.flatMap((l) => (!l.gift && l.policyRef?.key === key && l.policyRef.line === 'discount' && l.promoDiscount > 0 ? (l.combo ?? []).filter((c) => c.key === key) : []))
    if (!own.length || own.some((c) => c.amount === undefined || c.qty === undefined)) continue
    const bundles = new Map<string, { times: number; units: number }>()
    for (const c of own) {
      const b = bundles.get(c.code) ?? { times: c.times, units: 0 }
      b.units = r4(b.units + c.qty!)
      bundles.set(c.code, b)
    }
    let rem = rem0
    const keep = new Map<string, number>()
    for (const [code, b] of bundles) {
      const per = b.units / b.times
      const k = per > 0 ? Math.min(b.times, Math.floor((rem + 1e-9) / per)) : b.times
      keep.set(code, k)
      rem = r4(rem - k * per)
      if (k < b.times) cutDisc.add(key)
    }
    usedDisc.set(key, r4(rem0 - rem))
    out.set(key, keep)
  }
  return out
}

/** Dòng combo sau khi bỏ các bộ không giữ được: tiền giảm / SL thuộc bộ / combo của các bộ còn giữ. Không còn bộ nào → dòng giá thường. */
function keepBundles(l: PricedLine, key: string, keep: ReadonlyMap<string, number>): PricedLine {
  let cut = 0
  let qty = 0
  let changed = false
  const combo: NonNullable<PricedLine['combo']> = []
  for (const c of l.combo ?? []) {
    if (c.key !== key) { combo.push(c); continue }
    const k = keep.get(c.code) ?? c.times
    if (k >= c.times) { combo.push(c); qty += c.qty ?? 0; continue }
    changed = true
    const kept = toVnd(((c.amount ?? 0) * k) / c.times)
    cut += (c.amount ?? 0) - kept
    if (k > 0) {
      const q = r4(((c.qty ?? 0) * k) / c.times)
      qty += q
      combo.push({ ...c, times: k, qty: q, amount: kept })
    }
  }
  if (!changed) return l
  const promoDiscount = Math.max(0, l.promoDiscount - cut)
  if (promoDiscount <= 0 || qty <= 0) {
    const out: PricedLine = { ...l, promoDiscount: 0 }
    delete out.policyRef
    delete out.lots
    delete out.promoQty
    delete out.combo
    return out
  }
  const out: PricedLine = { ...l, promoDiscount, promoQty: r4(qty), combo }
  if (!combo.length) delete out.combo
  return out
}

/** Câu trên giỏ cho thu ngân (null = không kẹp). */
export function promoLimitNote(notes: readonly string[]): string | null {
  return notes.length ? `${notes.join('. ')}.` : null
}

type LimitDetail = { policyKey: string; kind: 'gift' | 'discountQty'; remaining: number }

function limitDetails(details: unknown): LimitDetail[] {
  const list = Array.isArray(details) ? details : details && typeof details === 'object' ? [details] : []
  return list.flatMap((d) => {
    const o = d as { policyKey?: unknown; kind?: unknown; remaining?: unknown } | null
    if (!o || typeof o.policyKey !== 'string' || (o.kind !== 'gift' && o.kind !== 'discountQty')) return []
    return [{ policyKey: o.policyKey, kind: o.kind, remaining: asRemaining(o.remaining) ?? 0 }]
  })
}

/**
 * Máy chủ chặn đơn online vượt hạn mức số lượng (POS_PROMO_QUOTA, details `{ policyKey, kind, remaining }`) → câu tiếng Việt. null = không phải
 * lỗi hạn mức số lượng (vd lỗi hết lượt NT-BH-025 dùng cùng mã, khuôn `[{ key, quota, used }]`).
 */
export function promoLimitErrorMessage(code: string, details: unknown): string | null {
  if (code !== 'PROMO_QUOTA') return null
  const list = limitDetails(details)
  if (!list.length) return null
  const parts = list.map((d) =>
    d.remaining <= 0
      ? `chương trình ${d.policyKey} đã hết hạn mức ${d.kind === 'gift' ? 'quà tặng' : 'hàng được giảm'}`
      : `chương trình ${d.policyKey} chỉ còn ${d.kind === 'gift' ? `tặng ${d.remaining} quà` : `giảm ${d.remaining} sản phẩm`}`,
  )
  const text = parts.join('; ')
  return `${text.charAt(0).toUpperCase()}${text.slice(1)}. Máy đã tải lại hạn mức và tính lại khuyến mại — kiểm tra đơn rồi thanh toán lại.`
}

/** Lỗi máy chủ là hết hạn mức số lượng → máy tải lại hạn mức. */
export function isPromoLimitError(code: string, details: unknown): boolean {
  return code === 'PROMO_QUOTA' && limitDetails(details).length > 0
}
