// Luật hoàn / đổi hàng (#22; họp kế toán 04/11 + trả lời 05/11). Máy bán xem trước và server (fake / module pos) dùng
// chung để hai bên ra cùng kết quả.
// - Hạn đổi trả là THAM SỐ (hiện 3 ngày tính theo ngày bán); quá hạn shop không tự làm được: phải có người duyệt
//   (bộ phận kinh doanh), ghi lại ai duyệt + lý do.
// - Trả ở shop khác chỉ khi CÙNG mã số thuế (không trả chéo MST: hoàn đụng tới thuế đầu ra đã kê khai của MST đó).
// - Trả hàng chính thì quà trả theo: tính lại suất quà trên phần hàng khách GIỮ; quà khách đang giữ vượt suất mới phải
//   trả lại. Khách không trả quà thì trừ tiền theo giá nào: chờ kế toán (G1) → hiện tại bắt trả quà.
// - Đổi hàng phải bằng hoặc cao hơn giá trị hàng trả (đặc biệt mới được trả tiền chênh, cần duyệt).

/** Số ngày kể từ ngày bán (yyyy-mm-dd) tới hôm nay; ngày theo lịch, không theo giờ. */
export function daysSince(businessDate: string, today: string): number {
  const a = Date.UTC(+businessDate.slice(0, 4), +businessDate.slice(5, 7) - 1, +businessDate.slice(8, 10))
  const b = Date.UTC(+today.slice(0, 4), +today.slice(5, 7) - 1, +today.slice(8, 10))
  return Math.round((b - a) / 86_400_000)
}

/** Hạn cuối được trả (ngày bán + số ngày). */
export function returnDeadline(businessDate: string, days: number): string {
  const d = new Date(Date.UTC(+businessDate.slice(0, 4), +businessDate.slice(5, 7) - 1, +businessDate.slice(8, 10)))
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

export function isReturnLate(businessDate: string, today: string, days: number): boolean {
  return daysSince(businessDate, today) > days
}

/** Cùng MST thì trả được (so chuẩn hoá: bỏ khoảng trắng, gạch). Thiếu MST một bên → không coi là cùng. */
export function sameTaxCode(a: string | null | undefined, b: string | null | undefined): boolean {
  const n = (s: string | null | undefined) => String(s ?? '').replace(/[\s-]/g, '')
  return n(a) !== '' && n(a) === n(b)
}

export type GiftRuleLine = {
  lineId: string
  sku: string
  isGift: boolean
  promotionId?: number
  /** Quà của khuyến mại Core (BH18 / BH12): mã chương trình khi không có promotionId (NT-BH-038). */
  policyKey?: string
  /** [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: khoá suất quà; `tay:<lineId>` = quà ngoài CTKM (đóng góp). */
  giftKey?: string
  /** Đã bán (ĐVT bán của dòng). */
  soldQty: number
  /** Đã hoàn ở các phiếu trước. */
  returnedQty: number
}

/**
 * Quà phải trả kèm: với mỗi chương trình có dòng quà, suất quà còn được giữ = floor(quà đã tặng × hàng chính khách giữ /
 * hàng chính đã mua) — đúng luật "mua X tặng Y lặp" (T031-RC-1: giữ 3 A của "mua 2 tặng 1" → còn 1 suất). Quà khách đang
 * giữ (sau phiếu này) vượt suất thì phần vượt phải trả. Hàng chính của chương trình: dòng không phải quà có mã nằm trong
 * `promoSkus(id)`; không biết mã (chương trình không khai) thì lấy mọi dòng không phải quà của đơn.
 *
 * Trả về lineId quà → số lượng TỐI THIỂU phải trả ở phiếu này.
 */
export function requiredGiftReturns(
  lines: readonly GiftRuleLine[],
  qty: ReadonlyMap<string, number>,
  promoSkus: (promotionId: number) => readonly string[] | null,
  policySkus: (policyKey: string) => readonly string[] | null = () => null,
): Map<string, number> {
  const out = new Map<string, number>()
  // NT-BH-038: quà khuyến mại website nhóm theo promotionId; quà khuyến mại Core (không promotionId) nhóm theo mã chương trình.
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C11, đóng góp): quà ngoài CTKM (giftKey tay:…) một nhóm cho cả đơn — hàng chính = mọi dòng không phải quà; còn giữ hàng
  // mua nào thì giữ được hết quà tay, trả hết hàng mua thì phải trả kèm hết quà tay (không chia theo tỉ lệ: quà tay không có luật suất).
  const groupOf = (l: GiftRuleLine): string | null =>
    !l.isGift ? null : l.giftKey?.startsWith('tay:') ? 't:' : l.promotionId ? `p:${l.promotionId}` : l.policyKey ? `k:${l.policyKey}` : null
  const groups = [...new Set(lines.map(groupOf).filter((g): g is string => g !== null))]
  for (const group of groups) {
    const manual = group === 't:'
    const skus = manual ? null : group.startsWith('p:') ? promoSkus(Number(group.slice(2))) : policySkus(group.slice(2))
    const mains = lines.filter((l) => !l.isGift && (!skus || skus.length === 0 || skus.includes(l.sku)))
    const sold = mains.reduce((t, l) => t + l.soldQty, 0)
    if (sold <= 0) continue
    const kept = mains.reduce((t, l) => t + l.soldQty - l.returnedQty - (qty.get(l.lineId) ?? 0), 0)
    const gifts = lines.filter((l) => groupOf(l) === group)
    const giftSold = gifts.reduce((t, l) => t + l.soldQty, 0)
    const entitled = manual ? (kept > 0 ? giftSold : 0) : Math.floor((giftSold * Math.max(0, kept)) / sold)
    let excess = gifts.reduce((t, l) => t + l.soldQty - l.returnedQty - (qty.get(l.lineId) ?? 0), 0) - entitled
    // Phần vượt dồn vào các dòng quà theo thứ tự (dòng đầu trước), không vượt số còn giữ của dòng.
    for (const g of gifts) {
      if (excess <= 0) break
      const holding = g.soldQty - g.returnedQty - (qty.get(g.lineId) ?? 0)
      const take = Math.min(holding, excess)
      if (take > 0) out.set(g.lineId, (qty.get(g.lineId) ?? 0) + take)
      excess -= take
    }
  }
  return out
}

/**
 * Mã hàng chính của một chương trình Core theo nội dung (`GET /api/v1/policies`, NT-BH-038 Q1) — cùng luật với máy chủ (module pos):
 * mua X tặng Y → mã hàng mua; chương trình bán BH12 tặng quà → `sku`; quà theo tổng đơn → `skus` (trống = cả đơn). Khác → null.
 */
export function policyMainSkus(item: { ruleContract: string; params: unknown } | undefined): string[] | null {
  if (!item || !item.params || typeof item.params !== 'object') return null
  const p = item.params as { buy?: { sku?: unknown }; sku?: unknown; skus?: unknown }
  const one = (v: unknown) => (typeof v === 'string' && v ? [v] : null)
  if (item.ruleContract.startsWith('sale.promo.buy_x_get_y@')) return one(p.buy?.sku)
  if (item.ruleContract.startsWith('sale.program.gift@')) return one(p.sku)
  if (item.ruleContract.startsWith('sale.promo.order_gift@')) {
    const skus = Array.isArray(p.skus) ? p.skus.filter((s): s is string => typeof s === 'string' && s !== '') : []
    return skus.length ? skus : null
  }
  return null
}
