import 'fake-indexeddb/auto'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, uuidv7 } from '@tgs/pos-core'
import { useSession } from '@/api/session'
import { posDb } from '@/infrastructure/posDb'
import { exchangeTicket } from '@/api/auth'
import { ApiError, api } from '@/api/client'
import { einvoice } from '@/api/einvoice'
import { submitOrder } from '@/api/orders'
import type { Bootstrap, OrderDraft } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import type { PricedTab } from '@/features/promotions/pricing'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { buildLocalOrder } from './localOrder'
import { saveToWp, useFallback } from '@/application/fallbackStore'

// Chế độ dự phòng (D4; docs 16): API kế toán chết → đơn dựng trên máy, ghi hàng đợi + WP; sống lại → phát lại không trùng.

let boot: Bootstrap
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  await posDb.kv.clear()
  resetDb()
  setScenarios([])
  setLatency(0)
  useFallback.setState({ active: false, manual: false, failures: 0, queue: [], replaying: false })
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
})
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
})

/** Hoá đơn đã tính (như màn bán): 2 dòng, một dòng giảm tay 5.000đ. */
function sample(): { draft: OrderDraft; priced: PricedTab } {
  const ps = db.products.filter((x) => x.sendTax && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 3).slice(0, 2)
  const lines = ps.map((p, i) => ({
    lineId: uuidv7(), productId: p.id, sku: p.sku, name: p.name, unitName: p.unitName, unitRatio: 1, unitPrice: p.price, qty: 2, taxRate: p.taxRate,
    ...(i === 1 ? { manualDiscount: { kind: 'amount' as const, value: 5000 } } : {}), promoDiscount: 0,
  }))
  const priced = { lines, totals: { subtotal: 0, tax: 0, total: 0, untaxedSkus: [] }, promoDiscount: 0 } as unknown as PricedTab
  const draftLines = lines.map((l) => ({ lineId: l.lineId, productId: l.productId, sku: l.sku, unitName: l.unitName, unitQty: l.qty, clientUnitPrice: l.unitPrice, ...(l.manualDiscount ? { manualDiscount: l.manualDiscount, manualReason: 'khách VIP' } : {}) }))
  const order = buildLocalOrder({ id: uuidv7(), businessDate: localBusinessDate(), payment: { mode: 'cash', cashGiven: 0 }, customer: { retail: true }, lines: draftLines } as unknown as OrderDraft, priced)
  const draft: OrderDraft = {
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA', customer: { retail: true },
    lines: draftLines,
    promotionSelections: [], payment: { mode: 'cash', cashGiven: order.total + 3000 }, clientTotal: order.total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }
  return { draft, priced }
}

describe('chế độ dự phòng', () => {
  it('đơn dựng trên máy ra đúng tiền / thuế / mã phiếu như server tính', async () => {
    const { draft, priced } = sample()
    const local = buildLocalOrder(draft, priced)
    const { order } = await submitOrder(draft, uuidv7())
    expect(local.code).toBe(order.code)
    expect([local.subtotal, local.taxTotal, local.total]).toEqual([order.subtotal, order.taxTotal, order.total])
    expect(local.lines.map((l) => [l.amount, l.taxAmount])).toEqual(order.lines.map((l) => [l.amount, l.taxAmount]))
    expect(local.payment).toMatchObject({ mode: 'cash', change: 3000 })
  })

  it('API kế toán lỗi 3 lần liên tiếp → tự bật dự phòng', () => {
    const f = useFallback.getState()
    expect([f.noteFailure(), useFallback.getState().noteFailure(), useFallback.getState().noteFailure()]).toEqual([false, false, true])
    expect(useFallback.getState().active).toBe(true)
  })

  it('pg_down: đơn vào hàng đợi + WP (hoá đơn phát hành được trong ngày); sống lại → phát lại, server nhận đúng id, không trùng', async () => {
    setScenarios(['pg_down'])
    const { draft, priced } = sample()
    expect(await submitOrder(draft, uuidv7(), { retryDelaysMs: [] }).catch((e: ApiError) => e.code)).toBe('SOURCE_A_UNAVAILABLE')
    const key = uuidv7()
    const order = buildLocalOrder(draft, priced)
    const queued = { ...draft, offlineCreatedAt: new Date().toISOString() }
    await useFallback.getState().enqueue({ key, draft: queued, order, wpSaved: false, tries: 0, queuedAt: new Date().toISOString() })
    expect(await saveToWp(order, { paymentNames: { cash: 'Tiền mặt' } })).toBe(true)
    // WP có phiếu tạm → hoá đơn điện tử phát hành được dù kế toán chết.
    const sale = await einvoice.sale(order.id)
    expect(sale.mirrored).toBe(true)
    expect(await einvoice.issue({ saleLedgerId: sale.saleLedgerId!, customer: {}, excludedItemIds: [], forceUnder24: false })).toMatchObject({ ok: true })
    expect(await useFallback.getState().replay()).toMatchObject({ sent: 0, left: 1, pending: 0 })

    setScenarios([])
    useFallback.setState({ active: true })
    expect(await useFallback.getState().replay()).toMatchObject({ sent: 1, left: 0, pending: 0 })
    expect(useFallback.getState().active).toBe(false)
    expect(db.orders.get(draft.id)).toMatchObject({ code: order.code, total: order.total, status: 'completed' })
    // Phát lại lần nữa (máy khác / mạng chập chờn) không sinh đơn thứ hai.
    await submitOrder(queued, key)
    expect([...db.orders.values()].filter((o) => o.code === order.code)).toHaveLength(1)
    // Phiếu bán bản sao giữ nguyên id (hoá đơn đã phát hành vẫn gắn đúng phiếu).
    expect((await einvoice.sale(order.id)).saleLedgerId).toBe(sale.saleLedgerId)
  })

  // [2026-12-01 02:10 PM Võ Hoàng] NT-BH-077 (L2): đơn tạm dựng từ đơn đã gửi (đóng băng), không từ bảng tính hiện tại (đóng góp)
  it('NT-BH-077 L2: đơn đã gửi có giảm 10.000 + quà, bảng tính hiện tại mất khuyến mại → đơn tạm vẫn = tiền đã thu, có dòng quà, in tên khách', () => {
    const p = db.products.find((x) => x.sendTax && x.taxRate !== null && x.price >= 50000)!
    const q = db.products.find((x) => x.sku !== p.sku && x.taxRate !== null)!
    const draft = {
      id: uuidv7(), reservedCode: 'CN02BT10200', businessDate: localBusinessDate(), payment: { mode: 'cash', cashGiven: 200_000 }, customer: { partnerId: 'KH1' }, clientTotal: 2 * p.price - 10_000,
      lines: [
        { lineId: 'l1', productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 2, clientUnitPrice: p.price, promoDiscount: 10_000, policyRef: { key: 'KM1', version: 1, line: 'discount' } },
        { lineId: 'g1', productId: q.id, sku: q.sku, unitName: q.unitName, unitQty: 1, clientUnitPrice: 0, isGift: true, giftKey: 'core:KM2:' + q.sku, policyRef: { key: 'KM2', version: 1, line: 'gift' } },
      ],
    } as unknown as OrderDraft
    // Bảng tính hiện tại (khuyến mại đã mất vì mất mạng): chỉ dòng bán, không giảm, không quà.
    const now = { lines: [{ lineId: 'l1', productId: p.id, sku: p.sku, name: p.name, unitName: p.unitName, unitRatio: 1, unitPrice: p.price, qty: 2, taxRate: p.taxRate, promoDiscount: 0, sendTax: true }], totals: {}, promoDiscount: 0 } as unknown as PricedTab
    const o = buildLocalOrder(draft, now, new Date(), { name: 'Chị Hoa', phone: '0909071072' })
    expect(o.total).toBe(2 * p.price - 10_000)
    expect(o.code).toBe('CN02BT10200')
    expect(o.lines.find((l) => l.lineId === 'l1')).toMatchObject({ promoDiscount: 10_000, name: p.name })
    expect([...o.lines, ...(o.zBill?.lines ?? [])].find((l) => l.lineId === 'g1')).toMatchObject({ isGift: true, amount: 0 })
    expect(o.customer).toMatchObject({ id: 'KH1', name: 'Chị Hoa', phone: '0909071072' })
  })

  it('NT-BH-077: hết phiên (401) khi gửi bù → dừng, báo tải lại trang; không tăng số lần thử', async () => {
    const { draft, priced } = sample()
    const order = buildLocalOrder(draft, priced)
    await useFallback.getState().enqueue({ key: uuidv7(), draft: { ...draft, offlineCreatedAt: new Date().toISOString() }, order, wpSaved: true, tries: 0, queuedAt: new Date().toISOString() })
    const { useSession } = await import('@/api/session')
    useSession.setState({ accessToken: 'het-han', refreshToken: null })
    setScenarios(['session_expired'])
    const r = await useFallback.getState().replay()
    setScenarios([])
    expect(r).toMatchObject({ sent: 0, left: 1 })
    expect(useFallback.getState().authExpired).toBe(true)
    expect(useFallback.getState().queue[0]!.tries).toBe(0)
  })
})

it('restores only the original branch queue and replays with the same key', async () => {
  const { draft, priced } = sample()
  const original = useSession.getState().branchCode!
  const queued = { ...draft, branchCode: original, offlineCreatedAt: new Date().toISOString() }
  const key = uuidv7()
  await useFallback.getState().enqueue({ key, draft: queued, order: buildLocalOrder(queued, priced), wpSaved: false, tries: 0, queuedAt: queued.offlineCreatedAt })
  const posted: string[] = []
  server.events.on('request:start', ({ request }) => {
    if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/pos/orders')) {
      posted.push(request.headers.get('Idempotency-Key') ?? '')
    }
  })

  useSession.setState({ branchCode: 'OTHER-SHOP' })
  await useFallback.getState().load()
  expect(useFallback.getState().queue).toEqual([])
  expect(await useFallback.getState().replay()).toMatchObject({ sent: 0, left: 0 })
  expect(posted).toEqual([])

  useSession.setState({ branchCode: original })
  await useFallback.getState().load()
  expect(useFallback.getState().queue[0]?.draft).toEqual(queued)
  expect(await useFallback.getState().replay()).toMatchObject({ sent: 1, left: 0 })
  expect(posted).toEqual([key])
})

it('retains unscoped old orders without replaying them under an assumed branch', async () => {
  const { draft, priced } = sample()
  const entry = { key: 'old-key', draft, order: buildLocalOrder(draft, priced), wpSaved: false, tries: 0, queuedAt: new Date().toISOString() }
  await posDb.kv.put({ key: 'fallbackQueue', value: [entry] })
  await useFallback.getState().load()
  expect(useFallback.getState().legacyCount).toBe(1)
  expect(await useFallback.getState().replay()).toMatchObject({ sent: 0 })
  expect((await posDb.kv.get('fallbackQueue'))?.value).toEqual([entry])
})

it('stops a replay after the active branch switches and leaves the other order queued', async () => {
  const first = sample()
  const second = sample()
  const original = useSession.getState().branchCode!
  for (const { draft, priced } of [first, second]) {
    const queued = { ...draft, branchCode: original, offlineCreatedAt: new Date().toISOString() }
    await useFallback.getState().enqueue({ key: uuidv7(), draft: queued, order: buildLocalOrder(queued, priced), wpSaved: false, tries: 0, queuedAt: queued.offlineCreatedAt })
  }
  let writes = 0
  server.events.on('request:start', ({ request }) => {
    if (request.method !== 'POST' || !new URL(request.url).pathname.endsWith('/pos/orders')) return
    writes++
    useSession.setState({ branchCode: 'OTHER-SHOP' })
  })

  expect(await useFallback.getState().replay()).toMatchObject({ sent: 1, left: 1 })
  expect(writes).toBe(1)
  useSession.setState({ branchCode: original })
  await useFallback.getState().load()
  expect(useFallback.getState().queue.map(q => q.draft.id)).toEqual([second.draft.id])
})
