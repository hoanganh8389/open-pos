import 'fake-indexeddb/auto'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, renderHook, waitFor } from '@testing-library/react'
import type { PropsWithChildren } from 'react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { api } from '@/api/client'
import { useSession } from '@/api/session'
import type { Bootstrap } from '@/api/types'
import { bootstrapKey } from '@/application/useBootstrap'
import { useFallback } from '@/application/fallbackStore'
import { activeTab, initialCart, type CartProduct } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { posDb } from '@/infrastructure/posDb'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { useCheckout } from './useCheckout'

// REGRESSIONS.md BRANCH_CHANGED (P0) — GATE-1-F1, mức màn bán (useCheckout): đổi chi nhánh giữa lúc chốt đơn thì tab giữ
// nguyên khoá + đơn đã gửi (đối soát), "Gửi lại" không gửi sang chi nhánh mới, quay về chi nhánh gốc thì gửi lại đúng khoá cũ.
// Chỉ thêm test, không đổi logic bán (LUAT-TOI-THUONG I-0).

const toasts = vi.hoisted(() => ({ error: vi.fn(), message: vi.fn(), success: vi.fn(), warning: vi.fn() }))
vi.mock('sonner', () => ({ toast: toasts }))

const OTHER = 'OTHER-SHOP'
let original: string
let posts: { key: string | null; branch: string | null }[] = []

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  vi.clearAllMocks()
  await posDb.kv.clear()
  resetDb()
  setScenarios([])
  setLatency(0)
  useFallback.setState({ active: false, manual: false, failures: 0, queue: [], replaying: false })
  useCart.setState({ ...initialCart(Date.now()), ready: true })
  await exchangeTicket('test-ticket')
  original = useSession.getState().branchCode!
  posts = []
  server.events.on('request:start', ({ request }) => {
    if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/pos/orders')) {
      posts.push({ key: request.headers.get('Idempotency-Key'), branch: request.headers.get('X-Branch') })
    }
  })
})
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
  useSession.setState({ branchCode: original })
})

async function mount() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const boot = await api.get<Bootstrap>('/pos/bootstrap')
  client.setQueryData(bootstrapKey(), boot)
  const wrapper = ({ children }: PropsWithChildren) => <QueryClientProvider client={client}>{children}</QueryClientProvider>
  const hook = renderHook(() => useCheckout((sku) => sku), { wrapper })
  return { hook, client, boot }
}

function fillCart() {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && x.price > 1000 && (db.stock.get(x.sku) ?? 0) >= 5)!
  const product: CartProduct = { id: p.id, sku: p.sku, name: p.name, unitName: p.unitName, price: p.price, taxRate: p.taxRate, units: [{ unit: p.unitName, ratio: 1, price: p.price, isDefault: true }] }
  useCart.getState().addProduct(product, 1)
  return activeTab(useCart.getState())
}

const tabNow = (id: string) => useCart.getState().tabs.find((t) => t.id === id)!

describe('BRANCH_CHANGED trên màn bán (useCheckout)', () => {
  it('401 → làm mới phiên sang chi nhánh khác: trạng thái đối soát, tab giữ khoá + đơn, Gửi lại không gửi sang chi nhánh mới', async () => {
    const { hook } = await mount()
    const tab = fillCart()
    db.tokens.get(useSession.getState().accessToken!)!.expiresAt = 0
    server.events.on('request:start', ({ request }) => {
      if (new URL(request.url).pathname.endsWith('/pos/auth/refresh')) useSession.setState({ branchCode: OTHER })
    })

    act(() => hook.result.current.pay(tab, { mode: 'cash', cashGiven: 10_000_000 }))
    await waitFor(() => expect(hook.result.current.failure).not.toBeNull())

    expect(hook.result.current.failure).toMatchObject({ kind: 'uncertain', code: 'BRANCH_CHANGED' })
    const attempt = tabNow(tab.id).checkoutAttempt!
    expect(attempt).toBeDefined()
    expect(attempt.draft.branchCode).toBe(original)
    expect(posts).toEqual([{ key: attempt.idempotencyKey, branch: original }])
    expect(db.orders.size).toBe(0)

    // Gửi lại khi phiên đang ở chi nhánh khác: bị chặn, không có POST nào, tab vẫn khoá với đúng khoá cũ.
    act(() => hook.result.current.resend(tabNow(tab.id)))
    await waitFor(() => expect(toasts.error).toHaveBeenCalledWith('Đơn đang chờ thuộc chi nhánh khác. Hãy mở đúng chi nhánh để gửi lại.'))
    expect(posts).toHaveLength(1)
    expect(tabNow(tab.id).checkoutAttempt?.idempotencyKey).toBe(attempt.idempotencyKey)

    // Chuyển đơn đang treo sang bán dự phòng ở chi nhánh khác cũng bị chặn (phải đối soát chi nhánh trước).
    act(() => hook.result.current.sellAttemptInFallback(tabNow(tab.id), { lines: [], totals: { subtotal: 0, tax: 0, total: 0, untaxedSkus: [] }, promoDiscount: 0 } as never))
    expect(toasts.error).toHaveBeenCalledWith('Cần đối soát chi nhánh của đơn đang chờ trước khi chuyển sang bán dự phòng.')
    expect(useFallback.getState().queue).toEqual([])

    // Đối soát ở chi nhánh gốc: quay về rồi Gửi lại → cùng khoá, một đơn duy nhất, tab được làm trống.
    act(() => useSession.setState({ branchCode: original }))
    act(() => hook.result.current.resend(tabNow(tab.id)))
    await waitFor(() => expect(hook.result.current.result).not.toBeNull())
    expect(posts).toEqual([
      { key: attempt.idempotencyKey, branch: original },
      { key: attempt.idempotencyKey, branch: original },
    ])
    expect(db.orders.size).toBe(1)
    expect(hook.result.current.result?.order.id).toBe(attempt.draft.id)
    expect(tabNow(tab.id)?.checkoutAttempt).toBeUndefined()
  })

  it('đổi chi nhánh lúc đơn đang gửi, mất phản hồi: không gửi lại, tab giữ khoá; quay về chi nhánh gốc gửi lại nhận bản replay', async () => {
    setScenarios(['lost_response'])
    const { hook } = await mount()
    const tab = fillCart()
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/pos/orders')) useSession.setState({ branchCode: OTHER })
    })

    act(() => hook.result.current.pay(tab, { mode: 'cash', cashGiven: 10_000_000 }))
    // submitOrder chờ 500 ms trước lần thử kế tiếp rồi mới thấy chi nhánh đã đổi.
    await waitFor(() => expect(hook.result.current.failure).not.toBeNull(), { timeout: 3000 })

    expect(hook.result.current.failure).toMatchObject({ kind: 'uncertain', code: 'NETWORK_ERROR' })
    const attempt = tabNow(tab.id).checkoutAttempt!
    expect(posts).toEqual([{ key: attempt.idempotencyKey, branch: original }])
    expect(db.orders.get(attempt.draft.id)).toBeDefined()

    server.events.removeAllListeners()
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/pos/orders')) {
        posts.push({ key: request.headers.get('Idempotency-Key'), branch: request.headers.get('X-Branch') })
      }
    })
    act(() => useSession.setState({ branchCode: original }))
    act(() => hook.result.current.resend(tabNow(tab.id)))
    await waitFor(() => expect(hook.result.current.result).not.toBeNull())
    expect(hook.result.current.result).toMatchObject({ replayed: true })
    expect(posts.map((p) => p.key)).toEqual([attempt.idempotencyKey, attempt.idempotencyKey])
    expect(db.orders.size).toBe(1)
  })
})
