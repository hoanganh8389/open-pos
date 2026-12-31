// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 7: giả REST đổi mật khẩu trên POS (đóng góp)
import { HttpResponse, http } from 'msw'
import { PASSWORD_MIN_LENGTH, mePasswordUrl } from '@/api/mePassword'

// 🧪 Máy thật: tgs_pos POST /wp-json/tgs-pos/v1/me/password (TGS_POS_Password_Gateway). Chạy WP thật thì để `wpBackoffice`
// trong VITE_API_REAL. Mật khẩu giả ban đầu: "matkhau123".

const wpError = (status: number, code: string, message: string, field?: string) =>
  HttpResponse.json({ code, message, data: { status, details: field ? { field } : {} } }, { status })

let password = 'matkhau123'
let fails = 0
/** Test: đặt lại mật khẩu giả + số lần sai. */
export function resetFakePassword(p = 'matkhau123') {
  password = p
  fails = 0
}

export const wpPasswordHandlers = [
  http.post(mePasswordUrl(), async ({ request }) => {
    const b = ((await request.json().catch(() => null)) ?? {}) as { current?: string; next?: string }
    const current = b.current ?? ''
    const next = b.next ?? ''
    if (fails >= 5) return wpError(429, 'too_many_attempts', 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.')
    if (current !== password) {
      fails++
      if (fails >= 5) return wpError(429, 'too_many_attempts', 'Nhập sai quá nhiều lần. Thử lại sau 15 phút.')
      return wpError(400, 'wrong_password', 'Mật khẩu hiện tại không đúng', 'current')
    }
    if ([...next].length < PASSWORD_MIN_LENGTH) return wpError(422, 'password_too_short', `Mật khẩu mới cần ít nhất ${PASSWORD_MIN_LENGTH} ký tự`, 'next')
    if (next === current) return wpError(422, 'password_same', 'Mật khẩu mới phải khác mật khẩu hiện tại', 'next')
    password = next
    fails = 0
    return HttpResponse.json({ ok: true, message: 'Đã đổi mật khẩu. Các máy khác đang đăng nhập tài khoản này đã bị đăng xuất.' })
  }),
]
