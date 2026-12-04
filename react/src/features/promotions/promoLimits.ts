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
