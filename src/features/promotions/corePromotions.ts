import { useQuery } from '@tanstack/react-query'
import type { LinePolicyRef, PolicyRef, PromoGift, PromoOutcome, Vnd } from '@tgs/pos-core'
import { CORE_BASE, request } from '@/api/client'
import type { Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'

// Khuyến mại do Core kế toán tính (NT-BH-003, PHASE-031 · 00 §17): máy bán chạy module kế toán thật thì không dùng luật chép của
// plugin website nữa — gửi giỏ lên POST /api/v1/policies/evaluate (chương trình bán BH12, lọc hạn mức của cửa hàng), nhận quà / tiền
// giảm kèm chương trình + bản. Kết quả đổi thành PromoOutcome để màn hình, tổng tiền, kiểm trước thanh toán dùng lại như cũ; dòng quà /
// dòng giảm mang policyRef, đơn mang policyRefs (kèm băm) để module pos và cửa nạp kiểm lại.

export type CoreEvaluate = {
  applied: { policyRef: { key: string; version: number; hash: string }; explain: string; quota?: { remaining: number } }[]
  skipped: { key: string; version?: number; reason: string }[]
  policyRefs: { key: string; version: number; hash: string; policyId: string }[]
  gifts: { sku: string; itemId?: string; qty: number; policyRef: { key: string; version: number; line: 'gift' } }[]
  discounts: { lineKey: string; sku: string; qty: number; amount: Vnd; policyRef: { key: string; version: number; line: 'discount' } }[]
}

/** Chương trình của từng dòng giảm (theo lineId) và từng suất quà (theo khoá quà). */
export type CoreRefs = { lines: Record<string, LinePolicyRef>; gifts: Record<string, LinePolicyRef>; policyRefs: PolicyRef[] }

/** Thân gọi evaluate: số lượng và đơn giá quy về đơn vị nhỏ nhất (khuôn chương trình bán khai theo đơn vị nhỏ nhất). */
export function coreEvaluateBody(tab: InvoiceTab, branchCode: string, docDate: string) {
  return {
    docDate,
    branchCode,
    channel: 'pos',
    lines: tab.lines
      .filter((l) => l.qty > 0 && !l.manualDiscount)
      .map((l) => ({ lineKey: l.lineId, sku: l.product.sku, qty: l.qty * l.ratio, price: Math.round(l.unitPrice / l.ratio) })),
  }
}

export const coreGiftKey = (key: string, sku: string) => `core:${key}:${sku}`

export function coreOutcome(r: CoreEvaluate, productBySku: (sku: string) => Product | undefined): { outcome: PromoOutcome; refs: CoreRefs } {
  const lineDiscounts: Record<string, Vnd> = {}
  const lines: Record<string, LinePolicyRef> = {}
  for (const d of r.discounts) {
    lineDiscounts[d.lineKey] = (lineDiscounts[d.lineKey] ?? 0) + d.amount
    lines[d.lineKey] = { key: d.policyRef.key, version: d.policyRef.version, line: 'discount' }
  }
  const giftRefs: Record<string, LinePolicyRef> = {}
  const gifts: PromoGift[] = r.gifts.map((g) => {
    const p = productBySku(g.sku)
    const key = coreGiftKey(g.policyRef.key, g.sku)
    giftRefs[key] = { key: g.policyRef.key, version: g.policyRef.version, line: 'gift' }
    const why = r.applied.find((a) => a.policyRef.key === g.policyRef.key)?.explain
    return {
      key, promoId: 0, promoName: why ?? g.policyRef.key, productId: 0, sku: g.sku, name: p?.name ?? g.sku,
      unitName: p?.unitName ?? '', unitRatio: 1, qty: g.qty, entitled: g.qty, scope: 'line',
    }
  })
  const outcome: PromoOutcome = {
    available: [], rows: [], selected: {}, applied: [], couponErrors: {}, linePromotions: {},
    lineDiscounts, discountTotal: Object.values(lineDiscounts).reduce((t, v) => t + v, 0), gifts,
  }
  // Chỉ gửi bản của chương trình thật sự có dòng trên đơn (khớp phiếu bán module dựng).
  const used = new Set([...Object.values(lines), ...Object.values(giftRefs)].map((x) => x.key))
  const policyRefs = r.policyRefs.filter((p) => used.has(p.key)).map(({ key, version, hash }) => ({ key, version, hash }))
  return { outcome, refs: { lines, gifts: giftRefs, policyRefs } }
}

/** Gọi Core khi giỏ đổi (khoá theo nội dung giỏ). Lỗi / mất mạng → không khuyến mại (bán giá thường), không chặn bán. */
export function useCoreEvaluate(tab: InvoiceTab, branchCode: string | undefined, docDate: string, enabled: boolean) {
  const body = branchCode ? coreEvaluateBody(tab, branchCode, docDate) : null
  return useQuery({
    queryKey: ['core-promotions', body],
    enabled: enabled && !!body && body.lines.length > 0,
    staleTime: 30_000,
    retry: false,
    queryFn: async ({ signal }) => (await request<CoreEvaluate>('/policies/evaluate', { method: 'POST', body, base: CORE_BASE, signal })).data,
  })
}
