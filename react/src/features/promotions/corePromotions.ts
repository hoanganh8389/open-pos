import { useQuery } from '@tanstack/react-query'
import type { LinePolicyRef, PolicyRef, PromoGift, PromoOutcome, Vnd } from '@tgs/pos-core'
import { CORE_BASE, request } from '@/api/client'
import { evaluateLocal, type LocalPromoData } from './localPromotions'
import type { LineCombo, Product } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { useFallback } from '@/application/fallbackStore'
import { isOfflineError, noPromo, recallPromo, rememberPromo, type EvaluatedPromo } from './offlinePromo'

// Khuyến mại do Core kế toán tính (NT-BH-003, PHASE-031 · 00 §17): máy bán chạy module kế toán thật thì không dùng luật chép của
// plugin website nữa — gửi giỏ lên POST /api/v1/policies/evaluate (chương trình bán BH12, lọc hạn mức của cửa hàng), nhận quà / tiền
// giảm kèm chương trình + bản. Kết quả đổi thành PromoOutcome để màn hình, tổng tiền, kiểm trước thanh toán dùng lại như cũ; dòng quà /
// dòng giảm mang policyRef, đơn mang policyRefs (kèm băm) để module pos và cửa nạp kiểm lại.

export type CoreEvaluate = {
  /** Tiền giảm bị kẹp trần NĐ81 (NT-BH-012). */
  capped?: { lineKey: string; key: string; before: Vnd; after: Vnd }[]
  /** NT-BH-133: `requireCustomer` = trường khách chương trình bắt buộc (BH18) — máy bán chặn thanh toán khi khách thiếu. */
  applied: { policyRef: { key: string; version: number; hash: string }; explain: string; quota?: { remaining: number }; requireCustomer?: string[]; ruleContract?: string; result?: { detail?: unknown } }[]
  skipped: { key: string; version?: number; reason: string }[]
  policyRefs: { key: string; version: number; hash: string; policyId: string }[]
  /** NT-BH-121: `z` = quà mã đã tích Z ở chương trình BH18 → tách sang bill Z (không lên hoá đơn). */
  gifts: { sku: string; itemId?: string; qty: number; z?: true; policyRef: { key: string; version: number; line: 'gift' } }[]
  // [2026-11-29 02:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-064: dòng giảm theo lô / HSD — Core trả lô được giảm (lots) và lô dự kiến cả dòng (plan) (đóng góp)
  discounts: { lineKey: string; sku: string; qty: number; amount: Vnd; lots?: LotPart[]; plan?: LotPart[]; policyRef: { key: string; version: number; line: 'discount' } }[]
  /** Chương trình quà lựa chọn chờ khách chọn quà (khuôn @2, NT-BH-049): chọn đủ `choose` món trong `options`. */
  pendingChoices?: CorePendingChoice[]
}

/** Một phần số lượng của dòng thuộc một lô (đơn vị nhỏ nhất); lô trống = phần thiếu tồn lô. */
export type LotPart = { lotNo: string; expDate: string | null; qty: number }

export type CorePendingChoice = { key: string; version: number; choose: number; times: number; options: { sku: string; qty: number }[]; problem?: string }

/** Chương trình của từng dòng giảm (theo lineId) và từng suất quà (theo khoá quà). */
export type CoreRefs = {
  lines: Record<string, LinePolicyRef>; gifts: Record<string, LinePolicyRef>; policyRefs: PolicyRef[]
  /** NT-BH-121: suất quà (khoá quà) tách sang bill Z theo chương trình. */
  zGifts?: Record<string, true>
  /** NT-BH-064: dòng giảm theo lô — lô được giảm + lô dự kiến cả dòng, gửi nguyên lên máy chủ (ghi lô trên phiếu bán). */
  lots?: Record<string, { promoLots: LotPart[]; lotPlan: LotPart[] }>
  /** NT-BH-144: bộ combo giá cố định mỗi dòng góp hàng vào (theo lineId) — in bill / truy vết; `amount` để kẹp hạn mức theo trọn bộ. */
  combos?: Record<string, PricedCombo[]>
}

/**
 * [2026-12-25 Võ Hoàng] NT-BH-144 chốt 25/12 B2: bộ combo của dòng kèm `amount` = tiền giảm Core chia vào dòng cho bộ đó (detail.bundles[].lines[].amount).
 * Dùng kẹp hạn mức theo trọn bộ; từ 26/12 gửi kèm dòng đơn (LineCombo.amount) để bill gom bộ thành một dòng giá bộ (đóng góp).
 */
export type PricedCombo = LineCombo

// [2026-12-25 Võ Hoàng] NGHIEM-THU — NT-BH-144: Core trả `applied[].result.detail.bundles` của khuôn sale.promo.combo@2 — đọc ra bộ nào, mấy bộ,
//   dòng nào góp hàng; máy bán không tự tính bộ (đóng góp)
type CoreBundle = { code?: unknown; name?: unknown; times?: unknown; lines?: { lineKey?: unknown; qty?: unknown; amount?: unknown }[] }

/** Bộ combo giá cố định theo dòng, từ các chương trình `sale.promo.combo@*` đã áp. Khuôn khác / thiếu chi tiết → rỗng. */
export function comboLinesOf(applied: CoreEvaluate['applied'], keep?: ReadonlySet<string>): Record<string, PricedCombo[]> {
  const out: Record<string, PricedCombo[]> = {}
  for (const a of applied) {
    if (!a.ruleContract?.startsWith('sale.promo.combo@') || (keep && !keep.has(a.policyRef.key))) continue
    const bundles = (a.result?.detail as { bundles?: unknown } | undefined)?.bundles
    if (!Array.isArray(bundles)) continue
    for (const b of bundles as CoreBundle[]) {
      const times = Number(b.times)
      if (typeof b.code !== 'string' || !(times >= 1) || !Array.isArray(b.lines)) continue
      const name = typeof b.name === 'string' && b.name.trim() ? b.name.trim() : b.code
      for (const l of b.lines) {
        if (typeof l.lineKey !== 'string') continue
        const qty = Number(l.qty)
        const amount = Number(l.amount)
        ;(out[l.lineKey] ??= []).push({ key: a.policyRef.key, code: b.code, name, times, ...(qty > 0 ? { qty } : {}), ...(Number.isFinite(amount) && amount >= 0 && l.amount !== undefined ? { amount } : {}) })
      }
    }
  }
  return out
}

/** Giờ / thứ của máy (thứ Hai = 1 … Chủ nhật = 7) — điều kiện khung giờ, thứ trong tuần của chương trình (NT-BH-012). */
export function promoClock(now = new Date()) {
  const d = now.getDay()
  return { time: `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`, weekday: d === 0 ? 7 : d }
}

// [2026-11-29 01:30 AM Võ Hoàng] NGHIEM-THU — NT-BH-065: gửi kênh bán đang chọn trên hoá đơn + loại kênh (online / offline) cho điều kiện kênh
// của chương trình; đổi kênh → thân đổi → khoá truy vấn đổi → tính lại (đóng góp)
export type SaleSourceKind = { code: string; kind?: 'online' | 'offline' }

/** Kênh bán của hoá đơn: kênh đã chọn, chưa chọn = kênh đầu danh sách (Gần shop); kèm loại kênh nếu bootstrap có. Không có danh sách → 'pos'. */
export function promoChannel(tab: Pick<InvoiceTab, 'saleSource'>, saleSources?: readonly SaleSourceKind[]): { channel: string; channelKind?: 'online' | 'offline' } {
  const code = tab.saleSource || saleSources?.[0]?.code
  if (!code) return { channel: 'pos' }
  const kind = saleSources?.find((s) => s.code === code)?.kind
  return kind ? { channel: code, channelKind: kind } : { channel: code }
}

/** Thân gọi evaluate: số lượng và đơn giá quy về đơn vị nhỏ nhất (khuôn chương trình bán khai theo đơn vị nhỏ nhất). */
export function coreEvaluateBody(tab: InvoiceTab, branchCode: string, docDate: string, at: { time: string; weekday: number } = promoClock(), policies?: readonly string[], saleSources?: readonly SaleSourceKind[]) {
  const c = tab.customer
  // Voucher đổi điểm không phải mã của Core (module loyalty kiểm, NT-BH-020): không gửi sang evaluate.
  const vouchers = new Set((tab.promo?.vouchers ?? []).map((v) => v.code))
  const coupons = (tab.promo?.coupons ?? []).filter((c) => !vouchers.has(c))
  return {
    docDate,
    branchCode,
    ...promoChannel(tab, saleSources),
    at,
    ...(c?.birthday || c?.memberLevel ? { customer: { ...(c.birthday ? { birthday: c.birthday } : {}), ...(c.memberLevel ? { memberLevel: c.memberLevel } : {}) } } : {}),
    ...(coupons.length ? { coupons } : {}),
    // NT-BH-049: máy bán là đơn bán lẻ; quà khách đã chọn cho chương trình quà lựa chọn.
    orderType: 'retail' as const,
    ...(tab.promo?.coreGiftChoice && Object.keys(tab.promo.coreGiftChoice).length ? { giftChoice: tab.promo.coreGiftChoice } : {}),
    // Thu ngân bỏ tick chương trình ở hộp Khuyến mãi: chỉ tính các chương trình còn tick (không gửi = Core tính mọi chương trình).
    ...(policies ? { policies: policies.map((key) => ({ key })) } : {}),
    lines: tab.lines
      .filter((l) => l.qty > 0 && !l.manualDiscount)
      .map((l) => ({ lineKey: l.lineId, sku: l.product.sku, qty: l.qty * l.ratio, price: Math.round(l.unitPrice / l.ratio) })),
  }
}

export const coreGiftKey = (key: string, sku: string) => `core:${key}:${sku}`

/** Chương trình Core đã áp lên giỏ (mã, giải thích) — khung Khuyến mãi hiện cho thu ngân (chỉ xem: Core tự áp, chứng từ ghi theo đúng kết quả này). */
export type CoreApplied = { key: string; explain: string; requireCustomer?: string[] }

export function coreOutcome(r: CoreEvaluate, productBySku: (sku: string) => Product | undefined): { outcome: PromoOutcome; refs: CoreRefs; applied: CoreApplied[] } {
  const lineDiscounts: Record<string, Vnd> = {}
  const lines: Record<string, LinePolicyRef> = {}
  const lots: NonNullable<CoreRefs['lots']> = {}
  // Một dòng nhiều chương trình: cộng tiền giảm; phiếu bán ghi chương trình giảm nhiều nhất ở dòng (chữ chốt PHASE-031 · 00 §18 mục 6).
  const best: Record<string, Vnd> = {}
  for (const d of r.discounts) {
    lineDiscounts[d.lineKey] = (lineDiscounts[d.lineKey] ?? 0) + d.amount
    if (d.amount > (best[d.lineKey] ?? -1)) {
      best[d.lineKey] = d.amount
      lines[d.lineKey] = { key: d.policyRef.key, version: d.policyRef.version, line: 'discount' }
      // Lô theo chương trình ghi trên dòng (chương trình giảm nhiều nhất).
      if (d.lots?.length && d.plan?.length) lots[d.lineKey] = { promoLots: d.lots, lotPlan: d.plan }
      else delete lots[d.lineKey]
    }
  }
// [2026-12-12 Võ Hoàng] NT-BH-121: quà Z theo chương trình BH18 — chỉ quà, thu ngân không thao tác (đóng góp)
  const zGifts: Record<string, true> = {}
  const giftRefs: Record<string, LinePolicyRef> = {}
  const gifts: PromoGift[] = r.gifts.map((g) => {
    const p = productBySku(g.sku)
    const key = coreGiftKey(g.policyRef.key, g.sku)
    giftRefs[key] = { key: g.policyRef.key, version: g.policyRef.version, line: 'gift' }
    if (g.z) zGifts[key] = true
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
  const combos = comboLinesOf(r.applied, used)
  const applied = r.applied.filter((a) => used.has(a.policyRef.key)).map((a) => ({ key: a.policyRef.key, explain: a.explain, ...(a.requireCustomer?.length ? { requireCustomer: a.requireCustomer } : {}) }))
  return { outcome, refs: { lines, gifts: giftRefs, policyRefs, ...(Object.keys(lots).length ? { lots } : {}), ...(Object.keys(zGifts).length ? { zGifts } : {}), ...(Object.keys(combos).length ? { combos } : {}) }, applied }
}

const OFFLINE_RETRY_MS = 15_000

/** Core nhận tối đa 50 chương trình trong `policies`. */
const MAX_POLICIES = 50

/**
 * Các chương trình gửi lại evaluate sau khi thu ngân bỏ tick: mọi chương trình của lần tính đầy đủ (đã áp trước, rồi bị bỏ qua — bỏ
 * một chương trình "áp riêng" thì chương trình nó chặn được áp lại) trừ chương trình bị bỏ tick. null = không bỏ gì (tính tất cả);
 * [] = bỏ hết (không gọi Core: Core coi danh sách rỗng là tính tất cả).
 */
export function coreKeysToSend(full: Pick<CoreEvaluate, 'applied' | 'skipped'> | undefined, excluded: readonly string[]): string[] | null {
  if (!excluded.length || !full) return null
  const off = new Set(excluded)
  const keys = [...new Set([...full.applied.map((a) => a.policyRef.key), ...full.skipped.map((s) => s.key)])]
  return keys.filter((k) => !off.has(k)).slice(0, MAX_POLICIES)
}

/**
 * Gọi Core khi giỏ đổi (khoá theo nội dung giỏ). [2026-12-01 01:00 PM Võ Hoàng] NT-BH-077 (L3): kết quả lưu theo giỏ; mất mạng / đang dự
 * phòng → kết quả gần nhất của đúng giỏ (offlinePromo.ts), không có thì không khuyến mại kèm `offline.source = 'none'` để giỏ báo rõ.
 */
// [2026-12-25 Võ Hoàng] G7 — `local`: shop nguồn local tính tại chỗ trên bộ chương trình đã kéo về WP (luật Core chép), không gọi kế toán (đóng góp)
export function useCoreEvaluate(tab: InvoiceTab, branchCode: string | undefined, docDate: string, enabled: boolean, policies?: readonly string[], saleSources?: readonly SaleSourceKind[], local?: LocalPromoData | null) {
  // Khoá theo phút: đổi phút là tính lại (chương trình theo khung giờ).
  const at = promoClock()
  const body = branchCode ? coreEvaluateBody(tab, branchCode, docDate, at, policies, saleSources) : null
  return useQuery<EvaluatedPromo>({
    queryKey: local === undefined ? ['core-promotions', body] : ['local-promotions-eval', local?.version ?? null, local?.availability ?? null, body],
    enabled: enabled && !!body && body.lines.length > 0 && local !== null,
    staleTime: 30_000,
    retry: false,
    // [2026-12-12 Võ Hoàng] Kết quả lấy từ bản lưu lúc mất mạng → thử lại định kỳ; có mạng lại là Core tính lại, câu báo "mất mạng" tự tắt (đóng góp)
    refetchInterval: (q) => (q.state.data?.offline ? OFFLINE_RETRY_MS : false),
    refetchOnReconnect: 'always',
    queryFn: async ({ signal }): Promise<EvaluatedPromo> => {
      const b = body as Record<string, unknown>
      if (local) return evaluateLocal(local, b)
      if (useFallback.getState().active) return (await recallPromo(b)) ?? noPromo(b)
      try {
        const data = (await request<CoreEvaluate>('/policies/evaluate', { method: 'POST', body, base: CORE_BASE, signal })).data
        void rememberPromo(b, data)
        return data
      } catch (e) {
        if (!isOfflineError(e) || signal.aborted) throw e
        return (await recallPromo(b)) ?? noPromo(b)
      }
    },
  })
}
