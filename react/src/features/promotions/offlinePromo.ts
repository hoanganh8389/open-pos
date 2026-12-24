import { useQuery } from '@tanstack/react-query'
import { ApiError, CORE_BASE, LOCAL_SOURCE, request } from '@/api/client'
import { posDb } from '@/infrastructure/posDb'
import { posBranchScope } from '@/infrastructure/posBranchScope'
import type { CoreEvaluate } from './corePromotions'

// [2026-12-01 01:00 PM Võ Hoàng] NT-BH-077 (L3) — khuyến mại khi mất mạng theo khuôn outbox / inbox của open-silk (đóng góp):
// - Bản chiếu chính sách bán có phiên bản (GET /api/v1/policies — etag + mã / bản / băm / hiệu lực) tải khi có mạng, lưu IndexedDB.
// - Mỗi lần Core tính khuyến mại cho giỏ thành công: lưu kết quả theo NỘI DUNG giỏ (không gồm giờ:phút).
// - Mất mạng: dùng kết quả gần nhất của đúng giỏ đó nếu cùng ngày, ≤ 60 phút, chương trình đã áp còn cùng bản trong bản chiếu;
//   không có → không áp khuyến mại, báo rõ. Engine pos-core (luật chép plugin website) KHÔNG dùng cho Core (khác Rule Contract).
// Máy chủ tính lại lúc gửi bù; lệch thì đơn vẫn nhận, đánh dấu chờ duyệt (module pos NT-BH-077).

/** Nguồn khuyến mại của đơn: Core tính lúc thanh toán / kết quả lưu lúc mất mạng / không tính được. Ghi vào đơn (`offlinePromo`). */
export type PromoSource = { source: 'core' | 'cache' | 'none'; evaluatedAt?: string; policiesEtag?: string }
export type EvaluatedPromo = CoreEvaluate & { offline?: PromoSource }

/** Một chương trình trong bản chiếu (phần máy cần để kiểm kết quả lưu còn dùng được không). */
export type SnapshotPolicy = { key: string; version: number; hash: string; effectiveFrom: string | null; effectiveTo: string | null }
export type PolicySnapshot = { branch: string; day: string; etag: string; fetchedAt: number; items: SnapshotPolicy[] }
type CacheEntry = { key: string; day: string; savedAt: number; etag?: string; result: CoreEvaluate }

export const PROMO_CACHE_MAX = 200
export const PROMO_CACHE_MAX_AGE_MS = 60 * 60_000
const cacheKey = (scope: string) => 'promoCache:v2:' + scope
const snapshotKey = (scope: string) => 'policySnapshot:v2:' + scope
const promoScope = (body: Record<string, unknown>) => typeof body.branchCode === 'string' && body.branchCode.trim()
  ? posBranchScope(body.branchCode.trim()) : null

/** Khoá giỏ: thân gọi evaluate bỏ giờ:phút (`at`) — cùng hàng, kênh, khách, mã giảm giá, chương trình được tick, ngày bán. */
export function cartPromoKey(body: Record<string, unknown>): string {
  const rest = { ...body }
  delete rest.at
  return JSON.stringify(rest)
}

const caches = new Map<string, CacheEntry[]>()
const snapshots = new Map<string, PolicySnapshot>()

async function loadCache(scope: string): Promise<void> {
  if (caches.has(scope)) return
  const row = await posDb.kv.get(cacheKey(scope)).catch(() => undefined)
  if (!caches.has(scope)) caches.set(scope, Array.isArray(row?.value) ? row.value as CacheEntry[] : [])
}

/** Lưu kết quả Core vừa tính của giỏ (giữ PROMO_CACHE_MAX giỏ mới nhất, chỉ ngày bán hiện tại). */
export async function rememberPromo(body: Record<string, unknown>, result: CoreEvaluate, now = Date.now()): Promise<void> {
  const scope = promoScope(body)
  if (!scope) return
  const day = String(body.docDate ?? '')
  const key = cartPromoKey(body)
  await loadCache(scope)
  const list = (caches.get(scope) ?? []).filter((e) => e.key !== key && e.day === day)
  const snap = snapshots.get(scope)
  list.unshift({ key, day, savedAt: now, ...(snap?.day === day && snap.etag ? { etag: snap.etag } : {}), result })
  const cache = list.slice(0, PROMO_CACHE_MAX)
  caches.set(scope, cache)
  try {
    await posDb.kv.put({ key: cacheKey(scope), value: cache })
  } catch {
    /* nuot-loi: không ghi được IndexedDB — kết quả vẫn trong bộ nhớ */
  }
}

/**
 * Kết quả lưu còn dùng được: cùng ngày bán, tính chưa quá PROMO_CACHE_MAX_AGE_MS, mọi chương trình đã áp vẫn có trong bản chiếu với
 * cùng bản (bản chiếu tải sau lúc lưu — chương trình đổi bản / ngừng thì bỏ). Chưa có bản chiếu → chỉ xét ngày + tuổi.
 */
export function usableEntry(e: Pick<CacheEntry, 'day' | 'savedAt' | 'result'>, day: string, now: number, snapshot: PolicySnapshot | null): boolean {
  if (e.day !== day || now - e.savedAt > PROMO_CACHE_MAX_AGE_MS || now < e.savedAt) return false
  if (!snapshot || snapshot.day !== day) return true
  return e.result.policyRefs.every((r) => snapshot.items.some((p) => p.key === r.key && p.version === r.version && (!p.hash || !r.hash || p.hash === r.hash)))
}

/** Kết quả gần nhất của đúng giỏ (mất mạng), kèm nguồn; null = không có / không dùng được. */
export async function recallPromo(body: Record<string, unknown>, now = Date.now(), local = LOCAL_SOURCE): Promise<EvaluatedPromo | null> {
  // [2026-12-24 Võ Hoàng] G5 — nguồn `local` (chốt 24/12 ý 2): kế toán không trả lời thì bán KHÔNG khuyến mại, không dùng kết quả cũ (đóng góp)
  if (local) return null
  const day = String(body.docDate ?? '')
  const key = cartPromoKey(body)
  const scope = promoScope(body)
  if (!scope) return null
  await loadCache(scope)
  const hit = caches.get(scope)?.find((e) => e.key === key)
  if (!hit || !usableEntry(hit, day, now, await loadSnapshot(scope, day))) return null
  return { ...hit.result, offline: { source: 'cache', evaluatedAt: new Date(hit.savedAt).toISOString(), ...(hit.etag ? { policiesEtag: hit.etag } : {}) } }
}

/** Không tính được khuyến mại (mất mạng, giỏ chưa có kết quả lưu): không áp gì. */
export function noPromo(body?: Record<string, unknown>): EvaluatedPromo {
  const scope = body && promoScope(body)
  const snapshot = scope ? snapshots.get(scope) : undefined
  const etag = snapshot?.day === body?.docDate ? snapshot?.etag : undefined
  return { applied: [], skipped: [], policyRefs: [], gifts: [], discounts: [], offline: { source: 'none', ...(etag ? { policiesEtag: etag } : {}) } }
}

/** Lỗi mạng / máy chủ tạm thời (không phải Core trả lời "sai"): dùng kết quả lưu. */
export const isOfflineError = (e: unknown) => !(e instanceof ApiError) || e.retryable || e.status === 401

async function loadSnapshot(scope: string, day: string): Promise<PolicySnapshot | null> {
  const existing = snapshots.get(scope)
  if (existing) return existing.day === day ? existing : null
  const row = await posDb.kv.get(snapshotKey(scope)).catch(() => undefined)
  const current = snapshots.get(scope) ?? row?.value as PolicySnapshot | undefined
  if (current) snapshots.set(scope, current)
  return current?.day === day ? current : null
}

type PolicyList = { asOf: string; etag: string; items: { policyKey: string; version: number; contentHash: string; effectiveFrom: string | null; effectiveTo: string | null }[] }

/** Tải bản chiếu chính sách bán của cửa hàng (có mạng) và lưu; mất mạng → bản đã lưu. */
export async function refreshPolicySnapshot(branch: string, day: string, now = Date.now()): Promise<PolicySnapshot | null> {
  const scope = posBranchScope(branch)
  if (!scope) return null
  try {
    const { data } = await request<PolicyList>('/policies', { query: { domain: 'sale', branch, at: day }, base: CORE_BASE })
    const snap = { branch, day, etag: data.etag, fetchedAt: now, items: data.items.map((p) => ({ key: p.policyKey, version: p.version, hash: p.contentHash, effectiveFrom: p.effectiveFrom, effectiveTo: p.effectiveTo })) }
    if ((snapshots.get(scope)?.fetchedAt ?? -Infinity) > now) return snap
    snapshots.set(scope, snap)
    try {
      await posDb.kv.put({ key: snapshotKey(scope), value: snap })
    } catch {
      /* nuot-loi: không ghi được IndexedDB */
    }
    return snap
  } catch {
    return loadSnapshot(scope, day)
  }
}

/** Bản chiếu chính sách: tải khi mở màn bán và 10 phút một lần (máy nối kế toán). */
export function usePolicySnapshot(branch: string | undefined, day: string, enabled: boolean) {
  return useQuery({
    queryKey: ['policy-snapshot', posBranchScope(branch ?? null), day],
    enabled: enabled && !!branch,
    refetchInterval: 10 * 60_000,
    staleTime: 10 * 60_000,
    retry: false,
    queryFn: () => refreshPolicySnapshot(branch!, day),
  })
}

/** Câu báo trên giỏ khi khuyến mại không do Core tính ngay lúc này. */
export function offlinePromoNote(s: PromoSource | undefined, local = LOCAL_SOURCE): string | null {
  if (!s || s.source === 'core') return null
  if (s.source === 'none' && local) return 'Kế toán không trả lời: đơn bán KHÔNG khuyến mại (giá thường, không quà) — cửa hàng đang bán độc lập, đơn ghi ở website.'
  if (s.source === 'none') return 'Mất mạng: chưa tính được khuyến mại cho giỏ này — bán giá thường (không quà).'
  const t = s.evaluatedAt ? new Date(s.evaluatedAt) : null
  const hhmm = t ? `${String(t.getHours()).padStart(2, '0')}:${String(t.getMinutes()).padStart(2, '0')}` : ''
  return `Khuyến mại theo kết quả tính lúc ${hhmm} (mất mạng) — kế toán kiểm lại khi gửi bù.`
}

/** Cho test: xoá bộ nhớ trong phiên. */
export function resetOfflinePromoMemory() {
  caches.clear()
  snapshots.clear()
}
