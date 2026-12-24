import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { resetDb } from '@/mocks/db'
import { POS_MODULE_ROUTES, handlersExcept, handlers } from '@/mocks/handlers'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket, fromKetoanLogin } from './auth'
import { ApiError, api, apiUrl, toApiErrorBody, moduleRoute, withModuleBranch } from './client'
import { exchangeCodes, exchangePayment } from '@/features/checkout/useCheckout'
import { submitOrder } from './orders'
import { useSession } from './session'
import type { Bootstrap, OrderDraft } from './types'
import { validBootstrap } from '@/test/inboundFixtures'

// Nối máy bán với module `pos` của kế toán (S-MP-8, D-MP-8): mã lỗi ở details.reason, chi nhánh ở thân / query,
// phiên Core đổi từ vé WP, chạy hỗn hợp chỉ 4 đường module thật.

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
})
afterEach(() => server.resetHandlers())

describe('lỗi của module pos → mã hợp đồng máy bán', () => {
  it('bỏ tiền tố POS_, lấy info làm details', () => {
    expect(toApiErrorBody({ code: 'CONFLICT', message: 'Tổng lệch', details: { reason: 'POS_PRICE_CHANGED', items: [{ sku: '110051001', price: 0 }] } }))
      .toEqual({ code: 'PRICE_CHANGED', message: 'Tổng lệch', details: [{ sku: '110051001', price: 0 }] })
  })

  it('bill Z: NOT_SUPPORTED_YET kèm danh sách mã', () => {
    const e = toApiErrorBody({ code: 'VALIDATION_ERROR', message: 'Chưa nhận bill Z', details: { reason: 'POS_NOT_SUPPORTED_YET', field: 'lines', billZ: ['11005100103'] } })
    expect(e).toMatchObject({ code: 'NOT_SUPPORTED_YET', details: { billZ: ['11005100103'] } })
  })

  it('dữ liệu cạnh reason: giữ làm details, bỏ context / remedy của Core', () => {
    expect(toApiErrorBody({ code: 'CONFLICT', message: 'x', details: { reason: 'POS_PRICE_CHANGED', clientTotal: 1, total: 2, context: { docKey: 'pos:1' }, remedy: { steps: [] } } }))
      .toEqual({ code: 'PRICE_CHANGED', message: 'x', details: { clientTotal: 1, total: 2 } })
  })

  it('chỉ có reason + chi nhánh', () => {
    expect(toApiErrorBody({ code: 'VALIDATION_ERROR', message: 'x', details: { reason: 'POS_UNKNOWN_BRANCH', branchCode: 'HN9' } }))
      .toEqual({ code: 'UNKNOWN_BRANCH', message: 'x', details: { branchCode: 'HN9' } })
  })

  it('lỗi không phải của module pos giữ nguyên', () => {
    const plain = { code: 'VALIDATION_ERROR', message: 'Dữ liệu sai', details: ['Dòng phiếu › dòng 1: thiếu'] }
    expect(toApiErrorBody(plain)).toBe(plain)
    const core = { code: 'CONFLICT', message: 'Trùng', details: { reason: 'DB_UNIQUE_VIOLATION' } }
    expect(toApiErrorBody(core)).toBe(core)
  })
})

describe('phiên Core kế toán từ vé WP', () => {
  it('token → accessToken, không có refresh token, chi nhánh theo trang vỏ WP', () => {
    const t = fromKetoanLogin({ token: 'jwt', user: { id: 'u1', email: 'a@b.vn', fullName: 'Thu ngân A', role: 'viewer', permissions: ['documents:read'] } }, 'HN012')
    expect(t).toEqual({ accessToken: 'jwt', refreshToken: '', user: { id: 'u1', name: 'Thu ngân A', roles: ['viewer'] }, branches: [{ code: 'HN012', name: 'HN012' }] })
    expect(fromKetoanLogin({ token: 'jwt', user: { id: 'u1', email: '', fullName: '', role: 'viewer', permissions: [] } }, null).branches).toEqual([])
  })
})

describe('chi nhánh gửi kèm (module chưa đọc header X-Branch)', () => {
  it('đơn mang branchCode của phiên; lỗi POS_* đọc ra mã hợp đồng', async () => {
    let sent: Partial<OrderDraft> = {}
    server.use(http.post(apiUrl('/pos/orders'), async ({ request }) => {
      sent = (await request.json()) as OrderDraft
      return HttpResponse.json({ ok: false, error: { code: 'CONFLICT', message: 'Mã 1 là hàng Nội bộ', details: { reason: 'POS_PRICE_CHANGED', items: [{ sku: '1', price: 0 }] } } }, { status: 409 })
    }))
    const err = await submitOrder({ id: '0190aaaa-0000-7000-8000-000000000001' } as OrderDraft, 'k1', { retryDelaysMs: [] }).catch((e: unknown) => e)
    expect(sent.branchCode).toBe(useSession.getState().branchCode)
    expect(sent.branchCode).toBeTruthy()
    expect(err).toBeInstanceOf(ApiError)
    expect(err).toMatchObject({ code: 'PRICE_CHANGED', status: 409, details: [{ sku: '1', price: 0 }] })
  })

  it('đơn đã có branchCode thì giữ nguyên', async () => {
    let sent: Partial<OrderDraft> = {}
    server.use(http.post(apiUrl('/pos/orders'), async ({ request }) => {
      sent = (await request.json()) as OrderDraft
      return HttpResponse.json({ ok: false, error: { code: 'VALIDATION_ERROR', message: 'x' } }, { status: 400 })
    }))
    await submitOrder({ id: 'x', branchCode: 'KHAC' } as OrderDraft, 'k2', { retryDelaysMs: [] }).catch(() => undefined)
    expect(sent.branchCode).toBe('KHAC')
  })

  it('bootstrap gửi ?branch=', async () => {
    let branch: string | null = null
    server.use(http.get(apiUrl('/pos/bootstrap'), ({ request }) => {
      branch = new URL(request.url).searchParams.get('branch')
      return HttpResponse.json({ ok: true, data: validBootstrap(useSession.getState().branchCode ?? 'CN01') })
    }))
    await api.get<Bootstrap>('/pos/bootstrap', { branch: useSession.getState().branchCode ?? undefined })
    expect(branch).toBe(useSession.getState().branchCode)
  })
})

describe('chạy hỗn hợp: posModule thật', () => {
  const routeOf = (h: (typeof handlers)[number]) => {
    const info = h.info as { method?: unknown; path?: unknown }
    return `${String(info.method)} ${String(info.path)}`
  }

  it('bỏ đúng các đường module (W1 → QR / hoá đơn / ca), các đường chưa có ở module vẫn giả', () => {
    const all = handlers.map(routeOf)
    const left = handlersExcept(['posModule']).map(routeOf)
    const removed = all.filter((r) => !left.includes(r))
    expect(removed).toHaveLength(POS_MODULE_ROUTES.length)
    for (const [m, p] of POS_MODULE_ROUTES) expect(removed.some((r) => r.startsWith(`${m} `) && r.endsWith(p)), `${m} ${p}`).toBe(true)
    // Gia hạn / xác nhận QR đã đi module (NT-BH-009); đường máy chủ ↔ máy chủ của cổng WP vẫn giả.
    expect(left.some((r) => r.endsWith('/pos/payments/qr/notify'))).toBe(true)
    expect(left.some((r) => r.startsWith('POST ') && r.endsWith('/pos/customers'))).toBe(true)
    expect(left.some((r) => r.endsWith('/pos/promotions'))).toBe(true)
  })
})

describe('W2: chi nhánh gửi kèm và mã thanh toán đổi hàng', () => {
  it('GET /pos/* thêm ?branch, lệnh ghi thêm branchCode vào thân; đã có thì giữ; tắt hoặc đường khác thì không đổi', () => {
    expect(withModuleBranch('/pos/returns', {}, 'CN01', true).query).toEqual({ branch: 'CN01' })
    expect(withModuleBranch('/pos/returns', { query: { branch: 'X' } }, 'CN01', true).query).toEqual({ branch: 'X' })
    expect(withModuleBranch('/pos/returns', { method: 'POST', body: { id: 'r' } }, 'CN01', true).body).toEqual({ id: 'r', branchCode: 'CN01' })
    expect(withModuleBranch('/pos/orders', { method: 'POST', body: { branchCode: 'B' } }, 'CN01', true).body).toEqual({ branchCode: 'B' })
    expect(withModuleBranch('/pos/returns', { method: 'POST', body: { id: 'r' } }, 'CN01', false).body).toEqual({ id: 'r' })
    expect(withModuleBranch('/auth/wp-sso', { method: 'POST', body: { ticket: 't' } }, 'CN01', true).body).toEqual({ ticket: 't' })
  })

  it('đổi hàng dùng mã tiền mặt của danh mục (kế toán: TM; API giả: cash); module không đưa đối trừ ra máy → doi_tru', () => {
    const codes = exchangeCodes({ paymentMethods: [{ code: 'TM', name: 'Tiền mặt', kind: 'cash', accountingCode: 'TM' }] } as never)
    expect(codes).toEqual({ cash: 'TM', offset: 'doi_tru' })
    expect(exchangePayment(291_600, 430_000, { mode: 'cash', cashGiven: 200_000 }, codes)).toEqual({ mode: 'split', parts: [{ method: 'doi_tru', amount: 291_600 }, { method: 'TM', amount: 138_400 }] })
    expect(exchangeCodes(undefined)).toEqual({ cash: 'cash', offset: 'doi_tru' })
  })
})

describe('NT-BH-020: điểm thành viên ở module loyalty', () => {
  it('nối kế toán: chính sách, điểm của khách, tra voucher đổi sang /loyalty/*; đường khác, API giả giữ nguyên', () => {
    expect(moduleRoute('/pos/loyalty/program', true)).toBe('/loyalty/program')
    expect(moduleRoute('/pos/customers/0901234567/loyalty', true)).toBe('/loyalty/customers/0901234567')
    expect(moduleRoute('/pos/loyalty/vouchers/VC50', true)).toBe('/loyalty/vouchers/VC50')
    expect(moduleRoute('/pos/customers', true)).toBe('/pos/customers')
    expect(moduleRoute('/pos/loyalty/program', false)).toBe('/pos/loyalty/program')
  })
})

// Rà thao tác 25/11: đổi hàng gửi chi nhánh trong phiếu hoàn và đơn mới (máy chủ đọc ở đó, không ở cấp ngoài).
describe('withModuleBranch — đổi hàng', () => {
  it('gắn branchCode vào return và order, giữ nguyên nếu đã có', () => {
    const o = withModuleBranch('/pos/exchanges', { method: 'POST', body: { id: 'x', return: { id: 'r' }, order: { id: 'o', branchCode: 'CN09' } } }, 'CN02', true)
    expect(o.body).toEqual({ id: 'x', return: { id: 'r', branchCode: 'CN02' }, order: { id: 'o', branchCode: 'CN09' } })
  })
})
