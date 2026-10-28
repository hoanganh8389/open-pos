import { api } from './client'
import { useSession } from './session'
import type { AuthTokens } from './types'

/** Đổi vé SSO của WP lấy JWT của API (D3). */
export async function exchangeTicket(ticket: string): Promise<void> {
  const { data } = await api.post<AuthTokens>('/pos/auth/exchange', { ticket }, { anonymous: true })
  useSession.getState().signIn(data)
}
