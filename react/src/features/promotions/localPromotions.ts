// [2026-12-25 Võ Hoàng] G7 — khuyến mãi tại chỗ cho shop nguồn `local`: luật Core (pos-core promo-core) chạy ngay trên máy bán (đóng góp)
import { useQuery } from '@tanstack/react-query'
import { evaluateLocalPolicies, type LocalEvaluateRequest, type LocalPolicyDef } from '@tgs/pos-core'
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

/** Tính khuyến mại tại chỗ: thân giống hệt thân gửi Core (coreEvaluateBody), kết quả cùng khuôn CoreEvaluate. */
export function evaluateLocal(data: LocalPromoData, body: Record<string, unknown>): CoreEvaluate {
  const r = evaluateLocalPolicies(data.items, body as unknown as LocalEvaluateRequest, {
    availability: (def) => data.availability[def.policyKey] ?? {},
  })
  return r as unknown as CoreEvaluate
}
