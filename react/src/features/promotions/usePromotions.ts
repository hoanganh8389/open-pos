import { useEffect, useMemo } from 'react'
import type { CoreApplied } from './corePromotions'
import { computePromotions, policyRefsOf, type PromoOutcome } from '@tgs/pos-core'
import { usePromoLimits, usePromotionCatalog, useStock } from '@/api/hooks'
import { useBootstrap, useGiftZ } from '@/application/useBootstrap'
import type { Product, PromotionCatalog } from '@/api/types'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { priceTab, promoCartLines, withLoyaltyVoucher, type PricedTab } from './pricing'
import { buildPromoLookups, promoId, promoNow } from './promoLookups'
import { KETOAN_MODULE, LOCAL_SOURCE } from '@/api/client'
import { LOCAL_PROMO_MISSING, useLocalPromoDefs } from './localPromotions'
import { localBusinessDate } from '@/features/checkout/checkout'
import { coreKeysToSend, coreOutcome, useCoreEvaluate, type CoreEvaluate } from './corePromotions'
import { offlinePromoNote, usePolicySnapshot, type EvaluatedPromo } from './offlinePromo'
import { applyPromoLimits, promoLimitNote } from './promoLimits'

// Khuyến mãi của hoá đơn đang mở: tính lại mỗi khi giỏ / khách / lựa chọn đổi (engine chạy ngay trên máy, D14).
// Giỏ đổi → máy tự tick chương trình đổi giá như POS cũ, rồi lưu lựa chọn vào tab (gửi kèm đơn để server tính lại).

/** Mã quà khai trong luật — cần tồn của chúng để kẹp suất quà. */
function giftSkus(catalog: PromotionCatalog | undefined): string[] {
  const out = new Set<string>()
  for (const p of catalog?.policies ?? []) {
    for (const r of p.rules) {
      for (const g of Array.isArray(r.gift_options) ? r.gift_options : []) if (g && typeof g === 'object' && 'sku' in g) out.add(String(g.sku))
      const get = r.get as { sku?: unknown } | undefined
      if (get?.sku) out.add(String(get.sku))
    }
  }
  return [...out]
}

/** coreApplied: máy nối kế toán — các chương trình Core đã áp (khung Khuyến mãi liệt kê; không có ô chọn). */
/** core: máy nối kế toán — lần tính đầy đủ (mọi chương trình), lần tính đang dùng (sau khi bỏ tick) và các chương trình bị bỏ tick (hộp Khuyến mãi). */
export type CoreState = { full?: CoreEvaluate; current?: CoreEvaluate; excluded: string[] }
/** offlineNote (NT-BH-077): câu báo trên giỏ khi khuyến mại lấy từ kết quả lưu lúc mất mạng / không tính được. */
/** [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088: limitNote — câu báo chương trình hết hạn mức số lượng (còn tặng / còn giảm bao nhiêu) (đóng góp). */
export type TabPromotionState = { outcome: PromoOutcome | null; priced: PricedTab; loading: boolean; coreApplied?: CoreApplied[]; core?: CoreState; offlineNote?: string | null; limitNote?: string | null }

const NO_PROMOTIONS: CoreEvaluate = { applied: [], skipped: [], policyRefs: [], gifts: [], discounts: [] }

export function useTabPromotions(tab: InvoiceTab, products: readonly Product[] | undefined): TabPromotionState {
  // Máy chạy module kế toán thật: khuyến mại do Core tính theo Chương trình bán BH12 (NT-BH-003), không dùng luật chép của website.
  const boot = useBootstrap()
  const bySkuCore = useMemo(() => new Map((products ?? []).map((p) => [p.sku, p])), [products])
  // NT-BH-065: kênh bán + loại kênh (bootstrap) cho điều kiện kênh của chương trình; đổi kênh trên hoá đơn → tính lại.
  // [2026-12-25 Võ Hoàng] G7 — shop nguồn `local`: tính tại chỗ trên chương trình BH18 đã kéo về WP (null = đang tải bộ chương trình) (đóng góp)
  const localDefs = useLocalPromoDefs(boot.data?.branch.code, KETOAN_MODULE && LOCAL_SOURCE)
  const local = LOCAL_SOURCE ? (localDefs.data ?? null) : undefined
  const full = useCoreEvaluate(tab, boot.data?.branch.code, localBusinessDate(), KETOAN_MODULE, undefined, boot.data?.saleSources, local)
  // NT-BH-077 (L3): bản chiếu chính sách bán có phiên bản (kiểm kết quả lưu lúc mất mạng còn cùng bản). Shop local không cần (không gọi Core).
  usePolicySnapshot(boot.data?.branch.code, localBusinessDate(), KETOAN_MODULE && !LOCAL_SOURCE)
  // Thu ngân bỏ tick chương trình ở hộp Khuyến mãi → gọi lại Core chỉ với chương trình còn tick (Core vẫn là bên tính tiền).
  const excluded = useMemo(() => tab.promo?.coreExcluded ?? [], [tab.promo?.coreExcluded])
  const keys = coreKeysToSend(full.data, excluded)
  const filtered = useCoreEvaluate(tab, boot.data?.branch.code, localBusinessDate(), KETOAN_MODULE && !!keys?.length, keys ?? undefined, boot.data?.saleSources, local)
  const current: EvaluatedPromo | undefined = keys === null ? full.data : keys.length ? filtered.data : NO_PROMOTIONS
  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D5 / D6 / D8): phần còn lại của hạn mức SL quà / hàng được giảm; mất mạng dùng số đã biết (đóng góp).
  const giftZ = useGiftZ()
  const limits = usePromoLimits(boot.data?.branch.code, KETOAN_MODULE).data
  const corePriced = useMemo(() => {
    if (!KETOAN_MODULE) return null
    const c = current ? coreOutcome(current, (sku) => bySkuCore.get(sku)) : null
    // [2026-12-12 Võ Hoàng] NT-BH-121: công tắc tắt (Ớt Chuông) → không tách quà Z dù chương trình có mã Z (đóng góp)
    if (c && !giftZ) delete c.refs.zGifts
    let priced = priceTab(tab, c?.outcome ?? null, (sku) => bySkuCore.get(sku), c?.refs)
    // NT-BH-088: kẹp theo hạn mức số lượng sau khi Core tính (trước voucher đổi điểm — voucher chia theo tiền sau khuyến mại).
    const limited = applyPromoLimits(priced, limits)
    priced = limited.priced
    // NT-BH-077: nguồn khuyến mại (kết quả lưu / không tính được lúc mất mạng) đi theo đơn.
    if (current?.offline) priced = { ...priced, offlinePromo: current.offline }
    // Voucher đổi điểm (NT-BH-020 bước 2): Core không biết mã này — máy trừ sau khuyến mại Core, máy chủ kiểm và chia lại.
    let voucherError: Record<string, string> = {}
    const v = (tab.promo?.vouchers ?? []).find((x) => tab.promo?.coupons.includes(x.code))
    if (v) {
      const r = withLoyaltyVoucher(priced, v, tab.customer?.id)
      priced = r.priced
      if (r.error) voucherError = { [v.code]: r.error }
    }
    const outcome = c?.outcome ? { ...c.outcome, couponErrors: { ...c.outcome.couponErrors, ...voucherError } } : null
    const coreApplied = (c?.applied ?? []).filter((a) => !limited.dropped.includes(a.key))
    return { outcome, priced, coreApplied, offlineNote: offlinePromoNote(current?.offline), limitNote: promoLimitNote(limited.notes) }
  }, [current, tab, bySkuCore, limits, giftZ])
  const legacy = useLegacyTabPromotions(tab, products, !KETOAN_MODULE)
  if (corePriced) {
    const loading = full.isFetching || (!!keys?.length && filtered.isFetching) || (LOCAL_SOURCE && localDefs.isPending && !!boot.data)
    // G7: shop local chưa tải được bộ chương trình (website lỗi, máy chưa lưu bản nào) → báo rõ, bán giá thường.
    const offlineNote = LOCAL_SOURCE && localDefs.isError && !localDefs.data ? LOCAL_PROMO_MISSING : corePriced.offlineNote
    return { ...corePriced, offlineNote, loading, core: { ...(full.data ? { full: full.data } : {}), ...(current ? { current } : {}), excluded } }
  }
  return legacy
}

/** Luật chép của plugin website (máy chạy dữ liệu giả / website). */
function useLegacyTabPromotions(tab: InvoiceTab, products: readonly Product[] | undefined, enabled: boolean): TabPromotionState {
  const boot = useBootstrap()
  const catalog = usePromotionCatalog(boot.data?.promotionsVersion, enabled)
  const setPromotions = useCart((s) => s.setPromotions)
  const setGiftQty = useCart((s) => s.setGiftQty)
  const skus = useMemo(() => [...new Set([...tab.lines.map((l) => l.product.sku), ...giftSkus(catalog.data)])], [tab.lines, catalog.data])
  const stock = useStock(skus)
  const bySku = useMemo(() => new Map((products ?? []).map((p) => [p.sku, p])), [products])

  const cartSig = useMemo(
    () => JSON.stringify([tab.lines.map((l) => [l.product.sku, l.unit, l.qty, l.unitPrice, !!l.manualDiscount]), tab.customer?.id ?? '']),
    [tab.lines, tab.customer],
  )

  const outcome = useMemo(() => {
    // Chưa có tồn thì chưa tính: tồn quà coi như 0 sẽ báo "hết quà" oan rồi mới hiện lại.
    if (!enabled || !catalog.data || !products || tab.lines.length === 0 || !stock.data) return null
    const stockOf = (sku: string) => stock.data?.find((s) => s.sku === sku)?.available
    const c = tab.customer
    return computePromotions({
      policies: catalog.data.policies,
      lookups: buildPromoLookups(products, catalog.data, stockOf),
      now: promoNow(),
      storeId: 2,
      ...(c?.id ? { customer: { id: promoId(c.id), birthday: c.birthday ?? null, memberLevel: c.memberLevel ?? null } } : {}),
      lines: promoCartLines(tab),
      selected: tab.promo?.selected ?? {},
      coupons: tab.promo?.coupons ?? [],
      ...(tab.promo?.vouchers ? { vouchers: tab.promo.vouchers } : {}),
      ...(c?.id ? { customerRef: c.id } : {}),
      autoSelect: tab.promo?.cartSig !== cartSig,
      stock: stockOf,
      ...(tab.giftQty ? { giftQty: tab.giftQty } : {}),
    })
  }, [enabled, catalog.data, products, tab, stock.data, cartSig])

  // Lưu lựa chọn sau khi máy tự tick / chuẩn hoá (đơn gửi đi đúng lựa chọn đang hiển thị).
  useEffect(() => {
    if (!outcome) return
    setPromotions(tab.id, {
      selected: { ...outcome.selected },
      coupons: tab.promo?.coupons ?? [],
      cartSig,
      ...(tab.promo?.vouchers ? { vouchers: tab.promo.vouchers } : {}),
    })
  }, [outcome, tab.id, tab.promo?.coupons, tab.promo?.vouchers, cartSig, setPromotions])

  // Mức chương trình tụt (bớt hàng mua) thì hạ hẳn số sửa tay về mức đó, để khi mức nới ra không tự bật lại số cũ
  // (_clampGiftQtyToPolicy của POS cũ).
  useEffect(() => {
    if (!outcome || !tab.giftQty) return
    for (const g of outcome.gifts) if (g.manual !== undefined && g.manual > g.entitled) setGiftQty(tab.id, g.key, g.entitled)
  }, [outcome, tab.id, tab.giftQty, setGiftQty])

  const priced = useMemo(() => {
    const p = priceTab(tab, outcome, (sku) => bySku.get(sku))
    // Bản chính sách đã dùng (PHASE-031): khoá + số bản + băm từ phong bì của từng chương trình đã áp.
    const ids = (outcome?.applied ?? []).filter((a) => !a.calculated_result.loyalty_voucher).map((a) => a.id)
    const refs = policyRefsOf(ids, catalog.data?.policies ?? [])
    return refs.length ? { ...p, policyRefs: refs } : p
  }, [tab, outcome, bySku, catalog.data])
  return { outcome, priced, loading: catalog.isPending || (tab.lines.length > 0 && !stock.data) }
}
