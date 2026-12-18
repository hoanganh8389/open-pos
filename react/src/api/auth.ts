import { BOOT } from '@/infrastructure/posBoot'
import { CORE_BASE, KETOAN_MODULE, api, setReauth } from './client'
import { WP_REST } from './qrGateway'
import { useSession } from './session'
import type { AuthTokens } from './types'

/** Phiên Core kế toán trả về khi đổi vé WP (`POST /api/v1/auth/wp-sso`). */
type KetoanLogin = {
  token: string
  user: { id: string; email: string; fullName: string; role: string; permissions: string[] }
}

/**
 * Đổi vé SSO của WP lấy phiên (D3).
 * - API giả / API riêng của POS: `POST /pos/auth/exchange` → AuthTokens.
 * - Module `pos` của kế toán (S-MP-8, D-MP-8): `POST /api/v1/auth/wp-sso` của Core → { token, user }. Core không cấp
 *   refresh token: hết phiên thì mở lại trang /pos/ để WP cấp vé mới. Chi nhánh lấy từ trang vỏ WP (mã shop).
 */
export async function exchangeTicket(ticket: string): Promise<void> {
  if (!KETOAN_MODULE) {
    const { data } = await api.post<AuthTokens>('/pos/auth/exchange', { ticket }, { anonymous: true })
    useSession.getState().signIn(data)
    return
  }
  const { data } = await api.post<KetoanLogin>('/auth/wp-sso', { ticket }, { anonymous: true, base: CORE_BASE })
  useSession.getState().signIn(fromKetoanLogin(data, BOOT?.branchCode ?? null))
}

/**
 * [2026-12-01 01:40 PM Võ Hoàng] NT-BH-077 (L6): vé SSO mới của người đang đăng nhập website (`GET /wp-json/tgs-pos/v1/ticket`, cookie + nonce).
 * Vé trong trang vỏ chỉ sống 60 giây: F5 lúc kế toán mất thì đổi vé hỏng, kế toán sống lại phải xin vé mới thay vì bắt F5.
 */
export async function fetchWpTicket(): Promise<string | null> {
  try {
    const url = new URL(`${WP_REST.replace(/\/?$/, '/')}tgs-pos/v1/ticket`, globalThis.location?.origin ?? 'http://localhost').href
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', ...(BOOT?.wpNonce ? { 'X-WP-Nonce': BOOT.wpNonce } : {}) } })
    if (!res.ok) return null
    const body = (await res.json()) as { ticket?: unknown }
    return typeof body.ticket === 'string' && body.ticket ? body.ticket : null
  } catch {
    return null // nuot-loi: website không trả lời
  }
}

/** Đổi phiên Core bằng vé mới của website (dùng khi gặp 401). */
export async function renewKetoanSession(): Promise<boolean> {
  const ticket = await fetchWpTicket()
  if (!ticket) return false
  await exchangeTicket(ticket)
  return true
}
if (KETOAN_MODULE) setReauth(renewKetoanSession)

export function fromKetoanLogin(data: KetoanLogin, branchCode: string | null): AuthTokens {
  return {
    accessToken: data.token,
    refreshToken: '',
    user: { id: data.user.id, name: data.user.fullName, roles: [data.user.role] },
    branches: branchCode ? [{ code: branchCode, name: branchCode }] : [],
  }
}
