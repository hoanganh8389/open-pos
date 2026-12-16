export type PromoLimit = { policyKey: string; gift: { remaining: number | null }; discountQty: { remaining: number | null } }

export const asRemaining = (v: unknown): number | null => (typeof v === 'number' && Number.isFinite(v) ? Math.max(0, Math.floor(v)) : null)

/** Đọc phản hồi máy chủ (bỏ dòng hỏng); thiếu ô = không giới hạn. */
export function normalizeLimits(items: unknown): PromoLimit[] {
  if (!Array.isArray(items)) return []
  return items.flatMap((x) => {
    const o = x as { policyKey?: unknown; gift?: { remaining?: unknown }; discountQty?: { remaining?: unknown } } | null
    if (!o || typeof o.policyKey !== 'string' || !o.policyKey) return []
    return [{ policyKey: o.policyKey, gift: { remaining: asRemaining(o.gift?.remaining) }, discountQty: { remaining: asRemaining(o.discountQty?.remaining) } }]
  })
}
