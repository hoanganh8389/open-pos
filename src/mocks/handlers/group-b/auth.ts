import { http } from 'msw'
import { uuidv7 } from '@tgs/pos-core'
import type { AuthTokens } from '@/api/types'
import { BRANCH, FAKE_USER as USER, db } from '../../db'
import { fail, guard, ok, url } from '../../respond'

// 🧪 FAKE nhóm B (docs 06 §2.1). Chấp nhận mọi vé SSO; access token sống 15 phút.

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
    return ok<AuthTokens>({ ...issueTokens(USER.id), user: USER, branches: [{ code: BRANCH.code, name: BRANCH.name }] })
  }),

  http.post(url('/pos/auth/refresh'), async ({ request }) => {
    const blocked = await guard(request, { anonymous: true })
    if (blocked) return blocked
    const body = (await request.json().catch(() => null)) as { refreshToken?: string } | null
    if (!body?.refreshToken || !db.refreshTokens.delete(body.refreshToken)) {
      return fail('UNAUTHORIZED', undefined, undefined, 401)
    }
    return ok(issueTokens(USER.id))
  }),
]
