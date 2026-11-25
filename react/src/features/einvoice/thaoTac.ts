// [2026-11-25 Võ Hoàng] Luật thuần của các thao tác màn "Kiểm tra gửi thuế" (hai bill khi gửi lại, nhắc bill Z) — lấy y trang cũ (đóng góp)
import { classifyReviewItem, type ItemClass } from '@tgs/pos-core'
import type { EinvoiceItem } from '@/api/einvoice'
import type { LedgerBill, ResendReview } from '@/api/einvoiceThaoTac'

/**
 * Hai bill của màn gửi lại (buildReviewBills của pos-viettel-tax.js): bill gửi thuế = mọi dòng không phải mã Z (kể cả dòng đã bỏ
 * khai); bill Z = dòng của phiếu tách riêng (khoá; tự tách hay nhân viên chuyển) + mã Z còn sót trong phiếu này (đơn cũ, "chưa tách").
 */
export type BillLine = EinvoiceItem & ItemClass & { fromSplit?: boolean; moved?: boolean }

const isZ = (l: BillLine) => !!l.is_no_tax || l.lockReason === 'z'

export function buildBills(r: ResendReview): { all: BillLine[]; taxBill: BillLine[]; promoBill: BillLine[] } {
  const ctx = { hasUnder24Main: !!r.has_under24_main, under24MainSkus: r.under24_main_skus ?? [], under24MainProductIds: r.under24_main_product_ids ?? [] }
  const seen = new Set<number>()
  const all: BillLine[] = [...(r.gift_items ?? []), ...(r.main_items ?? [])]
    .filter((it) => !seen.has(it.item_id) && !!seen.add(it.item_id))
    .map((it) => ({ ...it, ...classifyReviewItem(it, ctx) }))
  const promoBill: BillLine[] = (r.promo_split?.items ?? []).map((it) => {
    const auto = !!it.is_no_tax || !!it.is_under24_promo_danger
    return { ...it, excluded: true, lockedOff: true, lockedOn: false, lockReason: auto ? 'z' : '', fromSplit: true, moved: !auto }
  })
  // Đơn cũ: mã Z còn nằm chung phiếu này.
  for (const l of all) if (isZ(l)) promoBill.push({ ...l, fromSplit: false })
  return { all, taxBill: all.filter((l) => !isZ(l)), promoBill }
}

/** Nhắc phiếu liên quan (bill Z ↔ phiếu bán gốc), y câu của trang cũ. */
export function billPromoNote(b: Pick<LedgerBill, 'promo_split' | 'parent_sale'>): string {
  if (b.promo_split?.sale_code) return `Đơn này có phiếu khuyến mãi tách riêng: ${b.promo_split.sale_code} — hàng mã Z nằm ở phiếu đó và không lên hoá đơn thuế.`
  if (b.parent_sale?.sale_code) return `Đây là phiếu khuyến mãi (mã Z). Phiếu bán gốc là ${b.parent_sale.sale_code}.`
  return ''
}
