// [2027-01-02 Võ Hoàng] G11 bước 2 — PIN thu ngân tại máy: băm scrypt, khoá 5 phút sau 5 lần sai (Hoàng chốt 02/01/2027 ý 7) (đóng góp)
/**
 * PIN KHOÁ MÁY. Một PIN cho máy (4–8 chữ số), đặt lúc ghép máy hoặc ở trang cài đặt. CSDL giữ muối + băm scrypt (N=16384), không giữ PIN.
 * Sai MAX_FAILS lần liền → khoá LOCK_MS (đếm cả qua lần mở lại app). Đúng → xoá đếm sai.
 * Máy có PIN thì khởi động ở trạng thái khoá: server chặn API bán (423 POS_LOCKED) và đưa cửa sổ về trang mở khoá.
 * Chưa làm: mỗi thu ngân một PIN, quyền kéo từ WP (README "Việc sau").
 */
import { randomBytes, scryptSync, timingSafeEqual } from 'node:crypto'
import { type Db, getSetting, setSetting } from './db'

export const MAX_FAILS = 5
export const LOCK_MS = 5 * 60_000
const KEY = 'pin'

type PinRow = { salt: string; hash: string; fails: number; lockedUntil: number }

const derive = (pin: string, salt: string) => scryptSync(pin, Buffer.from(salt, 'base64'), 32, { N: 16384, r: 8, p: 1 })

export function validPin(pin: unknown): pin is string {
  return typeof pin === 'string' && /^\d{4,8}$/.test(pin)
}

export function hasPin(db: Db): boolean {
  return getSetting<PinRow | null>(db, KEY, null) !== null
}

/** Đặt PIN mới (gọi khi đã xác minh người đặt: máy chưa có PIN, hoặc đã nhập đúng PIN cũ). */
export function setPin(db: Db, pin: string): void {
  if (!validPin(pin)) throw new Error('PIN phải 4–8 chữ số.')
  const salt = randomBytes(16).toString('base64')
  setSetting(db, KEY, { salt, hash: derive(pin, salt).toString('base64'), fails: 0, lockedUntil: 0 } satisfies PinRow)
}

export function clearPin(db: Db): void {
  db.prepare('DELETE FROM settings WHERE key = ?').run(KEY)
}

export type PinCheck = { ok: true } | { ok: false; code: 'PIN_WRONG'; left: number } | { ok: false; code: 'PIN_LOCKED'; until: number } | { ok: false; code: 'PIN_NOT_SET' }

/** Kiểm PIN, có đếm sai + khoá. */
export function checkPin(db: Db, pin: unknown, now = Date.now()): PinCheck {
  const row = getSetting<PinRow | null>(db, KEY, null)
  if (!row) return { ok: false, code: 'PIN_NOT_SET' }
  if (row.lockedUntil > now) return { ok: false, code: 'PIN_LOCKED', until: row.lockedUntil }
  const good = validPin(pin) && timingSafeEqual(derive(pin, row.salt), Buffer.from(row.hash, 'base64'))
  if (good) {
    setSetting(db, KEY, { ...row, fails: 0, lockedUntil: 0 })
    return { ok: true }
  }
  const fails = (row.lockedUntil && row.lockedUntil <= now ? 0 : row.fails) + 1
  if (fails >= MAX_FAILS) {
    setSetting(db, KEY, { ...row, fails: 0, lockedUntil: now + LOCK_MS })
    return { ok: false, code: 'PIN_LOCKED', until: now + LOCK_MS }
  }
  setSetting(db, KEY, { ...row, fails, lockedUntil: 0 })
  return { ok: false, code: 'PIN_WRONG', left: MAX_FAILS - fails }
}
