import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { resetDb } from '@/mocks/db'
import { ticketClaims } from '@/mocks/handlers/group-b/auth'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { api } from './client'
import { useSession } from './session'
import type { Bootstrap } from './types'

// Vé SSO do trang vỏ WP ký (tgs_pos/includes/class-tgs-pos-react-shell.php): base64url(JSON) . base64url(HMAC).

function wpTicket(claims: object): string {
  const b64url = (bytes: Uint8Array) => btoa(String.fromCharCode(...bytes)).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '')
  return `${b64url(new TextEncoder().encode(JSON.stringify(claims)))}.${b64url(new Uint8Array(32))}`
}

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetDb()
  setScenarios([])
  setLatency(0)
})

describe('đăng nhập bằng vé WP (fake)', () => {
  const claims = { wp_user_id: 42, name: 'Nguyễn Thị Hoà', branch_code: 'HN012', branch_name: 'Shop Cầu Giấy' }

  it('đọc được thân vé có tiếng Việt', () => {
    expect(ticketClaims(wpTicket(claims))).toMatchObject(claims)
    expect(ticketClaims('khong-phai-ve')).toBeNull()
  })

  it('phiên và bootstrap mang người, chi nhánh trong vé', async () => {
    await exchangeTicket(wpTicket(claims))
    expect(useSession.getState().user).toMatchObject({ id: 'wp-42', name: 'Nguyễn Thị Hoà' })
    expect(useSession.getState().branchCode).toBe('HN012')
    const boot = await api.get<Bootstrap>('/pos/bootstrap')
    expect(boot.user.name).toBe('Nguyễn Thị Hoà')
    expect(boot.branch).toMatchObject({ code: 'HN012', name: 'Shop Cầu Giấy' })
  })

  it('vé giả (chạy ngoài WP) vẫn vào bằng người dùng mẫu', async () => {
    await exchangeTicket('dev-ticket')
    expect(useSession.getState().user?.id).toBe('u-fake-1')
  })
})
