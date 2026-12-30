// [2026-12-24 Võ Hoàng] G5 — shop nguồn `local`: đường bán đi REST WP, voucher / điểm chặn, không khuyến mại cũ, không bản dự phòng (đóng góp)
import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/infrastructure/posBoot', async importOriginal => ({
  ...await importOriginal<typeof import('@/infrastructure/posBoot')>(),
  BOOT: { basename: '/pos', sourceMode: 'local', wpRest: '/wp-json/', wpNonce: 'nonce-1', blogId: 2 },
}))

import { ApiError, LOCAL_ORDER_NOT_FOUND, LOCAL_SOURCE, LOCAL_VOUCHER_MESSAGE, WP_POS_BASE, api, localBlocked, localFallsBack, localRoute } from './client'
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
    for (const p of ['/pos/bootstrap', '/pos/catalog/snapshot', '/pos/catalog/search', '/pos/stock', '/pos/customers', '/pos/customers/lookup', '/pos/customers/check', '/pos/shifts/current', '/pos/promotions', '/pos/promo/limits', '/pos/promo/quota']) expect(localRoute(p, 'GET', true)).toBe(true)
    for (const p of ['/pos/orders', '/pos/sequences/reserve', '/pos/shifts/open', '/pos/shifts/close']) expect(localRoute(p, 'POST', true)).toBe(true)
    expect(localRoute('/pos/orders', 'GET', true)).toBe(false)
    expect(localRoute('/pos/promotions/evaluate', 'POST', true)).toBe(false)
    // G8 (chốt 25/12 ý 3): hoàn / đổi / xin duyệt trả muộn + tra đơn gốc đi WP; WP không có đơn → kế toán (localFallsBack)
    for (const p of ['/pos/returns', '/pos/return-approvals', '/pos/exchanges']) {
      expect(localRoute(p, 'POST', true)).toBe(true)
      expect(localRoute(p, 'POST', false)).toBe(false)
    }
    expect(localRoute('/pos/orders/lookup', 'GET', true)).toBe(true)
    expect(localRoute('/pos/orders/0193f6d2-1111-7000-8000-000000000001/returnable', 'GET', true)).toBe(true)
    expect(localRoute('/pos/orders/../x/returnable', 'GET', true)).toBe(false)
    expect(localRoute('/pos/return-approvals/a1', 'GET', true)).toBe(false)
    expect(localRoute('/pos/customers/check', 'GET', false)).toBe(false)
    // G8: đơn QR chờ tiền của shop local — xác nhận / tạo mã mới / huỷ đi WP; id lạ / đường khác vẫn đi kế toán.
    const oid = '0193f6d2-1111-7000-8000-000000000001'
    for (const p of [`/pos/orders/${oid}/qr/confirm`, `/pos/orders/${oid}/qr/renew`, `/pos/orders/${oid}/cancel`]) expect(localRoute(p, 'POST', true)).toBe(true)
    expect(localRoute(`/pos/orders/${oid}/qr/confirm`, 'POST', false)).toBe(false)
    expect(localRoute(`/pos/orders/${oid}/qr/confirm`, 'GET', true)).toBe(false)
    expect(localRoute('/pos/orders/../x/cancel', 'POST', true)).toBe(false)
    expect(localRoute(`/pos/orders/${oid}/returns`, 'POST', true)).toBe(false)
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

describe('G8 hoàn / đổi: WP không có đơn gốc → hỏi kế toán', () => {
  it('404 POS_LOCAL_ORDER_NOT_FOUND ở WP → gửi lại kế toán với JWT', async () => {
    fetchMock.mockResolvedValueOnce(errorResponse(404, LOCAL_ORDER_NOT_FOUND))
    fetchMock.mockResolvedValueOnce(new Response(JSON.stringify({ ok: true, data: { id: 'o9' } }), { status: 200, headers: { 'Content-Type': 'application/json' } }))
    await api.get('/pos/orders/lookup', { code: 'X.BL00001' }).catch(() => null)
    expect(fetchMock).toHaveBeenCalledTimes(2)
    const [u1, i1] = fetchMock.mock.calls[0] as [string, RequestInit & { headers: Record<string, string> }]
    const [u2, i2] = fetchMock.mock.calls[1] as [string, RequestInit & { headers: Record<string, string> }]
    expect(u1).toContain('/wp-json/tgs-pos/v1/pos/orders/lookup')
    expect(i1.headers.Authorization).toBeUndefined()
    expect(u2).not.toContain('/wp-json/')
    expect(i2.headers.Authorization).toBe('Bearer jwt-ketoan')
  })

  it('lỗi khác (409 hết hạn, 404 mã khác) → không gửi lại', () => {
    const nf = new ApiError(404, { code: LOCAL_ORDER_NOT_FOUND, message: 'x' })
    expect(localFallsBack('/pos/returns', nf, true)).toBe(true)
    expect(localFallsBack('/pos/orders/o1/returnable', nf, true)).toBe(true)
    expect(localFallsBack('/pos/returns', nf, false)).toBe(false)
    expect(localFallsBack('/pos/orders', nf, true)).toBe(false)
    expect(localFallsBack('/pos/returns', new ApiError(404, { code: 'NOT_FOUND', message: 'x' }), true)).toBe(false)
    expect(localFallsBack('/pos/returns', new ApiError(409, { code: LOCAL_ORDER_NOT_FOUND, message: 'x' }), true)).toBe(false)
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
  // [2026-12-25 Võ Hoàng] G8: QR / chia tiền đi WP (chốt 25/12 ý 2); hình thức khác (ghi nợ cả đơn) vẫn chặn (đóng góp)
  it('G8: QR / nhiều hình thức → cho thanh toán (WP kiểm lại); ghi nợ cả đơn (credit) → chặn', () => {
    expect(localPayBlock(tab(), { mode: 'qr' })).toBeNull()
    expect(localPayBlock(tab(), { mode: 'split', parts: [{ method: 'TM', amount: 1 }, { method: 'QR', amount: 2 }] } as never)).toBeNull()
    expect(localPayBlock(tab(), { mode: 'credit' } as never)).toContain('chưa dùng được')
  })
  it('voucher / đổi điểm → câu cho thu ngân', () => {
    expect(localPayBlock(tab(), cash, ['V1'])).toBe(LOCAL_VOUCHER_MESSAGE)
    expect(localPayBlock(tab({ loyaltyRedeem: [{}] } as never), cash)).toBe(LOCAL_VOUCHER_MESSAGE)
  })
  it('ghi nợ / đổi hàng → chặn', () => {
    expect(localPayBlock(tab(), { ...cash, debt: 1_000 })).toContain('không ghi nợ')
    // G8: công tắc BH17 sellOnCredit đã kéo về bật (Ớt Chuông) → máy cho ghi nợ, luật (khách đủ tên + SĐT, tiền + nợ = phải trả) kiểm ở localRuleBlock + WP
    expect(localPayBlock(tab(), { ...cash, debt: 1_000 }, [], true)).toBeNull()
    // G8 (chốt 25/12 ý 3): đổi hàng đi WP (phần đối trừ kiểm ở localRuleBlock + WP) → không chặn ở đây
    expect(localPayBlock(tab({ exchange: {} } as never), cash)).toBeNull()
  })
})
