import { isRejectedResponse } from '@/api/client'
import type { CatalogSnapshot } from '@/api/types'
import type { PosDb } from '@/infrastructure/posDb'

// Danh mục lưu trên máy (docs 07 §3, D5): mở màn bán hàng là có danh mục ngay, mất mạng / kế toán hỏng vẫn
// tìm được hàng (chế độ dự phòng, docs 16 §3.3). Chỉ tải lại khi phiên bản bootstrap báo khác bản đang lưu.
// TODO: khi API thật có /pos/catalog/changes thì kéo phần thay đổi thay vì tải lại cả danh mục.

const storageKey = (scope: string) => 'catalog.snapshot:v2:' + scope

type Stored = CatalogSnapshot & { savedAt: number }

/**
 * network: vừa tải từ server; cache: bản lưu đúng phiên bản; stale: bản lưu cũ vì không tải được.
 * rejected (G1): bản mới kế toán gửi bị lớp kiểm từ chối (mã POS-API-…) — đang bán theo bản lưu, màn bán báo rõ.
 */
export type CatalogResult = CatalogSnapshot & { source: 'network' | 'cache' | 'stale'; savedAt: number; rejected?: string }

export async function readCatalog(db: PosDb, scope: string): Promise<Stored | null> {
  const row = await db.kv.get(storageKey(scope))
  return (row?.value as Stored | undefined) ?? null
}

/**
 * knownVersion: phiên bản danh mục bootstrap báo; undefined khi bootstrap chưa có (đang tải / mất mạng) —
 * khi đó có bản lưu thì dùng luôn, chưa có mới tải.
 */
export async function loadCatalog(
  db: PosDb,
  scope: string,
  knownVersion: string | undefined,
  fetchSnapshot: () => Promise<CatalogSnapshot>,
  now: () => number = Date.now,
  signal?: AbortSignal,
): Promise<CatalogResult> {
  let cached: Stored | null = null
  try {
    cached = await readCatalog(db, scope)
  } catch {
    // IndexedDB bị chặn: coi như chưa có bản lưu.
  }
  // Bản lưu trước khi có ô Biến thể / Gửi lên thuế (mã số cha – con, 10/11) thì tải lại dù cùng phiên bản: thiếu ô thì
  // hàng Nội bộ bị tính giá thường và bill Z tách sai. Tải không được thì vẫn dùng tạm (stale).
  signal?.throwIfAborted()
  const key = storageKey(scope)
  const shapeOk = !cached || cached.items.length === 0 || 'sendTax' in cached.items[0]!
  if (cached && shapeOk && knownVersion === undefined) return { ...cached, source: 'cache' }
  if (cached && shapeOk && cached.version === knownVersion) {
    // [2026-12-12 Võ Hoàng] Máy chủ vừa xác nhận bản lưu còn đúng phiên bản → ghi giờ đồng bộ (savedAt = lần cuối khớp máy chủ),
    // để dòng báo mất mạng hiện giờ đồng bộ gần nhất chứ không phải ngày danh mục đổi lần cuối (đóng góp)
    const synced: Stored = { ...cached, savedAt: now() }
    await db.kv.put({ key, value: synced }).catch(() => undefined)
    return { ...synced, source: 'cache' }
  }
  try {
    const fresh = await fetchSnapshot()
    signal?.throwIfAborted()
    // [2026-12-23] G1 (T2 "danh mục rỗng"): đang có bản lưu có hàng mà kế toán trả danh mục rỗng → không ghi đè, bán theo bản lưu.
    if (cached && cached.items.length > 0 && fresh.items.length === 0) return { ...cached, source: 'stale', rejected: 'POS-API-IMPLAUSIBLE' }
    const stored: Stored = { ...fresh, savedAt: now() }
    await db.kv.put({ key, value: stored }).catch(() => undefined)
    return { ...stored, source: 'network' }
  } catch (err) {
    signal?.throwIfAborted()
    // G1: phản hồi bị lớp kiểm api/inbound từ chối thì cũng như mất mạng — giữ bản lưu tốt gần nhất, không ghi gì.
    if (cached) return { ...cached, source: 'stale', ...(isRejectedResponse(err) ? { rejected: (err as { code: string }).code } : {}) }
    throw err
  }
}

export async function invalidateStoredCatalog(db: PosDb, scope: string): Promise<void> {
  await db.transaction('rw', db.kv, async () => {
    const cached = await readCatalog(db, scope)
    if (cached) await db.kv.put({ key: storageKey(scope), value: { ...cached, version: '' } })
  }).catch(() => undefined)
}
