import { http } from 'msw'
import { uuidv7 } from '@tgs/pos-core'
import type { AuthTokens } from '@/api/types'
import { BRANCH, FAKE_USER, db } from '../../db'
import { fail, guard, ok, url } from '../../respond'

// 🧪 FAKE nhóm B (docs 06 §2.1). Chấp nhận mọi vé SSO; access token sống 15 phút.
// Vé từ trang vỏ WP thì lấy tên người, chi nhánh trong vé, để POS hiện đúng người đăng nhập WP.

type TicketClaims = { wp_user_id?: number; name?: string; branch_code?: string | null; branch_name?: string }

/** Đọc thân vé `base64url(JSON).chữ_ký`. Không kiểm chữ ký: đó là việc của server thật. */
export function ticketClaims(ticket: string): TicketClaims | null {
  try {
    const b64 = (ticket.split('.')[0] ?? '').replace(/-/g, '+').replace(/_/g, '/')
    const bytes = Uint8Array.from(atob(b64), (c) => c.charCodeAt(0))
    const claims: unknown = JSON.parse(new TextDecoder().decode(bytes))
    return claims && typeof claims === 'object' ? (claims as TicketClaims) : null
  } catch {
    return null
  }
}

const ACCESS_TTL_MS = 15 * 60 * 1000

function issueTokens(userId: string) {
  const accessToken = `fake-access-${uuidv7()}`
  const refreshToken = `fake-refresh-${uuidv7()}`
  db.tokens.set(accessToken, { userId, expiresAt: Date.now() + ACCESS_TTL_MS })
  db.refreshTokens.add(refreshToken)
  return { accessToken, refreshToken }
}

export const authHandlers = [
  http.post(url('/pos/auth/exchange'), async ({ request }) => {
    const blocked = await guard(request, { anonymous: true })
    if (blocked) return blocked
    const body = (await request.json().catch(() => null)) as { ticket?: string } | null
    if (!body?.ticket) return fail('VALIDATION_ERROR', { field: 'ticket' }, 'Thiếu vé đăng nhập')
    const claims = ticketClaims(body.ticket)
    db.session = {
      user: claims?.wp_user_id ? { id: `wp-${claims.wp_user_id}`, name: claims.name ?? FAKE_USER.name, roles: FAKE_USER.roles } : FAKE_USER,
      branch: { code: claims?.branch_code || BRANCH.code, name: claims?.branch_name || BRANCH.name },
    }
    const { user, branch } = db.session
    return ok<AuthTokens>({ ...issueTokens(user.id), user, branches: [branch] })
  }),

  http.post(url('/pos/auth/refresh'), async ({ request }) => {
    const blocked = await guard(request, { anonymous: true })
    if (blocked) return blocked
    const body = (await request.json().catch(() => null)) as { refreshToken?: string } | null
    if (!body?.refreshToken || !db.refreshTokens.delete(body.refreshToken)) {
      return fail('UNAUTHORIZED', undefined, undefined, 401)
    }
    return ok(issueTokens(db.session.user.id))
  }),
]
