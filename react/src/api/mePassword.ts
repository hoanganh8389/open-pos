// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: đổi mật khẩu ngay trên POS (hộp thoại 3 ô), không sang hồ sơ WP (đóng góp)
import { wpRest, wpRestUrl } from './wpRest'

// POST /wp-json/tgs-pos/v1/me/password (tgs_pos `TGS_POS_Password_Gateway`, cookie đăng nhập + nonce `wp_rest`). WP kiểm lại cùng
// luật + mật khẩu hiện tại (sai → 400 wrong_password; sai 5 lần / 15 phút → 429). Đổi xong: máy này vẫn đăng nhập, phiên khác bị
// đăng xuất. Lỗi theo ô: ApiError.details = { field: 'current' | 'next' }. Dev / test: fake trong src/mocks (wpPassword).

export const PASSWORD_MIN_LENGTH = 8

export type PasswordField = 'current' | 'next' | 'confirm'
export type PasswordInput = Record<PasswordField, string>
export type PasswordErrors = Partial<Record<PasswordField, string>>

/** Luật chốt 7b-A: nhập mật khẩu hiện tại; mới ≥ 8 ký tự, khác mật khẩu hiện tại; hai ô mới khớp. Rỗng = hợp lệ. */
export function validatePasswordChange(v: PasswordInput): PasswordErrors {
  const e: PasswordErrors = {}
  if (v.current === '') e.current = 'Nhập mật khẩu hiện tại'
  if ([...v.next].length < PASSWORD_MIN_LENGTH) e.next = `Mật khẩu mới cần ít nhất ${PASSWORD_MIN_LENGTH} ký tự`
  else if (v.current !== '' && v.next === v.current) e.next = 'Mật khẩu mới phải khác mật khẩu hiện tại'
  if (v.confirm === '') e.confirm = 'Nhập lại mật khẩu mới'
  else if (v.confirm !== v.next) e.confirm = 'Hai ô mật khẩu mới không khớp'
  return e
}

export const mePasswordUrl = (): string => wpRestUrl('/me/password')

export type ChangePasswordResult = { ok: true; message: string }

export const mePassword = {
  change: (current: string, next: string) => wpRest.post<ChangePasswordResult>('/me/password', { current, next }),
}
