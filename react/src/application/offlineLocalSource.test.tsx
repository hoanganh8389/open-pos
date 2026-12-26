// [2026-12-26 Võ Hoàng] G9a — shop nguồn `local` mất mạng ở máy: khởi động từ bản lưu nhiều ngày, nonce cũ, khách quen, số đã in (đóng góp)
import 'fake-indexeddb/auto'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/infrastructure/posBoot', async importOriginal => ({
  ...await importOriginal<typeof import('@/infrastructure/posBoot')>(),
  BOOT: { basename: '/pos', sourceMode: 'local', branchCode: 'TEST02', wpRest: '/wp-json/', wpNonce: 'nonce-old', ajaxUrl: '/wp-admin/admin-ajax.php', blogId: 2, wpUserId: 7 },
}))

import { BOOT } from '@/infrastructure/posBoot'
import { api, refreshWpNonce, staleNonce } from '@/api/client'
import { useSession } from '@/api/session'
import { searchLocalShop } from '@/api/hooks'
import { posDb } from '@/infrastructure/posDb'
import { readBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import { localBusinessDate } from '@/core/businessDate'
import { useCodePool } from '@/features/fallback/codePool'
import type { Bootstrap } from '@/api/types'
import { useBootstrap } from './useBootstrap'
import bootFixture from '@/api/inbound/__fixtures__/wp-g3/bootstrap.json'
import { useFallback } from './fallbackStore'
import { LOCAL_OFFLINE_EXPIRED, useOfflineBoot } from './offlineBoot'

const fetchMock = vi.fn()
const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
const ok = (data: unknown) => json(200, { ok: true, data })
const scope = { branch: 'TEST02', user: null, wordpress: '2:7' }

function shift(day: string, n: number): string {
  const d = new Date(day + 'T00:00:00Z')
  d.setUTCDate(d.getUTCDate() + n)
  return d.toISOString().slice(0, 10)
}

function mount() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const wrapper = ({ children }: PropsWithChildren) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
  return renderHook(useBootstrap, { wrapper })
}

beforeEach(async () => {
  await posDb.kv.clear()
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
  // Kế toán không đăng nhập được: không có user (main.tsx giữ cửa hàng của trang vỏ).
  useSession.setState({ accessToken: null, user: null, branchCode: 'TEST02' })
  useFallback.setState({ active: false, manual: false, failures: 0 })
  useOfflineBoot.setState({ day: null, expired: null })
  useCodePool.setState({ pool: null, loading: false })
  BOOT!.wpNonce = 'nonce-old'
})
afterEach(() => vi.unstubAllGlobals())

describe('G9a — khởi động khi website không trả lời', () => {
  it('có mạng: tải từ website và lưu bản theo khoá vỏ WP dù kế toán không đăng nhập', async () => {
    fetchMock.mockResolvedValueOnce(ok(bootFixture))
    const { result } = mount()
    await waitFor(() => expect(result.current.data).toBeTruthy())
    expect(String(fetchMock.mock.calls[0]?.[0])).toContain('/wp-json/tgs-pos/v1/pos/bootstrap')
    await waitFor(async () => expect(await readBootSnapshot(scope, localBusinessDate(), 0)).toMatchObject({ ageDays: 0 }))
    expect(useFallback.getState().active).toBe(false)
  })

  it('mất mạng, bản lưu 3 ngày trước → dùng bản lưu, bật bán mất mạng, dải báo ngày lưu', async () => {
    const saved = shift(localBusinessDate(), -3)
    await saveBootSnapshot(scope, { branch: { code: 'TEST02' }, openShift: { id: 's1' } } as Bootstrap, saved, true)
    fetchMock.mockRejectedValue(new TypeError('Failed to fetch'))
    const { result } = mount()
    await waitFor(() => expect(result.current.data?.openShift?.id).toBe('s1'))
    expect(useFallback.getState().active).toBe(true)
    expect(useOfflineBoot.getState()).toEqual({ day: saved, expired: null })
  })

  it('mất mạng, bản lưu 8 ngày trước → không dùng, báo quá hạn', async () => {
    const saved = shift(localBusinessDate(), -8)
    await saveBootSnapshot(scope, { branch: { code: 'TEST02' } } as Bootstrap, saved, true)
    fetchMock.mockRejectedValue(new TypeError('Failed to fetch'))
    const { result } = mount()
    await waitFor(() => expect(result.current.isError).toBe(true))
    expect((result.current.error as { code?: string }).code).toBe(LOCAL_OFFLINE_EXPIRED)
    expect(useOfflineBoot.getState().expired).toBe(saved)
    expect(useFallback.getState().active).toBe(false)
  })
})

describe('G9a — nonce cũ của trang mở lại từ bản lưu', () => {
  it('403 rest_cookie_invalid_nonce → xin nonce mới rồi gửi lại một lần', async () => {
    fetchMock
      .mockResolvedValueOnce(json(403, { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed', data: { status: 403 } }))
      .mockResolvedValueOnce(new Response('a1b2c3d4e5', { status: 200 }))
      .mockResolvedValueOnce(ok({ kind: 'sale', codes: ['TEST02BT10001'], expiresAt: '2027-01-02T00:00:00.000Z' }))
    const r = await api.post<{ codes: string[] }>('/pos/sequences/reserve', { kind: 'sale', count: 1 }, { idempotencyKey: 'k1' })
    expect(r.data.codes).toEqual(['TEST02BT10001'])
    expect(String(fetchMock.mock.calls[1]?.[0])).toContain('admin-ajax.php?action=rest-nonce')
    expect((fetchMock.mock.calls[2]?.[1] as RequestInit).headers).toMatchObject({ 'X-WP-Nonce': 'a1b2c3d4e5', 'Idempotency-Key': 'k1' })
    expect(BOOT!.wpNonce).toBe('a1b2c3d4e5')
  })

  it('403 khác (không có quyền) → không gửi lại', async () => {
    fetchMock.mockResolvedValueOnce(json(403, { ok: false, error: { code: 'FORBIDDEN', message: 'x' } }))
    await expect(api.get('/pos/stock', { skus: 'A' })).rejects.toMatchObject({ status: 403 })
    expect(fetchMock).toHaveBeenCalledOnce()
  })

  it('hết phiên website (rest-nonce trả 0) → false, giữ nonce cũ', async () => {
    fetchMock.mockResolvedValueOnce(new Response('0', { status: 200 }))
    expect(await refreshWpNonce()).toBe(false)
    expect(BOOT!.wpNonce).toBe('nonce-old')
    expect(await staleNonce(new Response('<html>', { status: 403 }))).toBe(false)
  })
})

describe('G9a — khách quen khi mất mạng', () => {
  it('tra được thì nhớ; website không trả lời → tìm trong khách đã nhớ', async () => {
    fetchMock.mockResolvedValueOnce(ok([{ id: 'c1', name: 'Chị Lan', phone: '0901234567' }]))
    expect((await searchLocalShop('0901')).map((c) => c.id)).toEqual(['c1'])
    await new Promise((r) => setTimeout(r, 20))
    fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'))
    expect((await searchLocalShop('lan')).map((c) => c.id)).toEqual(['c1'])
  })

  it('website từ chối (không phải mất mạng) → báo lỗi như cũ', async () => {
    fetchMock.mockResolvedValueOnce(json(500, { ok: false, error: { code: 'SERVER_ERROR', message: 'x' } }))
    await expect(searchLocalShop('0901')).rejects.toMatchObject({ status: 500 })
  })
})

describe('G9a — số bill đã in (shop local)', () => {
  it('consume mặc định ghi spent khi shop local', async () => {
    useCodePool.setState({ pool: { branch: 'TEST02', codes: ['TEST02BT10001'], expiresAt: null } })
    await useCodePool.getState().consume('TEST02BT10001')
    expect(useCodePool.getState().pool?.spent).toEqual(['TEST02BT10001'])
    const row = await posDb.kv.get('codePool:local:TEST02')
    expect((row?.value as { spent?: string[] }).spent).toEqual(['TEST02BT10001'])
  })
})
