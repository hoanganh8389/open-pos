// [2027-01-02 Võ Hoàng] G11 — đồng bộ máy ↔ WP: kéo dữ liệu chủ, xin dải số, đẩy hộp thư đi lên POST /pos/orders không trùng (đóng góp)
// [2027-01-02 Võ Hoàng] G11 bước 2 — máy bị thu hồi: dừng đẩy, đơn chờ giữ nguyên trạng thái (không tính lượt, không rejected) (đóng góp)
/**
 * ĐỒNG BỘ KHI CÓ MẠNG.
 *  - pullMaster: bootstrap (cài đặt shop), danh mục, tồn, chương trình KM từ WP → SQLite. Lỗi → giữ bản cũ (máy vẫn bán).
 *  - refillCodes: còn < POOL_LOW số thì xin WP (POST /pos/sequences/reserve, deviceId của máy) — WP trả mọi số chưa dùng của máy
 *    (+ một dải mới khi thiếu); số đã dùng ở máy giữ nguyên trạng thái.
 *  - pushOutbox: mỗi dòng hộp thư đi → POST /pos/orders với Idempotency-Key = id đơn. WP khoá theo id đơn (GET_LOCK + local_orders) nên
 *    gửi lại (mất kết nối giữa chừng, máy tắt đột ngột) chỉ nhận lại phản hồi cũ (200 Idempotent-Replayed) — không ghi hai đơn, không
 *    trùng số. Đơn bán lúc WP không trả lời mang offlineCreatedAt (giờ bán) như máy bán trình duyệt (G9a).
 *    Kết quả: 2xx → sent (lưu biên nhận, số WP); lỗi mạng / 5xx / IN_PROGRESS → chờ gửi lại (lùi dần); lỗi nghiệp vụ 4xx → rejected
 *    (giữ nguyên ở máy, chờ xử lý tay — không tự sửa đơn). Máy bị thu hồi (401 POS_DEVICE_REVOKED) → dừng ngay, dòng đang gửi và các dòng
 *    sau giữ `pending`, không tăng lượt thử: ghép lại là đẩy tiếp.
 */
import { type Db, isoUtc, setSetting, tx } from './db'
import { isRecord } from './http'
import { catalogVersion, replaceCatalog, replacePromoDefs, setShopSettings, setStock, type Product, type ShopSettings } from './master'
import { POOL_LOW, addCodes, unusedCodes } from './sequence'
import { type WpClient, dataOf, errorCodeOf } from './wp'
import type { LocalPolicyDef } from '@tgs/pos-core'

export const MAX_ATTEMPTS = 20

const SHOP_KEYS: (keyof ShopSettings)[] = ['branch', 'menu', 'paymentMethods', 'exportReasons', 'saleSources', 'minTotal', 'returnPolicy', 'requireOpenShift', 'warehouses', 'codeFormat', 'manualPromo', 'features', 'receipt']

export async function pullMaster(db: Db, wp: WpClient): Promise<{ ok: boolean; error?: string; items?: number }> {
  // Không gửi mã chi nhánh: máy mới chưa biết, WP trả đúng shop của site.
  const boot = await wp.rest('GET', '/pos/bootstrap')
  const b = dataOf<Record<string, unknown>>(boot)
  if (!b) return { ok: false, error: `bootstrap: ${errorCodeOf(boot)}` }
  const patch: Record<string, unknown> = {}
  for (const k of SHOP_KEYS) if (b[k] !== undefined) patch[k] = b[k]
  setShopSettings(db, patch as Partial<ShopSettings>)
  const branch = isRecord(b.branch) ? String(b.branch.code ?? '') : ''
  wp.setBranch(branch)
  if (isRecord(b.user)) setSetting(db, 'cashier', { id: `user:${String(b.user.id ?? '')}`, name: String(b.user.name ?? 'Thu ngân') })
  // Bootstrap của WP trả luôn số chưa dùng của máy (reservedCodes.sale).
  const rc = isRecord(b.reservedCodes) && Array.isArray(b.reservedCodes.sale) ? (b.reservedCodes.sale as string[]) : []
  if (rc.length) addCodes(db, rc, isoUtc(new Date(Date.now() + 6 * 86400_000)))

  const snap = await wp.rest('GET', '/pos/catalog/snapshot')
  const s = dataOf<{ items: Product[]; version?: string }>(snap)
  if (!s) return { ok: false, error: `catalog: ${errorCodeOf(snap)}` }
  if (String(s.version ?? '') !== catalogVersion(db) || !s.items.length) replaceCatalog(db, s.items, String(s.version ?? 'wp'))
  const skus = s.items.map((p) => p.sku)
  const rows: { sku: string; available: number }[] = []
  for (let i = 0; i < skus.length; i += 100) {
    const st = await wp.rest('GET', `/pos/stock?skus=${encodeURIComponent(skus.slice(i, i + 100).join(','))}`)
    const d = dataOf<{ sku: string; available: number }[]>(st)
    if (!d) return { ok: false, error: `stock: ${errorCodeOf(st)}` }
    rows.push(...d.map((r) => ({ sku: r.sku, available: Number(r.available) })))
  }
  // Tồn máy = tồn WP − đơn máy chưa đẩy (WP chưa trừ).
  const pending = db.prepare("SELECT payload FROM outbox WHERE status IN ('pending', 'rejected')").all() as { payload: string }[]
  const held: Record<string, number> = {}
  for (const p of pending) {
    const o = (JSON.parse(p.payload) as { order: { lines: { sku: string; unitQty: number; unitRatio: number }[] } }).order
    for (const l of o.lines) held[l.sku] = (held[l.sku] ?? 0) + Number(l.unitQty) * Number(l.unitRatio)
  }
  setStock(db, rows.map((r) => ({ sku: r.sku, available: r.available - (held[r.sku] ?? 0) })))

  const pr = await wp.rest('GET', '/pos/promotions')
  const p = dataOf<{ items: LocalPolicyDef[]; version?: string }>(pr)
  if (p) replacePromoDefs(db, p.items ?? [], String(p.version ?? ''))
  return { ok: true, items: s.items.length }
}

export async function refillCodes(db: Db, wp: WpClient, businessDate: string, force = false): Promise<{ ok: boolean; added: number; error?: string }> {
  if (!force && unusedCodes(db).length >= POOL_LOW) return { ok: true, added: 0 }
  const r = await wp.rest('POST', '/pos/sequences/reserve', { kind: 'sale', businessDate, deviceId: wp.cfg.deviceId })
  const d = dataOf<{ codes: string[]; expiresAt: string }>(r)
  if (!d) return { ok: false, added: 0, error: errorCodeOf(r) }
  return { ok: true, added: addCodes(db, d.codes, d.expiresAt) }
}

type OutboxRow = { outbox_id: number; ref_id: string; ref_code: string; payload: string; attempts: number }

export async function pushOutbox(db: Db, wp: WpClient, now = () => new Date()): Promise<{ sent: number; failed: number; rejected: number; left: number; revoked?: string }> {
  const rows = db.prepare("SELECT outbox_id, ref_id, ref_code, payload, attempts FROM outbox WHERE status = 'pending' AND next_at <= ? ORDER BY outbox_id LIMIT 50").all(isoUtc(now())) as OutboxRow[]
  let sent = 0
  let failed = 0
  let rejected = 0
  for (const row of rows) {
    const box = JSON.parse(row.payload) as { draft: Record<string, unknown>; soldOffline?: boolean; soldAt?: string }
    const body: Record<string, unknown> = { ...box.draft, deviceId: wp.cfg.deviceId }
    delete body.branchCode
    if (box.soldOffline && box.soldAt) body.offlineCreatedAt = box.soldAt
    const r = await wp.rest('POST', '/pos/orders', body, { 'Idempotency-Key': row.ref_id })
    if (wp.revoked) break
    const data = dataOf<{ order: { code: string } }>(r)
    if (data) {
      tx(db, () => {
        db.prepare("UPDATE outbox SET status = 'sent', sent_at = ?, receipt = ?, last_error = NULL WHERE outbox_id = ?")
          .run(isoUtc(now()), JSON.stringify({ code: data.order.code, replayed: r.status === 200 }), row.outbox_id)
        db.prepare('UPDATE local_orders SET remote_code = ? WHERE order_id = ?').run(data.order.code, row.ref_id)
      })
      sent++
      continue
    }
    const code = errorCodeOf(r)
    const retry = r.status === 0 || r.status >= 500 || code === 'IN_PROGRESS' || r.status === 401 || r.status === 403
    if (retry && row.attempts + 1 < MAX_ATTEMPTS) {
      const wait = Math.min(600, 5 * 2 ** row.attempts)
      db.prepare('UPDATE outbox SET attempts = attempts + 1, next_at = ?, last_error = ? WHERE outbox_id = ?').run(isoUtc(new Date(now().getTime() + wait * 1000)), code, row.outbox_id)
      failed++
      if (r.status === 0) break // mất mạng: dừng lượt này
    } else {
      db.prepare("UPDATE outbox SET status = 'rejected', attempts = attempts + 1, last_error = ? WHERE outbox_id = ?").run(`${code}: ${JSON.stringify((r as { body?: unknown }).body ?? null).slice(0, 1500)}`, row.outbox_id)
      rejected++
    }
  }
  const left = (db.prepare("SELECT COUNT(*) AS n FROM outbox WHERE status = 'pending'").get() as { n: number }).n
  return { sent, failed, rejected, left: Number(left), ...(wp.revoked ? { revoked: wp.revoked } : {}) }
}

/** Trạng thái hộp thư đi (màn / kịch bản kiểm). */
export function outboxState(db: Db): Record<string, number> {
  const out: Record<string, number> = { pending: 0, sent: 0, rejected: 0 }
  for (const r of db.prepare('SELECT status, COUNT(*) AS n FROM outbox GROUP BY status').all() as { status: string; n: number }[]) out[r.status] = Number(r.n)
  return out
}
