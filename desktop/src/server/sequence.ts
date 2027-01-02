// [2027-01-02 Võ Hoàng] G11 — số phiếu ở máy: chỉ dùng dải WP đã cấp cho máy này (ADR G0 §5: máy nhận dải từ WP) (đóng góp)
/**
 * KHO SỐ PHIẾU CỦA MÁY. Máy không tự đặt số: mọi số là số WP đã cấp cho mã máy này (POST /tgs-pos/v1/pos/sequences/reserve, dải 200
 * số, hết hạn 7 ngày). Có mạng thì máy xin thêm khi còn < POOL_LOW số (wpSync.refillCodes). Mất mạng thì bán bằng số còn lại; WP nhận
 * lại đúng số đó khi đơn được đẩy lên (TGS_POS_Local_Sequence::claim: đúng máy, dải còn hạn lúc bán).
 */
import { type Db, isoUtc } from './db'

export const POOL_LOW = 20

/** Thêm số WP vừa cấp (gửi lại số đã có thì giữ nguyên trạng thái dùng / chưa dùng). */
export function addCodes(db: Db, codes: string[], expiresAt: string, source = 'wp', now = new Date()): number {
  const ins = db.prepare('INSERT OR IGNORE INTO code_pool (code, source, issued_at, expires_at) VALUES (?, ?, ?, ?)')
  let n = 0
  for (const c of codes) n += Number(ins.run(String(c).toUpperCase(), source, isoUtc(now), expiresAt).changes)
  return n
}

/** Số chưa dùng, còn hạn, theo thứ tự cấp. */
export function unusedCodes(db: Db, now = new Date()): string[] {
  return (db.prepare('SELECT code FROM code_pool WHERE order_id IS NULL AND expires_at > ? ORDER BY rowid').all(isoUtc(now)) as { code: string }[]).map((r) => r.code)
}

/** Hạn sớm nhất của các số còn dùng được (expiresAt của phản hồi xin số). */
export function earliestExpiry(db: Db, now = new Date()): string | null {
  const r = db.prepare('SELECT MIN(expires_at) AS e FROM code_pool WHERE order_id IS NULL AND expires_at > ?').get(isoUtc(now)) as { e: string | null }
  return r.e
}

/** Số đã ghi cho đơn (lần ghi trước) hoặc null. */
export function codeOfOrder(db: Db, orderId: string): string | null {
  const r = db.prepare('SELECT code FROM code_pool WHERE order_id = ?').get(orderId) as { code: string } | undefined
  return r ? r.code : null
}

/**
 * Đơn dùng số máy gửi (GỌI TRONG GIAO DỊCH): số có trong kho, còn hạn, chưa dùng (hoặc đã dùng cho chính đơn này) → ghi đã dùng.
 * Như TGS_POS_Local_Sequence::claim, bỏ phần "đúng máy" (kho này chỉ có số của máy này).
 */
export function claim(db: Db, code: string, orderId: string, now = new Date()): { ok: boolean; reason?: string } {
  const c = code.trim().toUpperCase()
  if (!c) return { ok: false, reason: 'no_code' }
  const row = db.prepare('SELECT order_id, expires_at FROM code_pool WHERE code = ?').get(c) as { order_id: string | null; expires_at: string } | undefined
  if (!row) return { ok: false, reason: 'not_issued' }
  if (row.order_id !== null) return row.order_id === orderId ? { ok: true } : { ok: false, reason: 'used' }
  if (row.expires_at <= isoUtc(now)) return { ok: false, reason: 'expired' }
  db.prepare('UPDATE code_pool SET order_id = ?, used_at = ? WHERE code = ? AND order_id IS NULL').run(orderId, isoUtc(now), c)
  return { ok: true }
}

/** Lấy số chưa dùng đầu tiên cho đơn (GỌI TRONG GIAO DỊCH) — máy không gửi số / số không dùng được. Hết số → null. */
export function takeNext(db: Db, orderId: string, now = new Date()): string | null {
  const next = unusedCodes(db, now)[0]
  if (!next) return null
  db.prepare('UPDATE code_pool SET order_id = ?, used_at = ? WHERE code = ? AND order_id IS NULL').run(orderId, isoUtc(now), next)
  return next
}
