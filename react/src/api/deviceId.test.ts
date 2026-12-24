// [2026-11-21 Võ Hoàng] NT-BH-035 §3.4 — máy bán gửi mã máy khi giữ dải số (đóng góp)
import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { uuidv7 } from '@tgs/pos-core'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { api, apiUrl, withDeviceId } from './client'
import { getDeviceId } from './session'
import type { SequenceReservation } from './types'
import { validReservation } from '@/test/inboundFixtures'

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
})
afterEach(() => server.resetHandlers())

describe('mã máy khi giữ dải số (NT-BH-035 §3.4)', () => {
  it('xin dải: thêm deviceId vào thân; đã có thì giữ; mã rỗng không gửi; đường / phương thức khác không đổi', () => {
    expect(withDeviceId('/pos/sequences/reserve', { method: 'POST', body: { kind: 'sale', count: 5 } }, 'may-1').body)
      .toEqual({ kind: 'sale', count: 5, deviceId: 'may-1' })
    expect(withDeviceId('/pos/sequences/reserve', { method: 'POST', body: { kind: 'sale', count: 5, deviceId: 'khac' } }, 'may-1').body)
      .toEqual({ kind: 'sale', count: 5, deviceId: 'khac' })
    const long = withDeviceId('/pos/sequences/reserve', { method: 'POST', body: { kind: 'sale' } }, 'x'.repeat(80)).body as { deviceId: string }
    expect(long.deviceId).toHaveLength(64)
    const blank = { method: 'POST' as const, body: { kind: 'sale', count: 1 } }
    expect(withDeviceId('/pos/sequences/reserve', blank, '  ')).toBe(blank)
    const other = { method: 'POST' as const, body: { id: 'x' } }
    expect(withDeviceId('/pos/orders', other, 'may-1')).toBe(other)
    const get = { query: { a: '1' } }
    expect(withDeviceId('/pos/sequences/reserve', get, 'may-1')).toBe(get)
  })

  it('gọi thật: thân xin dải mang mã máy đã lưu ở máy (localStorage tgs_pos_device_id), cố định giữa các lần', async () => {
    const sent: Record<string, unknown>[] = []
    server.use(http.post(apiUrl('/pos/sequences/reserve'), async ({ request }) => {
      sent.push((await request.json()) as Record<string, unknown>)
      return HttpResponse.json({ ok: true, data: validReservation() satisfies SequenceReservation })
    }))
    await api.post('/pos/sequences/reserve', { kind: 'sale', count: 2 }, { idempotencyKey: uuidv7() })
    await api.post('/pos/sequences/reserve', { kind: 'sale', count: 1 }, { idempotencyKey: uuidv7() })
    const id = getDeviceId()
    expect(id).toBeTruthy()
    expect(sent.map((b) => b.deviceId)).toEqual([id, id])
    expect(sent[0]).toMatchObject({ kind: 'sale', count: 2 })
  })
})
