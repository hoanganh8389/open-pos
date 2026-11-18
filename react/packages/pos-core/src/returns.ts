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
export function requiredGiftReturns(lines: readonly GiftRuleLine[], qty: ReadonlyMap<string, number>, promoSkus: (promotionId: number) => readonly string[] | null): Map<string, number> {
  const out = new Map<string, number>()
  const promoIds = [...new Set(lines.filter((l) => l.isGift && l.promotionId).map((l) => l.promotionId!))]
  for (const id of promoIds) {
    const skus = promoSkus(id)
    const mains = lines.filter((l) => !l.isGift && (!skus || skus.length === 0 || skus.includes(l.sku)))
    const sold = mains.reduce((t, l) => t + l.soldQty, 0)
    if (sold <= 0) continue
    const kept = mains.reduce((t, l) => t + l.soldQty - l.returnedQty - (qty.get(l.lineId) ?? 0), 0)
    const gifts = lines.filter((l) => l.isGift && l.promotionId === id)
    const giftSold = gifts.reduce((t, l) => t + l.soldQty, 0)
    const entitled = Math.floor((giftSold * Math.max(0, kept)) / sold)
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
