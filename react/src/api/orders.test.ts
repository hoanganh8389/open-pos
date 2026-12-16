import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { submitOrder } from './orders'
import { useSession } from './session'
import type { Bootstrap, OrderDraft, Product, StockLevel } from './types'

// Kiểm hợp đồng tạo đơn trên fake API (docs 04 §5, 06 §3, 11 phần idempotency).

const NO_WAIT = [0, 0, 0]
let boot: Bootstrap

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
})
afterEach(() => server.resetHandlers())

function productWithStock(min: number): Product {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && (db.stock.get(x.sku) ?? 0) >= min)
  if (!p) throw new Error('fixture thiếu sản phẩm phù hợp')
  return p
}

function draftFor(p: Product, qty: number, over: Partial<OrderDraft> = {}): OrderDraft {
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty, taxRate: p.taxRate }])
  return {
    id: uuidv7(),
    reservedCode: boot.reservedCodes.sale[0],
    businessDate: '2026-10-28',
    shiftId: boot.openShift!.id,
    exportReasonCode: 'XBA',
    customer: { retail: true },
    lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: qty, clientUnitPrice: p.price }],
    promotionSelections: [],
    payment: { mode: 'cash', cashGiven: total + 500 },
    clientTotal: total,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
    ...over,
  }
}

async function stockOf(sku: string) {
  const [level] = await api.get<StockLevel[]>('/pos/stock', { skus: sku })
  return level!
}

async function codeOf(promise: Promise<unknown>): Promise<string> {
  try {
    await promise
    return 'OK'
  } catch (err) {
    return err instanceof ApiError ? err.code : String(err)
  }
}

describe('bootstrap', () => {
  it('cấp dải số phiếu và báo core_version', () => {
    expect(boot.coreVersion).toBe(CORE_VERSION)
    expect(boot.reservedCodes.sale).toHaveLength(20)
    expect(boot.reservedCodes.sale[0]).toMatch(/^\d{2}001BT\d{5}$/)
  })

  it('tải lại trang trả lại dải số máy đang giữ, không cấp thêm', async () => {
    const again = await api.get<Bootstrap>('/pos/bootstrap')
    expect(again.reservedCodes.sale).toEqual(boot.reservedCodes.sale)
  })
})

describe('POST /pos/orders', () => {
  it('tạo đơn tiền mặt: dùng số đã giữ, trừ tồn, tính tiền thối', async () => {
    const p = productWithStock(5)
    const before = (await stockOf(p.sku)).available
    const res = await submitOrder(draftFor(p, 2), uuidv7())
    expect(res.order.code).toBe(boot.reservedCodes.sale[0])
    expect(res.order.payment.change).toBe(500)
    expect(res.nextReservedCodes).toHaveLength(1)
    expect((await stockOf(p.sku)).available).toBe(before - 2)
  })

  it('cùng key, cùng nội dung → replay, không trừ tồn hai lần', async () => {
    const p = productWithStock(5)
    const draft = draftFor(p, 1)
    const key = uuidv7()
    const first = await submitOrder(draft, key)
    const after = (await stockOf(p.sku)).available
    const again = await submitOrder(draft, key)
    expect(again.replayed).toBe(true)
    expect(again.order.code).toBe(first.order.code)
    expect((await stockOf(p.sku)).available).toBe(after)
  })

  it('cùng key, khác nội dung → IDEMPOTENCY_MISMATCH', async () => {
    const p = productWithStock(5)
    const key = uuidv7()
    await submitOrder(draftFor(p, 1), key)
    expect(await codeOf(submitOrder(draftFor(p, 2), key))).toBe('IDEMPOTENCY_MISMATCH')
  })

  it('trùng id đơn với key mới → trả đơn đã có', async () => {
    const p = productWithStock(5)
    const draft = draftFor(p, 1)
    const first = await submitOrder(draft, uuidv7())
    const after = (await stockOf(p.sku)).available
    const second = await submitOrder(draft, uuidv7())
    expect(second.order.id).toBe(first.order.id)
    expect((await stockOf(p.sku)).available).toBe(after)
  })

  it('thiếu tồn → OUT_OF_STOCK kèm số còn', async () => {
    const p = productWithStock(1)
    const available = (await stockOf(p.sku)).available
    const err = await submitOrder(draftFor(p, available + 1), uuidv7()).catch((e: ApiError) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).code).toBe('OUT_OF_STOCK')
    expect((err as ApiError).details).toEqual([{ sku: p.sku, available }])
  })

  it('giá client lệch server → PRICE_CHANGED', async () => {
    const p = productWithStock(1)
    const draft = draftFor(p, 1)
    draft.lines[0]!.clientUnitPrice = p.price - 1
    expect(await codeOf(submitOrder(draft, uuidv7()))).toBe('PRICE_CHANGED')
  })

  it('khách trả đúng giá niêm yết; thuế tách ngược theo thuế suất của kế toán', async () => {
    const p = productWithStock(2)
    const res = await submitOrder(draftFor(p, 2), uuidv7())
    expect(res.order.total).toBe(p.price * 2)
    expect(res.order.subtotal).toBe(Math.round((p.price * 2) / (1 + p.taxRate! / 100)))
    expect(res.order.subtotal + res.order.taxTotal).toBe(res.order.total)
  })

  it('mặt hàng chưa khai thuế → TAX_NOT_DECLARED', async () => {
    // Fixture thật: mã có giá đều đã khai thuế (32 mã chưa khai đều là quà 0đ), nên tự gỡ thuế một mã.
    const p = productWithStock(1)
    p.taxRate = null
    const err = await submitOrder(draftFor(p, 1), uuidv7()).catch((e: ApiError) => e)
    expect((err as ApiError).code).toBe('TAX_NOT_DECLARED')
    expect((err as ApiError).details).toEqual([{ sku: p.sku }])
  })

  it('khách mới (SĐT + tên) được tạo khi chốt đơn; lần sau dùng lại theo SĐT', async () => {
    const p = productWithStock(5)
    const first = await submitOrder(draftFor(p, 1, { customer: { phone: '0909 777 888', name: 'Khách Mới Test' } }), uuidv7())
    expect(first.order.customer).toMatchObject({ name: 'Khách Mới Test', phone: '0909777888' })
    expect(first.order.customer.id).not.toBe('')
    const again = await submitOrder(draftFor(p, 1, { customer: { phone: '0909777888', name: 'Tên khác' } }), uuidv7())
    expect(again.order.customer.id).toBe(first.order.customer.id)
    expect(db.customers.find((c) => c.id === first.order.customer.id)?.orderCount).toBe(2)
  })

  it('khách đã có theo id; khách lẻ; SĐT sai thì từ chối', async () => {
    const p = productWithStock(5)
    const known = db.customers[0]!
    expect((await submitOrder(draftFor(p, 1, { customer: { partnerId: known.id } }), uuidv7())).order.customer.name).toBe(known.name)
    expect((await submitOrder(draftFor(p, 1), uuidv7())).order.customer).toEqual({ id: '', name: 'Khách lẻ', phone: '' })
    expect(await codeOf(submitOrder(draftFor(p, 1, { customer: { phone: '0909', name: 'X' } }), uuidv7()))).toBe('VALIDATION_ERROR')
  })

  it('khách đưa thiếu tiền → CASH_INSUFFICIENT', async () => {
    const p = productWithStock(1)
    expect(await codeOf(submitOrder(draftFor(p, 1, { payment: { mode: 'cash', cashGiven: 0 } }), uuidv7()))).toBe(
      'CASH_INSUFFICIENT',
    )
  })

  it('chia tiền: tổng các phần đúng tổng đơn; voucher bội số mệnh giá; hình thức lạ bị từ chối', async () => {
    const p = productWithStock(1)
    const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 1, taxRate: p.taxRate }])
    const vouchers = Math.floor((total - 1) / 20000)
    const parts = [
      { method: 'voucher_20k', amount: vouchers * 20000, voucherCount: vouchers },
      { method: 'cash', amount: total - vouchers * 20000 },
    ]
    const ok = await submitOrder(draftFor(p, 1, { payment: { mode: 'split', parts } }), uuidv7())
    expect(ok.order.payment).toEqual({ mode: 'split', parts })
    const split = (parts: { method: string; amount: number; voucherCount?: number }[]) =>
      codeOf(submitOrder(draftFor(p, 1, { payment: { mode: 'split', parts } }), uuidv7()))
    expect(await split([{ method: 'cash', amount: total - 1 }])).toBe('VALIDATION_ERROR')
    expect(await split([{ method: 'bogus', amount: total }])).toBe('VALIDATION_ERROR')
    expect(await split([{ method: 'voucher_20k', amount: total, voucherCount: 1 }])).toBe('VALIDATION_ERROR')
  })

  it('mất response lần đầu → tự gửi lại cùng key, nhận bản replay', async () => {
    setScenarios(['lost_response'])
    const p = productWithStock(5)
    const res = await submitOrder(draftFor(p, 1), uuidv7(), { retryDelaysMs: NO_WAIT })
    expect(res.attempts).toBe(2)
    expect(res.replayed).toBe(true)
    expect(db.orders.size).toBe(1)
  })

  it('IN_PROGRESS → chờ rồi gửi lại đúng request', async () => {
    setScenarios(['in_progress'])
    const p = productWithStock(5)
    const res = await submitOrder(draftFor(p, 1), uuidv7(), { retryDelaysMs: NO_WAIT })
    expect(res.attempts).toBe(2)
    expect(res.order.status).toBe('completed')
  })

  it('đơn offline thiếu tồn vẫn được nhận, gắn cờ oversold', async () => {
    const p = productWithStock(1)
    const available = (await stockOf(p.sku)).available
    const draft = draftFor(p, available + 3, { offlineCreatedAt: new Date().toISOString() })
    const res = await submitOrder(draft, uuidv7())
    expect(res.order.flags.oversold).toBe(true)
    expect((await stockOf(p.sku)).available).toBe(-3)
  })

  it('đơn QR giữ tồn khi chờ trả tiền, huỷ thì nhả', async () => {
    const p = productWithStock(5)
    const before = (await stockOf(p.sku)).available
    const res = await submitOrder(draftFor(p, 2, { payment: { mode: 'qr' } }), uuidv7())
    expect(res.order.status).toBe('awaiting_payment')
    expect(await stockOf(p.sku)).toMatchObject({ available: before - 2, held: 2 })
    await api.post(`/pos/orders/${res.order.id}/cancel`, {}, { idempotencyKey: uuidv7() })
    expect(await stockOf(p.sku)).toMatchObject({ available: before, held: 0 })
  })
})

describe('phiên', () => {
  it('access token hết hạn → tự refresh rồi gọi lại', async () => {
    const old = useSession.getState().accessToken!
    db.tokens.get(old)!.expiresAt = 0
    await expect(api.get<Bootstrap>('/pos/bootstrap')).resolves.toBeTruthy()
    expect(useSession.getState().accessToken).not.toBe(old)
  })
})

it('keeps the original draft on replay even if the caller edits the cart', async () => {
  setScenarios(['lost_response'])
  const draft = draftFor(productWithStock(5), 1)
  const result = await submitOrder(draft, uuidv7(), {
    retryDelaysMs: NO_WAIT,
    onRetry: () => { draft.lines[0]!.unitQty = 2 },
  })
  expect(result.replayed).toBe(true)
  expect(db.orders.size).toBe(1)
})

it('stops replay if the active branch changes while waiting', async () => {
  setScenarios(['lost_response'])
  const branchCode = useSession.getState().branchCode
  try {
    const request = submitOrder(draftFor(productWithStock(5), 1), uuidv7(), {
      retryDelaysMs: NO_WAIT,
      onRetry: () => useSession.setState({ branchCode: 'OTHER' }),
    })
    await expect(request).rejects.toBeInstanceOf(ApiError)
    expect(db.orders.size).toBe(1)
  } finally {
    useSession.setState({ branchCode })
  }
})

it('reconciles two concurrent identical requests without reserving stock twice', async () => {
  const product = productWithStock(5)
  const before = (await stockOf(product.sku)).available
  const draft = draftFor(product, 1)
  const key = uuidv7()
  const attempts = await Promise.all([
    submitOrder(draft, key, { retryDelaysMs: NO_WAIT }),
    submitOrder(draft, key, { retryDelaysMs: NO_WAIT }),
  ])
  expect(attempts.map(result => result.order.id)).toEqual([draft.id, draft.id])
  expect(attempts.filter(result => result.replayed)).toHaveLength(1)
  expect(db.orders.size).toBe(1)
  expect((await stockOf(product.sku)).available).toBe(before - 1)
})
