import type { Bootstrap } from '@/api/types'
import { posDb } from '@/infrastructure/posDb'

type SnapshotScope = {
  branch: string | null
  user: string | null
  wordpress: string | null
}

type BootSnapshot = { day: string; data: Bootstrap }

function snapshotKey(scope: SnapshotScope): string | null {
  if (!scope.branch || (!scope.user && !scope.wordpress)) return null
  return 'bootstrapSnapshot:v2:' + JSON.stringify([scope.branch.toUpperCase(), scope.wordpress, scope.user])
}

/**
 * `shellOnly` (G9a, shop nguồn `local`): kế toán không đăng nhập được (user null) nhưng website đã nhận diện người dùng (cookie WP) →
 * vẫn lưu bản theo khoá vỏ WP, để máy mất mạng tới website vẫn mở được màn bán. Shop nguồn ketoan không truyền → như cũ.
 */
export async function saveBootSnapshot(scope: SnapshotScope, data: Bootstrap, day: string, shellOnly = false): Promise<void> {
  const key = snapshotKey(scope)
  if (!key || !(scope.user || (shellOnly && scope.wordpress)) || scope.branch?.toUpperCase() !== data.branch?.code?.toUpperCase()) return
  const snapshot = { day, data } satisfies BootSnapshot
  try {
    // The WordPress shell can identify the same operator after F5 before accounting sign-in succeeds.
    const shellKey = scope.wordpress && scope.user ? snapshotKey({ ...scope, user: null }) : null
    await posDb.transaction('rw', posDb.kv, () => posDb.kv.bulkPut([
      { key, value: snapshot },
      ...(shellKey ? [{ key: shellKey, value: snapshot }] : []),
    ]))
  } catch {
    // IndexedDB can be unavailable. Keep the online response usable.
  }
}

export async function loadBootSnapshot(scope: SnapshotScope, day: string): Promise<Bootstrap | null> {
  const hit = await readBootSnapshot(scope, day, 0)
  return hit && 'data' in hit ? hit.data : null
}

// [2026-12-26 Võ Hoàng] G9a — shop nguồn `local` mất mạng ở máy: bản khởi động lưu máy dùng được nhiều ngày có hạn (đóng góp)
/** Số ngày giữa hai ngày yyyy-mm-dd (to − from); sai khuôn → Infinity. */
export function daysBetween(from: string, to: string): number {
  const a = Date.parse(from + 'T00:00:00Z')
  const b = Date.parse(to + 'T00:00:00Z')
  return Number.isFinite(a) && Number.isFinite(b) ? Math.round((b - a) / 86_400_000) : Infinity
}

/**
 * Bản khởi động đã lưu của đúng người / cửa hàng: lưu trong `maxAgeDays` ngày tính tới `day` → { data, day, ageDays }; cũ hơn →
 * { tooOld: ngày lưu } (máy báo rõ, không bán bằng dữ liệu quá cũ); không có / lưu "ở tương lai" (đổi giờ máy) → null.
 * `maxAgeDays` = 0: chỉ bản cùng ngày (đường cũ NT-BH-077, shop nguồn ketoan).
 */
export async function readBootSnapshot(scope: SnapshotScope, day: string, maxAgeDays: number): Promise<{ data: Bootstrap; day: string; ageDays: number } | { tooOld: string } | null> {
  const key = snapshotKey(scope)
  if (!key) return null
  try {
    const row = await posDb.kv.get(key)
    const snapshot = row?.value as BootSnapshot | undefined
    if (!snapshot?.data || typeof snapshot.day !== 'string') return null
    const age = daysBetween(snapshot.day, day)
    if (age < 0 || !Number.isFinite(age)) return null
    if (age > maxAgeDays) return maxAgeDays > 0 ? { tooOld: snapshot.day } : null
    return { data: snapshot.data, day: snapshot.day, ageDays: age }
  } catch {
    return null
  }
}
