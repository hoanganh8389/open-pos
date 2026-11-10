import { BOOT } from '@/app/boot'
import { CORE_BASE, KETOAN_MODULE, api } from './client'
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

export function fromKetoanLogin(data: KetoanLogin, branchCode: string | null): AuthTokens {
  return {
    accessToken: data.token,
    refreshToken: '',
    user: { id: data.user.id, name: data.user.fullName, roles: [data.user.role] },
    branches: branchCode ? [{ code: branchCode, name: branchCode }] : [],
  }
}
