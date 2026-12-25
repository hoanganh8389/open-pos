// [2026-12-24 Võ Hoàng] G5 — shop nguồn `local`: đường bán đi REST WP, voucher / điểm chặn, không khuyến mại cũ, không bản dự phòng (đóng góp)
import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/infrastructure/posBoot', async importOriginal => ({
  ...await importOriginal<typeof import('@/infrastructure/posBoot')>(),
  BOOT: { basename: '/pos', sourceMode: 'local', wpRest: '/wp-json/', wpNonce: 'nonce-1', blogId: 2 },
}))

import { ApiError, LOCAL_SOURCE, LOCAL_VOUCHER_MESSAGE, WP_POS_BASE, api, localBlocked, localRoute } from './client'
import { useSession } from './session'
import { kvKey } from '@/features/fallback/codePool'
import { canMirrorFallback } from '@/application/fallbackStore'
import { offlinePromoNote, recallPromo } from '@/features/promotions/offlinePromo'
import { localPayBlock } from '@/features/checkout/checkout'
import type { InvoiceTab } from '@/features/cart/cartLogic'

const fetchMock = vi.fn()

beforeEach(() => {
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
  useSession.setState({ accessToken: 'jwt-ketoan', branchCode: 'CNTES' })
})
afterEach(() => vi.unstubAllGlobals())

const errorResponse = (status: number, code: string, details?: unknown) =>
  new Response(JSON.stringify({ ok: false, error: { code, message: 'x', details } }), { status, headers: { 'Content-Type': 'application/json' } })

describe('localRoute / localBlocked', () => {
  it('trang vỏ báo sourceMode local → LOCAL_SOURCE', () => {
    expect(LOCAL_SOURCE).toBe(true)
    expect(WP_POS_BASE).toBe('/wp-json/tgs-pos/v1')
  })

  it('chỉ các đường bán WP làm được đi WP; đường khác vẫn đi kế toán', () => {
    for (const p of ['/pos/bootstrap', '/pos/catalog/snapshot', '/pos/catalog/search', '/pos/stock', '/pos/customers', '/pos/customers/lookup', '/pos/customers/check', '/pos/shifts/current', '/pos/promotions', '/pos/promo/limits']) expect(localRoute(p, 'GET', true)).toBe(true)
    for (const p of ['/pos/orders', '/pos/sequences/reserve', '/pos/shifts/open', '/pos/shifts/close']) expect(localRoute(p, 'POST', true)).toBe(true)
    expect(localRoute('/pos/orders', 'GET', true)).toBe(false)
    expect(localRoute('/pos/promotions/evaluate', 'POST', true)).toBe(false)
    expect(localRoute('/pos/returns', 'POST', true)).toBe(false)
    expect(localRoute('/pos/orders', 'POST', false)).toBe(false)
  })

  it('voucher / điểm chặn khi local, không chặn khi ketoan', () => {
    for (const p of ['/pos/loyalty/program', '/pos/loyalty/vouchers/ABC', '/pos/vouchers/customer', '/pos/customers/c1/loyalty']) {
      expect(localBlocked(p, true)).toBe(true)
      expect(localBlocked(p, false)).toBe(false)
    }
    expect(localBlocked('/pos/customers/c1/orders', true)).toBe(false)
  })
})

describe('send() khi nguồn local', () => {
  it('POST /pos/orders đi REST WP: cookie + nonce, không gửi JWT kế toán, giữ Idempotency-Key + X-Branch', async () => {
    fetchMock.mockResolvedValue(errorResponse(409, 'CONFLICT', { reason: 'POS_STOCK_SHORT', items: [{ sku: 'A', need: 2, have: 1 }] }))
    const err = await api.post('/pos/orders', { id: 'o1', lines: [] }, { idempotencyKey: 'k1' }).catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).code).toBe('STOCK_SHORT')
    expect((err as ApiError).details).toEqual([{ sku: 'A', need: 2, have: 1 }])
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit & { headers: Record<string, string> }]
    expect(new URL(url).pathname).toBe('/wp-json/tgs-pos/v1/pos/orders')
    expect(init.credentials).toBe('same-origin')
    expect(init.headers['X-WP-Nonce']).toBe('nonce-1')
    expect(init.headers.Authorization).toBeUndefined()
    expect(init.headers['Idempotency-Key']).toBe('k1')
    expect(init.headers['X-Branch']).toBe('CNTES')
  })

  it('đường không có ở WP (khuyến mại) vẫn đi kế toán với JWT', async () => {
    fetchMock.mockResolvedValue(errorResponse(503, 'SERVER_ERROR'))
    await api.post('/pos/promotions/evaluate', {}).catch(() => null)
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit & { headers: Record<string, string> }]
    expect(url).not.toContain('/wp-json/')
    expect(init.headers.Authorization).toBe('Bearer jwt-ketoan')
    expect(init.headers['X-WP-Nonce']).toBeUndefined()
  })

  it('voucher / điểm: báo thu ngân ngay, không gọi mạng', async () => {
    const err = await api.get('/pos/loyalty/program').catch((e: unknown) => e)
    expect((err as ApiError).code).toBe('VOUCHER_NOT_AVAILABLE')
    expect((err as ApiError).message).toBe(LOCAL_VOUCHER_MESSAGE)
    expect(fetchMock).not.toHaveBeenCalled()
  })
})

describe('khuyến mại / dải số / bản dự phòng khi local', () => {
  it('kế toán không trả lời → không dùng kết quả khuyến mại đã nhớ (chốt 24/12 ý 2), câu báo riêng', async () => {
    expect(await recallPromo({ docDate: '2026-12-24', branchCode: 'CNTES', lines: [] }, Date.now(), true)).toBeNull()
    expect(offlinePromoNote({ source: 'none' }, true)).toContain('KHÔNG khuyến mại')
    expect(offlinePromoNote({ source: 'none' }, false)).toContain('Mất mạng')
  })

  it('dải số WP giữ ở khoá riêng (không lẫn số kế toán đã giữ trên máy)', () => {
    expect(kvKey('CNTES', true)).toBe('codePool:local:CNTES')
    expect(kvKey('CNTES', false)).toBe('codePool:CNTES')
  })

  it('không ghi bản dự phòng vào WP (WP đã là nơi ghi gốc)', () => {
    expect(canMirrorFallback('2:CNTES', true)).toBe(false)
  })
})

describe('localPayBlock', () => {
  const tab = (over: Partial<InvoiceTab> = {}) => ({ id: 't1', lines: [], ...over }) as unknown as InvoiceTab
  const cash = { mode: 'cash' as const, cashGiven: 100_000 }

  it('tiền mặt đủ, không voucher → cho thanh toán', () => {
    expect(localPayBlock(tab(), cash)).toBeNull()
  })
  it('QR / nhiều hình thức → chặn (chỉ tiền mặt trước G8)', () => {
    expect(localPayBlock(tab(), { mode: 'qr' })).toContain('chỉ thu tiền mặt')
    expect(localPayBlock(tab(), { mode: 'split', parts: [{ method: 'TM', amount: 1 }] } as never)).toContain('chỉ thu tiền mặt')
  })
  it('voucher / đổi điểm → câu cho thu ngân', () => {
    expect(localPayBlock(tab(), cash, ['V1'])).toBe(LOCAL_VOUCHER_MESSAGE)
    expect(localPayBlock(tab({ loyaltyRedeem: [{}] } as never), cash)).toBe(LOCAL_VOUCHER_MESSAGE)
  })
  it('ghi nợ / đổi hàng → chặn', () => {
    expect(localPayBlock(tab(), { ...cash, debt: 1_000 })).toContain('không ghi nợ')
    expect(localPayBlock(tab({ exchange: {} } as never), cash)).toContain('đổi / hoàn')
  })
})
