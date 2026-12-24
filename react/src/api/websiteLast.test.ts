// [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-027: website tự báo số cuối, máy bán gửi kèm bootstrap / xin dải số (đóng góp)
import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { uuidv7 } from '@tgs/pos-core'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { api, apiUrl, websiteLast, withWebsiteLast, WEBSITE_LAST_MAX } from './client'
import { useSession } from './session'
import type { Bootstrap, SequenceReservation } from './types'
import { validBootstrap, validReservation } from '@/test/inboundFixtures'

// Trang vỏ WP đưa số cuối bộ đếm 'bt' của shop (BOOT.codeSeq); mã shop trùng chi nhánh của phiên giả ('shop1').
vi.mock('@/infrastructure/posBoot', () => ({
  BOOT: { basename: '/pos', codeSeq: { shop: 'SHOP1', sale: 12_345, return: 268 } },
  ROUTER_BASENAME: '/pos',
  MOCK_WORKER_URL: '/pos/mockServiceWorker.js',
}))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
})
afterEach(() => server.resetHandlers())

describe('số cuối website (NT-BH-027)', () => {
  const seq = { shop: '08022', sale: 12_345, return: 268 }

  it('chỉ khi mã shop website trùng chi nhánh (không phân biệt hoa thường); số 0 / sai / quá giới hạn thì bỏ', () => {
    expect(websiteLast('08022', seq)).toEqual({ lastSale: 12_345, lastReturn: 268 })
    expect(websiteLast('shop1', { shop: 'SHOP1', sale: 9_999, return: 0 })).toEqual({ lastSale: 9_999 })
    expect(websiteLast('08023', seq)).toEqual({})
    expect(websiteLast(null, seq)).toEqual({})
    expect(websiteLast('08022', null)).toEqual({})
    expect(websiteLast('08022', { shop: '08022', sale: 1.5, return: WEBSITE_LAST_MAX + 1 })).toEqual({})
    expect(websiteLast('08022', { shop: '08022', sale: '12345' as never, return: -1 })).toEqual({})
  })

  it('bootstrap: thêm vào query; xin dải: thêm vào thân; đã có thì giữ; đường khác không đổi', () => {
    expect(withWebsiteLast('/pos/bootstrap', { query: { branch: '08022' } }, '08022', seq).query).toEqual({ branch: '08022', lastSale: 12_345, lastReturn: 268 })
    expect(withWebsiteLast('/pos/bootstrap', { query: { lastSale: 1 } }, '08022', seq).query).toEqual({ lastSale: 1, lastReturn: 268 })
    expect(withWebsiteLast('/pos/sequences/reserve', { method: 'POST', body: { kind: 'sale', count: 5 } }, '08022', seq).body)
      .toEqual({ kind: 'sale', count: 5, lastSale: 12_345, lastReturn: 268 })
    const other = { method: 'POST' as const, body: { id: 'x' } }
    expect(withWebsiteLast('/pos/orders', other, '08022', seq)).toBe(other)
    const noSeq = { query: { branch: '08023' } }
    expect(withWebsiteLast('/pos/bootstrap', noSeq, '08023', seq)).toBe(noSeq)
  })

  it('gọi thật: bootstrap gửi lastSale / lastReturn của trang vỏ', async () => {
    let q: URLSearchParams | null = null
    server.use(http.get(apiUrl('/pos/bootstrap'), ({ request }) => {
      q = new URL(request.url).searchParams
      return HttpResponse.json({ ok: true, data: validBootstrap(useSession.getState().branchCode ?? '08022') })
    }))
    await api.get<Bootstrap>('/pos/bootstrap', { branch: useSession.getState().branchCode ?? undefined })
    expect(q!.get('lastSale')).toBe('12345')
    expect(q!.get('lastReturn')).toBe('268')
  })

  it('API giả: dải số máy nhận nối tiếp số cuối website (12346…), dạng shop; xin dải gửi kèm số cuối', async () => {
    const boot = await api.get<Bootstrap>('/pos/bootstrap')
    expect(boot.codeFormat).toBe('shop')
    expect(boot.reservedCodes.sale[0]).toMatch(/^\d{2}001BT12346$/)
    let sent: Record<string, unknown> = {}
    server.use(http.post(apiUrl('/pos/sequences/reserve'), async ({ request }) => {
      sent = (await request.json()) as Record<string, unknown>
      return HttpResponse.json({ ok: true, data: validReservation() satisfies SequenceReservation })
    }))
    await api.post('/pos/sequences/reserve', { kind: 'sale', count: 2 }, { idempotencyKey: uuidv7() })
    expect(sent).toMatchObject({ kind: 'sale', count: 2, lastSale: 12_345, lastReturn: 268 })
  })
})
