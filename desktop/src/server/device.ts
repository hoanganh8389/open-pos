// [2027-01-02 Võ Hoàng] G11 bước 2 — máy đã ghép với shop nào: địa chỉ WP, token đã niêm phong, trạng thái thu hồi (đóng góp)
/**
 * LIÊN KẾT MÁY ↔ SHOP (settings `deviceLink`). Ghép: pairDevice (mã một lần) → lưu token đã niêm phong (secrets.ts) + chi nhánh + thu ngân.
 * Bị thu hồi: giữ liên kết, ghi `revoked` — máy ngừng gọi WP, chặn bán mới, đơn chờ trong hộp thư đi vẫn nằm nguyên. Ghép lại (mã mới,
 * cùng mã máy) → xoá `revoked`, đơn chờ được đẩy tiếp.
 */
import { type Db, getSetting, isoUtc, setSetting } from './db'
import type { SecretBox } from './secrets'
import { pairDevice, siteBase, WpClient } from './wp'

export type DeviceLink = {
  siteUrl: string
  sealedToken: string
  branch: string
  cashier: { id: number; name: string }
  pairedAt: string
  revoked: { code: string; at: string } | null
}

const KEY = 'deviceLink'

export function loadLink(db: Db): DeviceLink | null {
  return getSetting<DeviceLink | null>(db, KEY, null)
}

/** Dựng WpClient từ liên kết đã lưu (null khi chưa ghép / mở token không được). */
export async function clientFromLink(db: Db, box: SecretBox, deviceId: string): Promise<WpClient | null> {
  const link = loadLink(db)
  if (!link) return null
  let token: string
  try {
    token = await box.open(link.sealedToken)
  } catch {
    return null
  }
  const wp = new WpClient({ siteUrl: link.siteUrl, token, deviceId })
  if (link.revoked) wp.revoked = link.revoked.code
  if (link.branch) wp.setBranch(link.branch)
  return wp
}

export function markRevoked(db: Db, code: string): void {
  const link = loadLink(db)
  if (link && !link.revoked) setSetting(db, KEY, { ...link, revoked: { code, at: isoUtc() } } satisfies DeviceLink)
}

/** Ghép máy với shop bằng mã một lần; lưu liên kết; trả WpClient mới. Lỗi WP → ném (err.code = mã WP). */
export async function pairAndSave(db: Db, box: SecretBox, siteUrl: string, code: string, deviceId: string, deviceName: string): Promise<{ wp: WpClient; link: DeviceLink }> {
  const base = siteBase(siteUrl)
  const p = await pairDevice(base, code, deviceId, deviceName)
  const link: DeviceLink = { siteUrl: base, sealedToken: await box.seal(p.token), branch: p.branch, cashier: p.user, pairedAt: isoUtc(), revoked: null }
  setSetting(db, KEY, link)
  if (p.user?.name) setSetting(db, 'cashier', { id: `user:${p.user.id}`, name: p.user.name })
  const wp = new WpClient({ siteUrl: base, token: p.token, deviceId })
  if (p.branch) wp.setBranch(p.branch)
  return { wp, link }
}
