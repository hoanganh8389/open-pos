import { HttpResponse, http } from 'msw'
import { matchesAllWords, normalizePhone, requestHash, uuidv7 } from '@tgs/pos-core'
import type { Dashboard, MethodAmount, Order, Returnable, ReturnableLine, ReturnDraft, ReturnOrder, ShiftCloseDraft, ShiftReport, ShiftSummary } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { PAYMENT_METHODS, SALE_SOURCES, db, nextReturnCode } from '../../db'
import { fail, guard, ok, url } from '../../respond'

// 🧪 FAKE nhóm B: màn sau bán (Đơn hàng, Hoàn hàng, Khách hàng, Tổng quan, Chốt ca). Hợp đồng: docs 06 §2.6, §2.11,
// §2.12. Bản thật: module `pos` đọc PG. Chỉ là dữ liệu trong bộ nhớ — tải lại trang là mất.

const methodName = (code: string) => PAYMENT_METHODS.find((m) => m.code === code)?.name ?? code
const methodKind = (code: string) => PAYMENT_METHODS.find((m) => m.code === code)?.kind

/** Tiền đơn theo hình thức thanh toán (tiền mặt đã trừ tiền thối). */
export function paymentParts(o: Order): { method: string; amount: number }[] {
  const p = o.payment
  if (p.mode === 'split') return p.parts.map((x) => ({ method: x.method, amount: x.amount }))
  return [{ method: p.mode, amount: o.total }]
}

function sumByMethod(parts: { method: string; amount: number }[]): MethodAmount[] {
  const map = new Map<string, number>()
  for (const x of parts) map.set(x.method, (map.get(x.method) ?? 0) + x.amount)
  return [...map].map(([method, amount]) => ({ method, name: methodName(method), amount }))
}

function inRange(date: string, from?: string | null, to?: string | null) {
  return (!from || date >= from) && (!to || date <= to)
}

function paged<T>(list: T[], params: URLSearchParams, sums?: Record<string, number>) {
  const page = Math.max(1, Number(params.get('page') ?? 1) || 1)
  const pageSize = Math.min(200, Math.max(1, Number(params.get('pageSize') ?? 50) || 50))
  return ok(list.slice((page - 1) * pageSize, page * pageSize), { meta: { page, pageSize, total: list.length, ...(sums ? { sums } : {}) } })
}

const newest = (a: { createdAt: string }, b: { createdAt: string }) => b.createdAt.localeCompare(a.createdAt)

function matchOrder(o: Order, q: string): boolean {
  if (!q) return true
  const digits = normalizePhone(q)
  return o.code.toUpperCase().includes(q.toUpperCase()) || (/^\d{3,}$/.test(digits) && o.customer.phone.includes(digits)) || matchesAllWords(o.customer.name, q)
}

/* ---------------------------- Hoàn hàng ---------------------------- */

function returnedOf(orderId: string) {
  const qty = new Map<string, number>()
  const money = new Map<string, number>()
  for (const r of db.returns.values()) {
    if (r.orderId !== orderId) continue
    for (const l of r.lines) {
      qty.set(l.lineId, (qty.get(l.lineId) ?? 0) + l.qty)
      money.set(l.lineId, (money.get(l.lineId) ?? 0) + l.refund)
    }
  }
  return { qty, money }
}

export function returnableOf(order: Order): Returnable {
  const done = returnedOf(order.id)
  const lines: ReturnableLine[] = [...order.lines, ...(order.zBill?.lines ?? [])].map((l) => {
    const returnedQty = done.qty.get(l.lineId) ?? 0
    return {
      lineId: l.lineId,
      sku: l.sku,
      name: l.name,
      unitName: l.unitName,
      unitRatio: l.unitRatio,
      isGift: !!l.isGift,
      ...(l.promotionId ? { promotionId: l.promotionId } : {}),
      soldQty: l.unitQty,
      returnedQty,
      returnableQty: Math.max(0, l.unitQty - returnedQty),
      lineTotal: l.amount + l.taxAmount,
      refundedAmount: done.money.get(l.lineId) ?? 0,
    }
  })
  const warnings: string[] = []
  if (order.promotions.length) warnings.push('Đơn có khuyến mãi: hoàn một phần thì tiền hoàn tính theo số khách đã trả cho dòng; luật thu hồi quà / giảm giá chờ phòng kế toán (câu G1).')
  if (order.loyalty && (order.loyalty.earned > 0 || order.loyalty.redeemed > 0)) warnings.push('Đơn có tích / đổi điểm: chưa trừ lại điểm khi hoàn (chờ Q5-KT câu 3).')
  return { order, lines, warnings }
}

/** Tiền hoàn của một dòng: theo tỉ lệ số lượng; hoàn nốt phần còn lại thì trả đúng số tiền còn lại (không lệch 1đ). */
export function refundFor(l: ReturnableLine, qty: number): number {
  if (l.returnedQty + qty >= l.soldQty) return l.lineTotal - l.refundedAmount
  return Math.round((l.lineTotal * qty) / l.soldQty)
}

function createReturn(d: ReturnDraft): { status: number; body: unknown } {
  const err = (code: string, status: number, message: string, details?: unknown) => ({ status, body: { ok: false, error: { code, message, details } } })
  const existing = db.returns.get(d.id)
  if (existing) return { status: 200, body: { ok: true, data: existing } }
  const order = db.orders.get(d.orderId)
  if (!order) return err('NOT_FOUND', 404, 'Không tìm thấy đơn')
  if (order.status !== 'completed') return err('CONFLICT', 409, 'Chỉ hoàn được đơn đã hoàn tất')
  if (!d.reason?.trim()) return err('VALIDATION_ERROR', 422, 'Nhập lý do hoàn', { field: 'reason' })
  const kind = methodKind(d.refundMethod)
  if (kind !== 'cash' && kind !== 'transfer') return err('VALIDATION_ERROR', 422, 'Hoàn tiền bằng tiền mặt hoặc chuyển khoản', { field: 'refundMethod' })
  const info = returnableOf(order)
  const lines: ReturnOrder['lines'] = []
  for (const x of d.lines) {
    const l = info.lines.find((y) => y.lineId === x.lineId)
    if (!l) return err('VALIDATION_ERROR', 422, `Đơn không có dòng ${x.lineId}`, { lineId: x.lineId })
    if (!(x.qty > 0) || x.qty > l.returnableQty) return err('VALIDATION_ERROR', 422, `${l.name}: chỉ còn hoàn được ${l.returnableQty} ${l.unitName}`, { lineId: x.lineId, returnableQty: l.returnableQty })
    lines.push({ lineId: l.lineId, sku: l.sku, name: l.name, unitName: l.unitName, unitRatio: l.unitRatio, qty: x.qty, isGift: l.isGift, refund: refundFor(l, x.qty) })
  }
  const fullAfter = info.lines.every((l) => l.returnableQty - (d.lines.find((x) => x.lineId === l.lineId)?.qty ?? 0) <= 0)
  const now = new Date()
  const ret: ReturnOrder = {
    id: d.id,
    code: nextReturnCode(),
    orderId: order.id,
    orderCode: order.code,
    createdAt: now.toISOString(),
    businessDate: localBusinessDate(now),
    customer: order.customer,
    lines,
    refundTotal: lines.reduce((t, l) => t + l.refund, 0),
    refundMethod: d.refundMethod,
    reason: d.reason.trim(),
    ...(d.note ? { note: d.note } : {}),
    flags: {
      promoReview: order.promotions.length > 0 && !fullAfter,
      loyaltyReview: !!order.loyalty && (order.loyalty.earned > 0 || order.loyalty.redeemed > 0),
    },
    warnings: info.warnings,
  }
  // Nhập lại tồn theo đơn vị nhỏ nhất (bên giữ tồn).
  for (const l of lines) db.stock.set(l.sku, (db.stock.get(l.sku) ?? 0) + l.qty * l.unitRatio)
  db.returns.set(ret.id, ret)
  order.returnedAmount = (order.returnedAmount ?? 0) + ret.refundTotal
  return { status: 201, body: { ok: true, data: ret } }
}

/* ------------------------------ Ca bán ------------------------------ */

function shiftSummary(): ShiftSummary | null {
  const s = db.shift
  if (!s) return null
  const orders = [...db.orders.values()].filter((o) => o.createdAt >= s.openedAt)
  const done = orders.filter((o) => o.status === 'completed')
  const parts = done.flatMap(paymentParts)
  const cashSales = parts.filter((x) => methodKind(x.method) === 'cash').reduce((t, x) => t + x.amount, 0)
  const returns = [...db.returns.values()].filter((r) => r.createdAt >= s.openedAt)
  const cashRefunds = returns.filter((r) => methodKind(r.refundMethod) === 'cash').reduce((t, r) => t + r.refundTotal, 0)
  return {
    id: s.id,
    openedAt: s.openedAt,
    cashier: db.session.user.name,
    openingCash: s.openingCash,
    orderCount: done.length,
    total: done.reduce((t, o) => t + o.total, 0),
    byPayment: sumByMethod(parts),
    cashSales,
    returnCount: returns.length,
    cashRefunds,
    expectedCash: s.openingCash + cashSales - cashRefunds,
    blockers: orders
      .filter((o) => o.status === 'awaiting_payment')
      .map((o) => ({ kind: 'awaiting_payment' as const, ref: o.code, message: `Đơn ${o.code} đang chờ khách quét QR` })),
  }
}

/* ------------------------------ Handlers ------------------------------ */

async function once(request: Request, body: unknown, run: () => { status: number; body: unknown }) {
  const key = request.headers.get('Idempotency-Key')
  if (!key) return fail('VALIDATION_ERROR', { header: 'Idempotency-Key' }, 'Thiếu Idempotency-Key')
  const hash = await requestHash(body)
  const seen = db.otherIdempotency.get(key)
  if (seen && seen.hash !== hash) return fail('IDEMPOTENCY_MISMATCH')
  if (seen) return HttpResponse.json(seen.body as object, { status: seen.status, headers: { 'Idempotent-Replayed': 'true' } })
  const out = run()
  db.otherIdempotency.set(key, { hash, ...out })
  return HttpResponse.json(out.body as object, { status: out.status })
}

export const backofficeHandlers = [
  http.get(url('/pos/reports/orders'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const p = new URL(request.url).searchParams
    const q = p.get('q')?.trim() ?? ''
    const list = [...db.orders.values()]
      .filter((o) => inRange(o.businessDate, p.get('from'), p.get('to')))
      .filter((o) => !p.get('status') || o.status === p.get('status'))
      .filter((o) => !p.get('saleSource') || (o.saleSource ?? SALE_SOURCES[0]!.code) === p.get('saleSource'))
      .filter((o) => matchOrder(o, q))
      .sort(newest)
    const done = list.filter((o) => o.status === 'completed')
    return paged(list, p, {
      total: done.reduce((t, o) => t + o.total, 0),
      promoDiscount: done.reduce((t, o) => t + o.lines.reduce((s, l) => s + l.promoDiscount, 0), 0),
      returnedAmount: done.reduce((t, o) => t + (o.returnedAmount ?? 0), 0),
    })
  }),

  http.get(url('/pos/orders/:id/returnable'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const order = db.orders.get(String(params.id))
    return order ? ok(returnableOf(order)) : fail('NOT_FOUND', undefined, 'Không tìm thấy đơn', 404)
  }),

  http.get(url('/pos/returns'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const p = new URL(request.url).searchParams
    const q = p.get('q')?.trim().toUpperCase() ?? ''
    const digits = normalizePhone(q)
    const list = [...db.returns.values()]
      .filter((r) => inRange(r.businessDate, p.get('from'), p.get('to')))
      .filter((r) => !q || r.code.includes(q) || r.orderCode.includes(q) || (/^\d{3,}$/.test(digits) && r.customer.phone.includes(digits)))
      .sort(newest)
    return paged(list, p, { refundTotal: list.reduce((t, r) => t + r.refundTotal, 0) })
  }),

  http.post(url('/pos/returns'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const draft = (await request.json()) as ReturnDraft
    return once(request, draft, () => createReturn(draft))
  }),

  http.get(url('/pos/customers/:id/orders'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const id = String(params.id)
    if (!db.customers.some((c) => c.id === id)) return fail('NOT_FOUND', { id }, 'Không tìm thấy khách', 404)
    const list = [...db.orders.values()].filter((o) => o.customer.id === id).sort(newest)
    return paged(list, new URL(request.url).searchParams, { total: list.filter((o) => o.status === 'completed').reduce((t, o) => t + o.total, 0) })
  }),

  http.get(url('/pos/reports/dashboard'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const p = new URL(request.url).searchParams
    const today = localBusinessDate()
    const from = p.get('from') ?? today
    const to = p.get('to') ?? today
    const orders = [...db.orders.values()].filter((o) => o.status === 'completed' && inRange(o.businessDate, from, to))
    const returns = [...db.returns.values()].filter((r) => inRange(r.businessDate, from, to))
    const bySource = new Map<string, { orders: number; total: number }>()
    const byPromo = new Map<number, Dashboard['byPromotion'][number]>()
    const byProduct = new Map<string, Dashboard['topProducts'][number]>()
    const byHour = new Map<number, { orders: number; total: number }>()
    for (const o of orders) {
      const src = o.saleSource ?? SALE_SOURCES[0]!.code
      const s = bySource.get(src) ?? { orders: 0, total: 0 }
      bySource.set(src, { orders: s.orders + 1, total: s.total + o.total })
      for (const x of o.promotions) {
        const cur = byPromo.get(x.promotionId) ?? { promotionId: x.promotionId, code: x.code, name: x.name, orders: 0, discount: 0, giftQty: 0 }
        byPromo.set(x.promotionId, { ...cur, orders: cur.orders + 1, discount: cur.discount + x.discount, giftQty: cur.giftQty + x.giftQty })
      }
      for (const l of o.lines.filter((x) => !x.isGift)) {
        const cur = byProduct.get(l.sku) ?? { sku: l.sku, name: l.name, qty: 0, total: 0 }
        byProduct.set(l.sku, { ...cur, qty: cur.qty + l.unitQty * l.unitRatio, total: cur.total + l.amount + l.taxAmount })
      }
      const h = new Date(o.createdAt).getHours()
      const cur = byHour.get(h) ?? { orders: 0, total: 0 }
      byHour.set(h, { orders: cur.orders + 1, total: cur.total + o.total })
    }
    const total = orders.reduce((t, o) => t + o.total, 0)
    const returnTotal = returns.reduce((t, r) => t + r.refundTotal, 0)
    return ok<Dashboard>({
      from,
      to,
      orderCount: orders.length,
      total,
      taxTotal: orders.reduce((t, o) => t + o.taxTotal, 0),
      promoDiscount: orders.reduce((t, o) => t + o.lines.reduce((s, l) => s + l.promoDiscount, 0), 0),
      returnCount: returns.length,
      returnTotal,
      net: total - returnTotal,
      byPayment: sumByMethod(orders.flatMap(paymentParts)),
      bySaleSource: [...bySource].map(([code, v]) => ({ code, name: SALE_SOURCES.find((x) => x.code === code)?.name ?? code, ...v })).sort((a, b) => b.total - a.total),
      byPromotion: [...byPromo.values()].sort((a, b) => b.discount - a.discount || b.giftQty - a.giftQty),
      topProducts: [...byProduct.values()].sort((a, b) => b.total - a.total).slice(0, 10),
      byHour: [...byHour].map(([hour, v]) => ({ hour, ...v })).sort((a, b) => a.hour - b.hour),
    })
  }),

  http.get(url('/pos/shifts/current'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const s = shiftSummary()
    return s ? ok(s) : fail('NOT_FOUND', undefined, 'Chưa mở ca', 404)
  }),

  http.post(url('/pos/shifts/open'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = (await request.json()) as { openingCash: number }
    return once(request, body, () => {
      if (db.shift) return { status: 409, body: { ok: false, error: { code: 'CONFLICT', message: 'Đang có ca mở, chốt ca đó trước' } } }
      if (!(body.openingCash >= 0)) return { status: 422, body: { ok: false, error: { code: 'VALIDATION_ERROR', message: 'Tiền đầu ca không hợp lệ' } } }
      db.shift = { id: uuidv7(), openedAt: new Date().toISOString(), openingCash: Math.round(body.openingCash) }
      return { status: 201, body: { ok: true, data: { id: db.shift.id, openedAt: db.shift.openedAt } } }
    })
  }),

  http.post(url('/pos/shifts/close'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const d = (await request.json()) as ShiftCloseDraft
    return once(request, d, () => {
      const closed = db.closedShifts.find((r) => r.id === d.shiftId)
      if (closed) return { status: 200, body: { ok: true, data: closed } }
      const s = shiftSummary()
      if (!s || s.id !== d.shiftId) return { status: 404, body: { ok: false, error: { code: 'NOT_FOUND', message: 'Ca này không còn mở' } } }
      if (!(d.countedCash >= 0)) return { status: 422, body: { ok: false, error: { code: 'VALIDATION_ERROR', message: 'Nhập số tiền mặt đếm được', details: { field: 'countedCash' } } } }
      if (s.blockers.length && !d.force) {
        return { status: 409, body: { ok: false, error: { code: 'CONFLICT', message: 'Còn việc chưa xong trong ca', details: { blockers: s.blockers } } } }
      }
      if (d.force && !d.note?.trim()) return { status: 422, body: { ok: false, error: { code: 'VALIDATION_ERROR', message: 'Chốt ca khi còn việc dở phải ghi lý do', details: { field: 'note' } } } }
      const report: ShiftReport = {
        ...s,
        closedAt: new Date().toISOString(),
        countedCash: Math.round(d.countedCash),
        difference: Math.round(d.countedCash) - s.expectedCash,
        forced: !!d.force && s.blockers.length > 0,
        ...(d.note?.trim() ? { note: d.note.trim() } : {}),
      }
      db.closedShifts.push(report)
      db.shift = null
      return { status: 200, body: { ok: true, data: report } }
    })
  }),
]
