// [2027-01-02 Võ Hoàng] G10 — shop nguồn `local` bật voucher / điểm: đọc thẳng kế toán, kế toán không trả lời thì chặn câu rõ; lúc bán WP gửi ngay đơn lên kế toán (đóng góp)
import 'fake-indexeddb/auto'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ruleMessage } from '@tgs/pos-core'

vi.mock('@/infrastructure/posBoot', async importOriginal => ({
  ...await importOriginal<typeof import('@/infrastructure/posBoot')>(),
  BOOT: { basename: '/pos', sourceMode: 'local', localVoucher: true, wpRest: '/wp-json/', wpNonce: 'nonce-1', blogId: 2 },
}))

import { ApiError, LOCAL_SOURCE, LOCAL_VOUCHER, LOCAL_VOUCHER_DOWN_MESSAGE, LOCAL_VOUCHER_MESSAGE, api, localBlocked, localVoucherDown } from './client'
import { useSession } from './session'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import type { OrderDraft, Product } from '@/api/types'
import { LOCAL_VOUCHER_EXCHANGE, LOCAL_VOUCHER_PAYMENT, classifyFailure, localPayBlock, localRuleBlock, usesVoucherOrPoints } from '@/features/checkout/checkout'
import { LOCAL_OFFLINE_NO_VOUCHER, localOfflinePayBlock } from '@/features/fallback/offlineLocal'

const fetchMock = vi.fn()
beforeEach(() => {
  fetchMock.mockReset()
  vi.stubGlobal('fetch', fetchMock)
  useSession.setState({ accessToken: 'jwt-ketoan', branchCode: 'CNTES' })
})
afterEach(() => vi.unstubAllGlobals())

const json = (status: number, body: unknown) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

describe('G10 — đọc voucher / điểm ở shop local', () => {
  it('BOOT.localVoucher bật → LOCAL_VOUCHER, không chặn đường voucher / điểm', () => {
    expect(LOCAL_SOURCE).toBe(true)
    expect(LOCAL_VOUCHER).toBe(true)
    expect(localBlocked('/pos/loyalty/program')).toBe(false)
    expect(localBlocked('/pos/vouchers/customer')).toBe(false)
    // tắt G10 (enabled = true như trước G10) → vẫn chặn
    expect(localBlocked('/pos/loyalty/program', true)).toBe(true)
  })

  it('kế toán sống → đọc thẳng kế toán bằng phiên máy (JWT), không qua WP', async () => {
    fetchMock.mockResolvedValue(json(200, { ok: true, data: { version: 'v1', rules: [] } }))
    await api.get('/pos/loyalty/program').catch(() => null)
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit & { headers: Record<string, string> }]
    expect(url).not.toContain('/wp-json/')
    expect(init.headers.Authorization).toBe('Bearer jwt-ketoan')
  })

  it('kế toán không trả lời (mất mạng / 503) → 409 VOUCHER_NOT_AVAILABLE câu "cần kết nối kế toán"', async () => {
    fetchMock.mockRejectedValue(new TypeError('Failed to fetch'))
    const e1 = await api.get('/pos/vouchers/customer', { customerId: 'KH1' }).catch((e: unknown) => e)
    expect((e1 as ApiError).status).toBe(409)
    expect((e1 as ApiError).code).toBe('VOUCHER_NOT_AVAILABLE')
    expect((e1 as ApiError).message).toBe(LOCAL_VOUCHER_DOWN_MESSAGE)
    fetchMock.mockReset()
    fetchMock.mockResolvedValue(json(503, { ok: false, error: { code: 'SERVER_ERROR', message: 'Bận' } }))
    const e2 = await api.get('/pos/customers/KH1/loyalty').catch((e: unknown) => e)
    expect((e2 as ApiError).message).toBe(LOCAL_VOUCHER_DOWN_MESSAGE)
  })

  it('kế toán trả lỗi nghiệp vụ (4xx) → giữ lỗi kế toán; đường khác không đổi', () => {
    const nf = new ApiError(404, { code: 'NOT_FOUND', message: 'Không có voucher' })
    expect(localVoucherDown('/pos/loyalty/vouchers/X', nf)).toBeNull()
    const net = new ApiError(0, { code: 'NETWORK_ERROR', message: 'x' })
    expect(localVoucherDown('/pos/promotions/evaluate', net)).toBeNull()
    expect(localVoucherDown('/pos/loyalty/vouchers/X', net)?.message).toBe(LOCAL_VOUCHER_DOWN_MESSAGE)
    expect(localVoucherDown('/pos/loyalty/vouchers/X', net, false)).toBeNull()
  })
})

describe('G10 — thanh toán đơn voucher / điểm ở shop local', () => {
  const tab = (over: Partial<InvoiceTab> = {}) => ({ id: 't1', lines: [], ...over }) as unknown as InvoiceTab
  const cash = { mode: 'cash' as const, cashGiven: 100_000 }
  const g10 = { voucher: true, qrMethods: ['QR'] }

  it('tiền mặt / chuyển khoản → cho thanh toán (WP gửi ngay kế toán kiểm + trừ)', () => {
    expect(localPayBlock(tab(), cash, ['V1'])).toBeNull() // mặc định theo BOOT.localVoucher
    expect(localPayBlock(tab({ loyaltyRedeem: [{}] } as never), cash, [], false, g10)).toBeNull()
    expect(localPayBlock(tab(), { mode: 'split', parts: [{ method: 'TM', amount: 1 }, { method: 'CK', amount: 2 }] } as never, ['V1'], false, g10)).toBeNull()
  })

  it('QR chờ tiền / phần QR / ghi nợ / đổi hàng kèm voucher → chặn, cùng câu website', () => {
    expect(localPayBlock(tab(), { mode: 'qr' }, ['V1'], false, g10)).toBe(LOCAL_VOUCHER_PAYMENT)
    expect(localPayBlock(tab(), { mode: 'split', parts: [{ method: 'TM', amount: 1 }, { method: 'QR', amount: 2 }] } as never, ['V1'], false, g10)).toBe(LOCAL_VOUCHER_PAYMENT)
    expect(localPayBlock(tab(), { ...cash, debt: 1_000 }, ['V1'], true, g10)).toBe(LOCAL_VOUCHER_PAYMENT)
    expect(localPayBlock(tab({ exchange: {} } as never), cash, ['V1'], false, g10)).toBe(LOCAL_VOUCHER_EXCHANGE)
  })

  it('G10 tắt → chặn như trước G10', () => {
    expect(localPayBlock(tab(), cash, ['V1'], false, { voucher: false })).toBe(LOCAL_VOUCHER_MESSAGE)
  })

  it('mất mạng ở máy (G9a) → vẫn chặn voucher / điểm', () => {
    expect(localOfflinePayBlock(tab(), cash, ['V1'], 0)).toBe(LOCAL_OFFLINE_NO_VOUCHER)
    expect(localOfflinePayBlock(tab({ loyaltyRedeem: [{}] } as never), cash, [], 0)).toBe(LOCAL_OFFLINE_NO_VOUCHER)
  })

  it('usesVoucherOrPoints: voucher / đổi điểm / voucher đổi điểm', () => {
    expect(usesVoucherOrPoints(tab())).toBe(false)
    expect(usesVoucherOrPoints(tab(), ['V1'])).toBe(true)
    expect(usesVoucherOrPoints(tab({ promo: { vouchers: [{ code: 'LP1' }], coupons: ['LP1'] } } as never))).toBe(true)
  })

  it('website báo kế toán không trả lời / kế toán từ chối → lỗi hẳn (không bật bán mất mạng), giữ câu', () => {
    const down = classifyFailure(new ApiError(409, { code: 'VOUCHER_NOT_AVAILABLE', message: LOCAL_VOUCHER_DOWN_MESSAGE }))
    expect(down.kind).toBe('rejected')
    expect(down.message).toBe(LOCAL_VOUCHER_DOWN_MESSAGE)
    const used = classifyFailure(new ApiError(422, { code: 'VOUCHER_USED', message: 'Kế toán không nhận đơn: Voucher VC20K đã dùng ở đơn X' }))
    expect(used.kind).toBe('rejected')
    expect(used.message).toContain('VC20K đã dùng ở đơn X')
  })
})

describe('G10 — luật WP trên máy với đơn voucher / điểm', () => {
  const product = (): Product => ({
    id: 'p1', sku: 'SP1', name: 'Sữa hộp', unitName: 'Hộp', price: 108000, taxRate: 8, groupCode: '', barcode: '', variant: 'normal', sendTax: true,
    units: [{ unit: 'Hộp', ratio: 1, price: 108000, isDefault: true }],
  } as Product)
  const draft = (over: Partial<OrderDraft> = {}): OrderDraft => ({
    id: 'd1', businessDate: '2026-12-24', shiftId: 'ca-1', exportReasonCode: 'XBA', customer: { retail: true },
    lines: [{ lineId: 'l1', productId: 'SP1', sku: 'SP1', unitName: 'Hộp', unitQty: 2, clientUnitPrice: 108000 }],
    promotionSelections: [], payment: { mode: 'cash', cashGiven: 216000 }, clientTotal: 216000, coreVersion: '', promotionsVersion: '',
    ...over,
  } as OrderDraft)
  const opts = { allowManual: false, cashMethods: ['TM'], minTotal: 0 }

  it('ketoanPriced: bỏ lỗi tổng / tiền khách đưa (kế toán tính phần voucher), như TGS_POS_Local_Voucher::relax', () => {
    const d = draft({ clientTotal: 196000, payment: { mode: 'cash', cashGiven: 196000 } })
    expect(localRuleBlock(d, [product()], opts)).toBe(ruleMessage('TOTAL_MISMATCH'))
    expect(localRuleBlock(d, [product()], { ...opts, ketoanPriced: true })).toBeNull()
  })

  it('ketoanPriced: giá máy cũ vẫn chặn (WP vẫn kiểm giá)', () => {
    const d = draft({ lines: [{ lineId: 'l1', productId: 'SP1', sku: 'SP1', unitName: 'Hộp', unitQty: 1, clientUnitPrice: 100000 }], clientTotal: 80000 })
    expect(localRuleBlock(d, [product()], { ...opts, ketoanPriced: true })).toBe(ruleMessage('PRICE_CHANGED', 'SP1'))
  })
})
