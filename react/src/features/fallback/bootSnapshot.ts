import type { Bootstrap } from '@/api/types'
import { posDb } from '@/core/db'

// [2026-12-01 01:25 PM Võ Hoàng] NT-BH-077 (L1) — lưu thông tin ca bán (bootstrap) xuống máy (đóng góp):
// mỗi lần tải GET /pos/bootstrap thành công thì lưu bản vào IndexedDB; tải lỗi mạng (kế toán mất, thu ngân lỡ F5) → dùng bản CÙNG
// cửa hàng, CÙNG ngày bán và bật thẳng chế độ dự phòng (bán tiếp được ngay). Khác ngày / khác cửa hàng → không dùng (báo như cũ).

const KV = 'bootstrapSnapshot'

export type BootSnapshot = { branch: string; day: string; savedAt: number; data: Bootstrap }

export async function saveBootSnapshot(data: Bootstrap, day: string, now = Date.now()): Promise<void> {
  const branch = data.branch?.code
  if (!branch) return
  try {
    await posDb.kv.put({ key: KV, value: { branch, day, savedAt: now, data } satisfies BootSnapshot })
  } catch {
    /* nuot-loi: không có IndexedDB — F5 lúc mất mạng sẽ không bán tiếp được (như cũ) */
  }
}

/** Bản lưu dùng được: cùng ngày bán, cùng cửa hàng (không biết cửa hàng của phiên → chấp nhận bản cùng ngày). */
export function usableBoot(s: BootSnapshot | null | undefined, branch: string | null | undefined, day: string): Bootstrap | null {
  if (!s || s.day !== day) return null
  if (branch && s.branch.toUpperCase() !== branch.toUpperCase()) return null
  return s.data
}

export async function loadBootSnapshot(branch: string | null | undefined, day: string): Promise<Bootstrap | null> {
  try {
    const row = await posDb.kv.get(KV)
    return usableBoot(row?.value as BootSnapshot | undefined, branch, day)
  } catch {
    return null // nuot-loi: không có IndexedDB
  }
}
