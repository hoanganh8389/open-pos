// Hạn mức lượt khuyến mại theo cửa hàng (kế toán NT-BH-025): chương trình hết lượt thì máy chủ không nhận đơn còn áp chương trình đó
// (POS_PROMO_QUOTA → mã PROMO_QUOTA). Máy hỏi lượt còn TRƯỚC khi thanh toán để thu ngân bỏ khuyến mại đó sớm; mất mạng / lỗi thì
// không chặn (máy chủ kiểm lần cuối lúc nhận đơn, đơn mất mạng gửi bù vẫn được nhận).

export type PromoQuota = { key: string; quota: number; used: number; left: number }
type QuotaShort = { key: string; quota: number; used: number }

/** Chương trình của đơn đã hết lượt ở cửa hàng. */
export function exhaustedPromos(keys: readonly string[], items: readonly PromoQuota[]): PromoQuota[] {
  const want = new Set(keys)
  return items.filter((i) => want.has(i.key) && i.left <= 0)
}

/** Câu cho thu ngân: "Khuyến mại KM-BAC đã hết lượt ở cửa hàng (đã dùng 2/2). Bỏ khuyến mại đó khỏi đơn rồi thanh toán lại." */
export function promoQuotaMessage(list: readonly QuotaShort[]): string {
  const parts = list.map((x) => `${x.key} (đã dùng ${x.used}/${x.quota})`)
  return `Khuyến mại ${parts.join(', ')} đã hết lượt ở cửa hàng. Bỏ khuyến mại đó khỏi đơn (hoặc chọn khuyến mại khác) rồi thanh toán lại.`
}

/**
 * Hỏi lượt còn của các chương trình trong đơn (`policyRefs`). Trả câu chặn khi có chương trình hết lượt; null khi còn lượt, đơn không có
 * chương trình, hoặc không hỏi được (mất mạng, máy chủ chưa có hạn mức) — không chặn bán vì lỗi mạng.
 */
export async function checkPromoQuota(keys: readonly string[], fetchQuota: (keys: string[]) => Promise<{ items: PromoQuota[] }>): Promise<string | null> {
  const list = [...new Set(keys)].filter(Boolean)
  if (!list.length) return null
  try {
    const out = exhaustedPromos(list, (await fetchQuota(list)).items ?? [])
    return out.length ? promoQuotaMessage(out) : null
  } catch {
    return null
  }
}
