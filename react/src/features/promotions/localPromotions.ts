// [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ cho shop nguồn `local`: luật Core (pos-core promo-core) chạy ngay trên máy bán (đóng góp)
import { useQuery } from '@tanstack/react-query'
import { evaluateLocalPolicies, fillClasses, fillLots, type ClassLookup, type LocalEvaluateRequest, type LocalPolicyDef, type LotRow } from '@tgs/pos-core'
import { request } from '@/api/client'
import type { CoreEvaluate } from './corePromotions'

/**
 * Shop nguồn `local` (G7, quyết định anh Hoàng 25/12): chương trình BH18 đã phát hành được cầu nối kéo về bảng mạng WP 5 phút / lần;
 * máy bán đọc GET /tgs-pos/v1/pos/promotions rồi tính bằng bản chép NGUYÊN VĂN luật Core (evaluateLocalPolicies) — không gọi
 * POST /policies/evaluate của kế toán. Tắt kế toán vẫn có khuyến mại. Kết quả cùng khuôn Core trả nên phần còn lại của màn bán
 * (coreOutcome → priceTab → hạn mức) dùng y như cũ; WP tính lại bằng bản PHP khi nhận đơn.
 * Bộ chương trình lưu ở máy (localStorage) để mở lại máy lúc WP chậm vẫn có; WP trả bản mới thì thay.
 */

export type LocalPromoData = {
  items: LocalPolicyDef[]
  /** Hạn mức chương trình bán BH12 của shop (như programAvailability của Core). */
  availability: Record<string, { skip?: string; info?: Record<string, unknown> }>
  version: string
  branch?: string
  today?: string
  syncedAt?: string | null
  /** [2026-12-30] Mã → { nhóm kèm cha, nhãn } cho chương trình phạm vi nhóm / nhãn; null = không cần hoặc website chưa kéo (bỏ qua chương trình đó). */
  classes?: ClassLookup | null
  /** [2026-12-30] Lô còn tồn của shop (hạn sớm trước) cho chương trình lọc lô / HSD; null = không cần hoặc chưa kéo. */
  lots?: LotRow[] | null
}

function normClasses(v: unknown): ClassLookup | null {
  if (!v || typeof v !== 'object' || Array.isArray(v)) return null
  const out: ClassLookup = {}
  for (const [sku, x] of Object.entries(v as Record<string, unknown>)) {
    const o = x as { g?: unknown; b?: unknown } | null
    if (!o || !Array.isArray(o.g)) continue
    out[sku] = { g: o.g.filter((c): c is string => typeof c === 'string'), b: typeof o.b === 'string' ? o.b : null }
  }
  return out
}

function normLots(v: unknown): LotRow[] | null {
  if (!Array.isArray(v)) return null
  return v.filter((x): x is LotRow => !!x && typeof x === 'object' && typeof (x as LotRow).sku === 'string' && typeof (x as LotRow).lotNo === 'string' && Number.isFinite(Number((x as LotRow).qty)))
    .map((x) => ({ sku: x.sku, lotNo: x.lotNo, expDate: typeof x.expDate === 'string' ? x.expDate : null, qty: Number(x.qty) }))
}

const STORE_KEY = 'tgs-pos-local-promotions'

export const LOCAL_PROMO_MISSING = 'Chưa tải được chương trình khuyến mại từ website: đơn bán KHÔNG khuyến mại (giá thường, không quà).'

export function normalizeLocalPromo(raw: unknown): LocalPromoData | null {
  if (!raw || typeof raw !== 'object') return null
  const r = raw as Record<string, unknown>
  if (!Array.isArray(r.items)) return null
  const av = r.availability && typeof r.availability === 'object' && !Array.isArray(r.availability) ? (r.availability as LocalPromoData['availability']) : {}
  return {
    items: r.items as LocalPolicyDef[], availability: av, version: typeof r.version === 'string' ? r.version : '',
    ...(typeof r.branch === 'string' ? { branch: r.branch } : {}), ...(typeof r.today === 'string' ? { today: r.today } : {}),
    syncedAt: typeof r.syncedAt === 'string' ? r.syncedAt : null,
    ...('classes' in r ? { classes: normClasses(r.classes) } : {}), ...('lots' in r ? { lots: normLots(r.lots) } : {}),
  }
}

function saveLocal(branch: string, d: LocalPromoData) {
  try { localStorage.setItem(`${STORE_KEY}:${branch}`, JSON.stringify(d)) } catch { /* đầy bộ nhớ: bỏ qua */ }
}

export function loadLocalPromo(branch: string): LocalPromoData | null {
  try { return normalizeLocalPromo(JSON.parse(localStorage.getItem(`${STORE_KEY}:${branch}`) ?? 'null')) } catch { return null }
}

export async function fetchLocalPromo(branch: string, signal?: AbortSignal): Promise<LocalPromoData> {
  try {
    const d = normalizeLocalPromo((await request<unknown>('/pos/promotions', { query: { branch }, signal })).data)
    if (!d) throw new Error('GET /pos/promotions trả sai khuôn')
    saveLocal(branch, d)
    return d
  } catch (e) {
    const saved = signal?.aborted ? null : loadLocalPromo(branch)
    if (saved) return saved
    throw e
  }
}

/** Bộ chương trình của shop local; làm mới 5 phút / lần (cùng nhịp cầu nối kéo). */
export function useLocalPromoDefs(branch: string | undefined, enabled: boolean) {
  return useQuery({
    queryKey: ['local-promotions', branch],
    queryFn: ({ signal }) => fetchLocalPromo(branch as string, signal),
    enabled: enabled && !!branch,
    staleTime: 60_000,
    refetchInterval: 5 * 60_000,
    retry: false,
  })
}

/**
 * Tính khuyến mại tại chỗ: thân giống hệt thân gửi Core (coreEvaluateBody), kết quả cùng khuôn CoreEvaluate.
 * [2026-12-30] Có nhóm / nhãn / lô website đã kéo → điền dòng như withClasses / withLots của Core (WP kiểm đơn bằng cùng dữ liệu).
 */
export function evaluateLocal(data: LocalPromoData, body: Record<string, unknown>): CoreEvaluate {
  const req = body as unknown as LocalEvaluateRequest
  const classes = data.classes
  const lots = data.lots
  const r = evaluateLocalPolicies(data.items, req, {
    availability: (def) => data.availability[def.policyKey] ?? {},
    ...(classes ? { withClasses: (ls) => fillClasses(ls, classes) } : {}),
    ...(lots ? { withLots: (ls) => fillLots(ls, req.branchCode, lots) } : {}),
  })
  return r as unknown as CoreEvaluate
}
