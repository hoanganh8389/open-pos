import 'fake-indexeddb/auto'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { classifyFailure } from '@/features/checkout/checkout'
import { buildLocalOrder } from '@/features/fallback/localOrder'
import type { PricedTab } from '@/features/promotions/pricing'
import { useFallback } from '@/application/fallbackStore'
import { loadBootSnapshot, saveBootSnapshot } from '@/infrastructure/bootSnapshot'
import { posBranchScope } from '@/infrastructure/posBranchScope'
import { posDb } from '@/infrastructure/posDb'
import { bootstrapKey } from '@/application/useBootstrap'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { submitOrder } from './orders'
import { useSession } from './session'
import type { Bootstrap, OrderDraft, Product } from './types'

// REGRESSIONS.md BRANCH_CHANGED (P0) — GATE-1-F1. Tái hiện tình huống đổi chi nhánh giữa lúc gửi một lệnh tài chính có
// Idempotency-Key: kết quả để ở trạng thái "chưa rõ" (đối soát), giữ nguyên khoá + payload, không gửi lại sang chi nhánh mới,
// hàng đợi dự phòng giữ đơn ở phạm vi chi nhánh gốc, bootstrap / bản lưu của chi nhánh cũ không dùng cho chi nhánh mới.
// Chỉ thêm test, không đổi logic bán (LUAT-TOI-THUONG I-0).

const NO_WAIT = [0, 0, 0]
const OTHER = 'OTHER-SHOP'
let boot: Bootstrap
let original: string

type Sent = { path: string; key: string | null; branch: string | null; bodyBranch?: string }
let sent: Sent[] = []

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  await posDb.kv.clear()
  resetDb()
  setScenarios([])
  setLatency(0)
  useFallback.setState({ active: false, manual: false, failures: 0, queue: [], replaying: false })
  await exchangeTicket('test-ticket')
  original = useSession.getState().branchCode!
  boot = await api.get<Bootstrap>('/pos/bootstrap')
  sent = []
  server.events.on('request:start', ({ request }) => {
    const path = new URL(request.url).pathname
    if (request.method !== 'POST' || !path.endsWith('/pos/orders')) return
    const entry: Sent = { path, key: request.headers.get('Idempotency-Key'), branch: request.headers.get('X-Branch') }
    sent.push(entry)
    void request.clone().json().then((b: { branchCode?: string }) => { entry.bodyBranch = b.branchCode }, () => undefined)
  })
})
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
  setScenarios([])
})

function product(min = 5): Product {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && (db.stock.get(x.sku) ?? 0) >= min)
  if (!p) throw new Error('fixture thiếu sản phẩm phù hợp')
  return p
}

function draftFor(p: Product, over: Partial<OrderDraft> = {}): OrderDraft {
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 1, taxRate: p.taxRate }])
  return {
    id: uuidv7(),
    reservedCode: boot.reservedCodes.sale[0],
    businessDate: '2026-10-28',
    shiftId: boot.openShift!.id,
    exportReasonCode: 'XBA',
    customer: { retail: true },
    lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price }],
    promotionSelections: [],
    payment: { mode: 'cash', cashGiven: total + 500 },
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
    branchCode: original,
    ...over,
  }
}

/** Phiên hết hạn ngay trước lệnh ghi: máy chủ trả 401, client làm mới phiên rồi mới quyết có gửi lại không. */
function expireAccessToken() {
  db.tokens.get(useSession.getState().accessToken!)!.expiresAt = 0
}

/** Trong lúc làm mới phiên (vé SSO mới / người dùng chọn cửa hàng khác ở tab khác), phiên chuyển sang chi nhánh khác. */
function switchBranchDuringRefresh() {
  server.events.on('request:start', ({ request }) => {
    if (new URL(request.url).pathname.endsWith('/pos/auth/refresh')) useSession.setState({ branchCode: OTHER })
  })
}

async function failureOf(promise: Promise<unknown>): Promise<unknown> {
  try {
    await promise
  } catch (err) {
    return err
  }
  throw new Error('expected the request to fail')
}

describe('BRANCH_CHANGED: 401 → làm mới phiên sang chi nhánh khác', () => {
  it('không phát lại lệnh có khoá sang chi nhánh mới; báo BRANCH_CHANGED, kết quả "chưa rõ" để đối soát', async () => {
    const draft = draftFor(product())
    const key = uuidv7()
    expireAccessToken()
    switchBranchDuringRefresh()

    const err = await failureOf(submitOrder(draft, key, { retryDelaysMs: NO_WAIT }))

    expect(err).toBeInstanceOf(ApiError)
    expect(err).toMatchObject({ code: 'BRANCH_CHANGED', status: 409 })
    // Chỉ một POST (lần bị 401), gửi ở chi nhánh gốc; không có POST nào mang X-Branch của chi nhánh mới.
    expect(sent.map((s) => [s.key, s.branch])).toEqual([[key, original]])
    expect(sent.some((s) => s.branch === OTHER)).toBe(false)
    expect(db.orders.size).toBe(0)
    // Màn bán thấy trạng thái đối soát (uncertain giữ khoá, chỉ cho "Gửi lại"), không phải "bị từ chối" (mở giỏ, khoá mới).
    expect(classifyFailure(err)).toMatchObject({ kind: 'uncertain', code: 'BRANCH_CHANGED' })
  })

  it('đối soát ở chi nhánh gốc: quay về đúng chi nhánh rồi gửi lại cùng khoá + cùng payload → một đơn duy nhất', async () => {
    const draft = draftFor(product())
    const key = uuidv7()
    expireAccessToken()
    switchBranchDuringRefresh()
    await failureOf(submitOrder(draft, key, { retryDelaysMs: NO_WAIT }))
    server.events.removeAllListeners()
    sent = []
    server.events.on('request:start', ({ request }) => {
      const path = new URL(request.url).pathname
      if (request.method === 'POST' && path.endsWith('/pos/orders')) sent.push({ path, key: request.headers.get('Idempotency-Key'), branch: request.headers.get('X-Branch') })
    })

    useSession.setState({ branchCode: original })
    const res = await submitOrder(draft, key, { retryDelaysMs: NO_WAIT })

    expect(res.order.id).toBe(draft.id)
    expect(sent).toEqual([expect.objectContaining({ key, branch: original })])
    expect(db.orders.size).toBe(1)
  })

  it('đối chứng: làm mới phiên cùng chi nhánh thì gửi lại một lần với đúng khoá cũ', async () => {
    const draft = draftFor(product())
    const key = uuidv7()
    expireAccessToken()

    const res = await submitOrder(draft, key, { retryDelaysMs: NO_WAIT })

    expect(res.order.id).toBe(draft.id)
    expect(sent.map((s) => [s.key, s.branch])).toEqual([[key, original], [key, original]])
    expect(db.orders.size).toBe(1)
  })

  it('lệnh đọc không có khoá vẫn đi tiếp sau khi làm mới phiên (chỉ chặn lệnh ghi có Idempotency-Key)', async () => {
    expireAccessToken()
    switchBranchDuringRefresh()
    await expect(api.get('/pos/stock', { skus: product().sku })).resolves.toBeTruthy()
  })
})

describe('BRANCH_CHANGED: đổi chi nhánh khi đơn đang gửi / giữa các lần tự gửi lại', () => {
  it('đổi chi nhánh lúc POST đang bay, mất phản hồi → không gửi lại, giữ kết quả chưa rõ; đơn nằm ở chi nhánh gốc', async () => {
    setScenarios(['lost_response'])
    const draft = draftFor(product())
    const key = uuidv7()
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/pos/orders')) useSession.setState({ branchCode: OTHER })
    })

    const err = await failureOf(submitOrder(draft, key, { retryDelaysMs: NO_WAIT }))

    expect(err).toMatchObject({ code: 'NETWORK_ERROR' })
    expect(classifyFailure(err).kind).toBe('uncertain')
    expect(sent).toHaveLength(1)
    expect(sent[0]).toMatchObject({ key, branch: original })
    // Máy chủ đã tạo đơn ở chi nhánh gốc trước khi mất phản hồi: đối soát bằng id + khoá ở chi nhánh gốc, không tạo trùng.
    expect(db.orders.get(draft.id)?.id).toBe(draft.id)
    server.events.removeAllListeners()
    useSession.setState({ branchCode: original })
    const replay = await submitOrder(draft, key, { retryDelaysMs: NO_WAIT })
    expect(replay).toMatchObject({ replayed: true, attempts: 1 })
    expect(db.orders.size).toBe(1)
  })

  it('đổi chi nhánh giữa hai lần thử (IN_PROGRESS) → dừng, không có lần gửi thứ hai', async () => {
    setScenarios(['in_progress'])
    const draft = draftFor(product())
    const key = uuidv7()

    const err = await failureOf(submitOrder(draft, key, {
      retryDelaysMs: NO_WAIT,
      onRetry: () => useSession.setState({ branchCode: OTHER }),
    }))

    expect(err).toMatchObject({ code: 'IN_PROGRESS' })
    expect(classifyFailure(err).kind).toBe('uncertain')
    expect(sent.map((s) => s.key)).toEqual([key])
    expect(sent.some((s) => s.branch === OTHER)).toBe(false)
  })

  it('payload giữ chi nhánh của lúc bấm thanh toán dù phiên đã đổi trước khi gửi', async () => {
    const draft = draftFor(product())
    const key = uuidv7()
    useSession.setState({ branchCode: OTHER })
    try {
      // submitOrder là lớp thấp: chặn gửi khi phạm vi lệch nằm ở useCheckout.send (xem branchChanged.checkout.test.tsx).
      await submitOrder(draft, key, { retryDelaysMs: NO_WAIT })
      await new Promise((r) => setTimeout(r, 0))
      expect(sent).toHaveLength(1)
      // Chi nhánh trong thân đơn là chi nhánh gốc (không bị thay bằng chi nhánh của phiên mới).
      expect(sent.every((s) => s.bodyBranch === original)).toBe(true)
    } finally {
      useSession.setState({ branchCode: original })
    }
  })
})

describe('BRANCH_CHANGED: hàng đợi dự phòng và bootstrap theo phạm vi chi nhánh', () => {
  function queued() {
    const p = product(3)
    const draft = draftFor(p, { offlineCreatedAt: new Date().toISOString() })
    const priced = { lines: [], totals: { subtotal: 0, tax: 0, total: draft.clientTotal, untaxedSkus: [] }, promoDiscount: 0 } as unknown as PricedTab
    return { key: uuidv7(), draft, order: buildLocalOrder(draft, priced), wpSaved: false, tries: 0, queuedAt: draft.offlineCreatedAt! }
  }

  it('đang gửi bù thì đổi chi nhánh → dừng; đơn còn lại vẫn ở hàng đợi của chi nhánh gốc, không gửi sang chi nhánh mới', async () => {
    const first = queued()
    const second = queued()
    await useFallback.getState().enqueue(first)
    await useFallback.getState().enqueue(second)
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/pos/orders')) useSession.setState({ branchCode: OTHER })
    })

    expect(await useFallback.getState().replay()).toMatchObject({ sent: 1, left: 1 })

    expect(sent.map((s) => [s.key, s.branch])).toEqual([[first.key, original]])
    const originalKey = 'fallbackQueue:v2:' + posBranchScope(original)
    const otherKey = 'fallbackQueue:v2:' + posBranchScope(OTHER)
    const stored = (await posDb.kv.get(originalKey))?.value as { key: string; draft: OrderDraft }[]
    expect(stored.map((q) => [q.key, q.draft.id])).toEqual([[second.key, second.draft.id]])
    expect((await posDb.kv.get(otherKey))?.value ?? []).toEqual([])
    // Ở chi nhánh mới: không thấy, không gửi đơn của chi nhánh gốc.
    await useFallback.getState().load()
    expect(useFallback.getState().queue).toEqual([])
    expect(await useFallback.getState().replay()).toMatchObject({ sent: 0 })
    expect(sent).toHaveLength(1)
    // Quay lại chi nhánh gốc: gửi bù đơn còn lại với đúng khoá cũ.
    useSession.setState({ branchCode: original })
    await useFallback.getState().load()
    expect(await useFallback.getState().replay()).toMatchObject({ sent: 1, left: 0 })
    expect(sent.map((s) => [s.key, s.branch])).toEqual([[first.key, original], [second.key, original]])
  })

  it('bootstrap và bản lưu bootstrap của chi nhánh cũ không dùng cho chi nhánh mới', async () => {
    const user = useSession.getState().user!.id
    const keyBefore = bootstrapKey()
    await saveBootSnapshot({ branch: original, user, wordpress: null }, boot, '2026-10-28')
    useSession.setState({ branchCode: OTHER })
    try {
      // Khoá cache React Query đổi theo chi nhánh: dữ liệu ca / dải số của chi nhánh cũ không được đọc ở chi nhánh mới.
      expect(bootstrapKey()).not.toEqual(keyBefore)
      expect(bootstrapKey()[1]).toBe(OTHER)
      expect(await loadBootSnapshot({ branch: OTHER, user, wordpress: null }, '2026-10-28')).toBeNull()
      expect(await loadBootSnapshot({ branch: original, user, wordpress: null }, '2026-10-28')).toMatchObject({ branch: { code: original } })
      // Bản lưu chỉ nhận đúng chi nhánh ghi trong dữ liệu (không lưu nhầm bootstrap chi nhánh cũ dưới tên chi nhánh mới).
      await saveBootSnapshot({ branch: OTHER, user, wordpress: null }, boot, '2026-10-28')
      expect(await loadBootSnapshot({ branch: OTHER, user, wordpress: null }, '2026-10-28')).toBeNull()
    } finally {
      useSession.setState({ branchCode: original })
    }
  })
})
