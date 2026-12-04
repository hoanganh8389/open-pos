import { HttpResponse, http } from 'msw'
import type { CategorySalesRow, CollectionRow, DailySalesRow, ItemGroup, Order, OrderLine, ReportLot, ReturnOrder, SalesLineRow, SalesSummaryRow } from '@/api/types'
import { paidAmount, paymentText } from '@/features/orders/orderRows'
import { MAX_RANGE_DAYS, monthRange, rangeProblem, withDescendants } from '@/features/reports/salesFacts'
import { localBusinessDate } from '@/features/checkout/checkout'
import { FAKE_USER, PAYMENT_METHODS, db } from '../../db'
import { fail, guard, url } from '../../respond'

// [2026-11-26 Võ Hoàng] NGHIEM-THU — NT-BH-043: API giả 5 báo cáo bán hàng gom ở máy chủ (đóng góp)
// 🧪 FAKE: 5 báo cáo bán hàng của module pos (pos.report.sales-lines / sales-summary / collections / by-category / daily) gom từ đơn +
// phiếu hoàn trong kho giả. Khuôn như modules/pos/api/sales-report.ts của kế toán: chia trang ≤ 500 dòng, meta.sums của cả khoảng lọc,
// khoảng ngày tối đa 92 ngày, cột giá vốn chỉ khi người xem có pos:report (giả: db.reportCanCost). Nhóm hàng, lô, giá vốn là số giả.

const PAGE_MAX = 500
const round = (n: number) => Math.round(n)
const RETAIL = 'Khách lẻ'
const customerName = (c: { id?: string; name?: string; phone?: string }) => (c.id || c.phone ? c.name || c.phone || RETAIL : RETAIL)
const methodOf = (code: string) => PAYMENT_METHODS.find((m) => m.code === code)
const methodName = (code: string) => methodOf(code)?.name ?? code

/** 🧪 Cây nhóm giả: mỗi mã nhóm của danh mục là "Nhóm <mã>", con của ngành "Ngành <trăm>xx (giả)". */
export function mockGroups(): ItemGroup[] {
  const codes = [...new Set(db.products.map((p) => p.groupCode).filter(Boolean))]
  const parents = new Map<string, ItemGroup>()
  const out: ItemGroup[] = []
  for (const code of codes) {
    const head = String(Math.floor(Number(code) / 100))
    const parentCode = `NH${head}`
    if (!parents.has(parentCode)) parents.set(parentCode, { code: parentCode, name: `Ngành ${head}xx (giả)`, fullName: '', parentCode: null, isActive: true })
    out.push({ code, name: `Nhóm ${code}`, fullName: '', parentCode, isActive: true })
  }
  return [...parents.values(), ...out].sort((a, b) => a.code.localeCompare(b.code, 'vi', { numeric: true }))
}

function groupInfo(sku: string, groups: ReadonlyMap<string, ItemGroup>) {
  const code = db.productsBySku.get(sku)?.groupCode ?? ''
  const g = groups.get(code)
  const parent = g?.parentCode ? groups.get(g.parentCode) : undefined
  return { groupCode: code, groupName: g?.name ?? '', group: !code ? 'Chưa phân nhóm' : parent ? `${parent.name} / ${g!.name}` : (g?.name ?? code) }
}

function params(request: Request) {
  const p = new URL(request.url).searchParams
  const today = localBusinessDate()
  const from = p.get('from') || today
  const to = p.get('to') || from
  const page = Math.max(1, Number(p.get('page') ?? 1) || 1)
  const pageSize = Number(p.get('pageSize') ?? PAGE_MAX) || PAGE_MAX
  const kind = (p.get('kind') ?? 'all') as 'sale' | 'return' | 'all'
  const selected = (p.get('groups') ?? '').split(',').map((x) => x.trim()).filter(Boolean)
  return { p, from, to, page, pageSize, kind, selected, q: (p.get('q') ?? '').trim().toLowerCase() }
}

function invalid(from: string, to: string, pageSize: number): Response | null {
  if (pageSize > PAGE_MAX) return fail('VALIDATION_ERROR', { field: 'pageSize' }, `Tối đa ${PAGE_MAX} dòng / trang`, 400)
  const problem = rangeProblem(from, to, MAX_RANGE_DAYS)
  return problem ? fail('VALIDATION_ERROR', { field: 'to', fields: { to: problem } }, problem, 400) : null
}

const inRange = (d: string, from: string, to: string) => d >= from && d <= to
const respond = (data: unknown, meta: Record<string, unknown>) => HttpResponse.json({ ok: true, data, meta })

function completedOrders(from: string, to: string): Order[] {
  return [...db.orders.values()].filter((o) => o.status === 'completed' && inRange(o.businessDate, from, to)).sort((a, b) => a.createdAt.localeCompare(b.createdAt))
}
function returnsIn(from: string, to: string): ReturnOrder[] {
  return [...db.returns.values()].filter((r) => inRange(r.businessDate, from, to)).sort((a, b) => a.createdAt.localeCompare(b.createdAt))
}

/** 🧪 Lô giả của dòng bán: L<yymm> hạn một năm sau. */
const fakeLots = (o: Order, qty: number): ReportLot[] => [
  { lotNo: `L${o.businessDate.slice(2, 4)}${o.businessDate.slice(5, 7)}`, expDate: `${Number(o.businessDate.slice(0, 4)) + 1}${o.businessDate.slice(4, 10)}`, qty },
]

function costOf(sku: string, baseQty: number, isReturn: boolean) {
  if (!db.reportCanCost) return {}
  const price = db.productsBySku.get(sku)?.price ?? 0
  const unitCost = round(price * 0.7)
  const v = round(Math.abs(baseQty) * unitCost)
  return { unitCost, costAmount: isReturn ? -v : v, costStatus: 'ok' as const, costNote: '' }
}

function lineRows(from: string, to: string, kind: 'sale' | 'return' | 'all', groups: ReadonlyMap<string, ItemGroup>): SalesLineRow[] {
  const out: SalesLineRow[] = []
  const orders = completedOrders(from, to)
  if (kind !== 'return') {
    for (const o of orders) {
      const payment = paymentText(o, PAYMENT_METHODS)
      const push = (l: OrderLine, doc: string) => {
        const ratio = l.unitRatio || 1
        const amount = round(l.amount + l.taxAmount)
        const baseQty = l.unitQty * ratio
        out.push({
          key: `${o.id}:${l.lineId}`, orderId: o.id, sku: l.sku, name: l.name, ...groupInfo(l.sku, groups), businessDate: o.businessDate, createdAt: o.createdAt,
          doc, reason: 'XBA', isReturn: false, returnText: '', baseQty, baseUnit: db.productsBySku.get(l.sku)?.unitName ?? l.unitName,
          basePrice: round(l.unitPrice / ratio), unitPrice: l.unitPrice, discount: Math.max(0, round(l.unitPrice * l.unitQty - amount)), amount, revenue: amount,
          tax: round(l.taxAmount), beforeTax: round(l.amount), customerName: customerName(o.customer), phone: o.customer.phone ?? '', saleUnit: l.unitName,
          saleQty: l.unitQty, payment, channel: o.saleSourceName ?? o.saleSource ?? '', note: l.note ?? '', cashier: FAKE_USER.name, cashierId: FAKE_USER.id,
          lots: fakeLots(o, baseQty), ...costOf(l.sku, baseQty, false),
        })
      }
      for (const l of o.lines) push(l, o.code)
      if (o.zBill) for (const l of o.zBill.lines) push(l, o.zBill.code)
    }
  }
  if (kind !== 'sale') {
    for (const r of returnsIn(from, to)) {
      for (const l of r.lines) {
        const ratio = l.unitRatio || 1
        const amount = round(l.refund)
        const rate = db.orders.get(r.orderId)?.lines.find((x) => x.lineId === l.lineId)?.taxRate ?? db.productsBySku.get(l.sku)?.taxRate ?? 0
        const beforeTax = round(amount / (1 + rate / 100))
        const baseQty = l.qty * ratio
        out.push({
          key: `${r.id}:${l.lineId}`, orderId: r.orderId, returnId: r.id, sku: l.sku, name: l.name, ...groupInfo(l.sku, groups), businessDate: r.businessDate,
          createdAt: r.createdAt, doc: r.code, reason: 'NTH1', isReturn: true, returnText: 'Có', baseQty, baseUnit: db.productsBySku.get(l.sku)?.unitName ?? l.unitName,
          basePrice: baseQty ? round(amount / baseQty) : 0, unitPrice: l.qty ? round(amount / l.qty) : 0, discount: 0, amount, revenue: -amount,
          tax: amount - beforeTax, beforeTax, customerName: customerName(r.customer), phone: r.customer.phone ?? '', saleUnit: l.unitName, saleQty: l.qty,
          payment: methodName(r.refundMethod), channel: '', note: r.reason, cashier: FAKE_USER.name, cashierId: FAKE_USER.id, lots: [], ...costOf(l.sku, baseQty, true),
        })
      }
    }
  }
  return out
}

const filterGroups = (selected: string[], groups: readonly ItemGroup[]) => {
  if (!selected.length) return () => true
  const codes = withDescendants(selected, groups)
  return (r: { groupCode: string }) => codes.has(r.groupCode)
}

const sum = <T,>(rows: readonly T[], f: (r: T) => number) => rows.reduce((s, r) => s + f(r), 0)

/** Phần tiền đã thu của đơn (bỏ ghi nợ, bỏ đối trừ đổi hàng) — như bút toán thu tiền. */
function collected(o: Order): { method: string; amount: number }[] {
  const skip = (code: string) => code === 'credit' || ['credit', 'offset'].includes(methodOf(code)?.kind ?? '')
  const p = o.payment
  if (p.mode === 'credit') return []
  if (p.mode === 'split') return p.parts.filter((x) => !skip(x.method) && x.amount > 0).map((x) => ({ method: x.method, amount: x.amount }))
  return o.total > 0 ? [{ method: p.mode, amount: o.total }] : []
}

export const reportHandlers = [
  http.get(url('/pos/reports/sales-lines'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const a = params(request)
    const bad = invalid(a.from, a.to, a.pageSize)
    if (bad) return bad
    const groups = mockGroups()
    const map = new Map(groups.map((g) => [g.code, g]))
    const all = lineRows(a.from, a.to, a.kind, map)
      .filter(filterGroups(a.selected, groups))
      .filter((r) => !a.q || [r.doc, r.sku, r.name, r.phone, r.customerName].some((v) => v.toLowerCase().includes(a.q)))
    const sums: Record<string, number> = { qty: sum(all, (r) => r.baseQty), amount: sum(all, (r) => r.amount), revenue: sum(all, (r) => r.revenue), tax: sum(all, (r) => r.tax), beforeTax: sum(all, (r) => r.beforeTax) }
    if (db.reportCanCost) Object.assign(sums, { cost: sum(all, (r) => r.costAmount ?? 0), costMissingLines: all.filter((r) => r.costAmount == null).length })
    return respond(all.slice((a.page - 1) * a.pageSize, a.page * a.pageSize), { page: a.page, pageSize: a.pageSize, total: all.length, sums, branch: db.session.branch.code, cost: db.reportCanCost })
  }),

  http.get(url('/pos/reports/sales-summary'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const a = params(request)
    const bad = invalid(a.from, a.to, a.pageSize)
    if (bad) return bad
    const out: SalesSummaryRow[] = []
    if (a.kind !== 'return') {
      for (const o of completedOrders(a.from, a.to)) {
        const paid = paidAmount(o, PAYMENT_METHODS)
        const lines = [...o.lines, ...(o.zBill?.lines ?? [])]
        out.push({
          key: o.id, orderId: o.id, doc: o.code, businessDate: o.businessDate, createdAt: o.createdAt, reason: 'XBA', isReturn: false, returnText: '',
          customerName: customerName(o.customer), phone: o.customer.phone ?? '', cashier: FAKE_USER.name, cashierId: FAKE_USER.id, payment: paymentText(o, PAYMENT_METHODS),
          total: o.total, revenue: o.total, paid, debt: o.total - paid, channel: o.saleSourceName ?? o.saleSource ?? '',
          note: (o as Order & { note?: string }).note ?? '', manualGift: lines.some((l) => l.isGift && !!l.giftKey?.startsWith('tay:')),
        })
      }
    }
    if (a.kind !== 'sale') {
      for (const r of returnsIn(a.from, a.to)) {
        out.push({
          key: r.id, orderId: r.orderId, returnId: r.id, doc: r.code, businessDate: r.businessDate, createdAt: r.createdAt, reason: 'NTH1', isReturn: true, returnText: 'Có',
          customerName: customerName(r.customer), phone: r.customer.phone ?? '', cashier: FAKE_USER.name, cashierId: FAKE_USER.id, payment: methodName(r.refundMethod),
          total: -r.refundTotal, revenue: -r.refundTotal, paid: r.refundTotal, debt: 0, channel: '', note: r.reason, manualGift: false,
        })
      }
    }
    const all = out.filter((r) => !a.q || [r.doc, r.phone, r.customerName].some((v) => v.toLowerCase().includes(a.q)))
    const sums = { total: sum(all, (r) => r.total), revenue: sum(all, (r) => r.revenue), paid: sum(all, (r) => r.paid), debt: sum(all, (r) => r.debt) }
    return respond(all.slice((a.page - 1) * a.pageSize, a.page * a.pageSize), { page: a.page, pageSize: a.pageSize, total: all.length, sums, branch: db.session.branch.code })
  }),

  http.get(url('/pos/reports/collections'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const a = params(request)
    const bad = invalid(a.from, a.to, a.pageSize)
    if (bad) return bad
    const method = a.p.get('method') ?? ''
    const all: CollectionRow[] = completedOrders(a.from, a.to).flatMap((o) =>
      collected(o)
        .filter((x) => !method || x.method === method)
        .map((x, i) => {
          const m = methodOf(x.method)
          const isCash = x.method === 'cash' || m?.kind === 'cash'
          const isQr = x.method === 'qr' || m?.kind === 'qr'
          return {
            key: `${o.id}:${i}`, orderId: o.id, receiptNo: o.code, receiptDate: (isQr && o.qr?.paidAt) || o.createdAt, saleCode: o.code, saleDate: o.createdAt,
            businessDate: o.businessDate, saleTotal: x.amount, paid: x.amount, customerCode: o.customer.id, customerName: customerName(o.customer),
            branch: o.branch?.code ?? db.session.branch.code, method: x.method, payment: m?.name ?? x.method,
            bank: m && ['qr', 'transfer', 'card'].includes(m.kind) ? 'NH-VTB (giả)' : '', reason: isCash ? 'TBHTM' : 'TTBHK', note: 'Thanh toán ngay',
            type: 'Phiếu thu tiền khách hàng', createdBy: FAKE_USER.name, createdById: FAKE_USER.id,
          }
        }),
    )
    const byMethod = new Map<string, number>()
    for (const r of all) byMethod.set(r.method, (byMethod.get(r.method) ?? 0) + r.paid)
    const sums = {
      paid: sum(all, (r) => r.paid),
      byMethod: [...byMethod].map(([m, amount]) => ({ method: m, name: methodName(m), amount })).sort((x, y) => y.amount - x.amount),
    }
    return respond(all.slice((a.page - 1) * a.pageSize, a.page * a.pageSize), { page: a.page, pageSize: a.pageSize, total: all.length, sums, branch: db.session.branch.code })
  }),

  http.get(url('/pos/reports/by-category'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const a = params(request)
    const bad = invalid(a.from, a.to, PAGE_MAX)
    if (bad) return bad
    const groups = mockGroups()
    const map = new Map(groups.map((g) => [g.code, g]))
    const by = new Map<string, CategorySalesRow>()
    for (const l of lineRows(a.from, a.to, 'all', map).filter(filterGroups(a.selected, groups))) {
      const row = by.get(l.sku) ?? { key: l.sku, sku: l.sku, name: l.name, groupCode: l.groupCode, groupName: l.groupName, group: l.group, qty: 0, revenue: 0 }
      row.qty += l.isReturn ? -Math.abs(l.baseQty) : l.baseQty
      row.revenue += l.revenue
      by.set(l.sku, row)
    }
    const items = [...by.values()].sort((x, y) => x.sku.localeCompare(y.sku, 'vi', { numeric: true }))
    return respond(items, { total: items.length, sums: { qty: sum(items, (r) => r.qty), revenue: sum(items, (r) => r.revenue) }, branch: db.session.branch.code, groups })
  }),

  http.get(url('/pos/reports/daily'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const a = params(request)
    const today = localBusinessDate()
    const year = Number(a.p.get('year') ?? today.slice(0, 4))
    const month = Number(a.p.get('month') ?? today.slice(5, 7))
    const range = monthRange(year, month, today)
    if (!range) return respond([], { year, month, sums: { qty: 0, revenue: 0 }, branch: db.session.branch.code })
    const groups = mockGroups()
    const map = new Map(groups.map((g) => [g.code, g]))
    const byDay = new Map<string, { qty: number; revenue: number }>()
    for (const l of lineRows(range.from, range.to, 'all', map).filter(filterGroups(a.selected, groups))) {
      const d = byDay.get(l.businessDate) ?? { qty: 0, revenue: 0 }
      d.qty += l.isReturn ? -Math.abs(l.baseQty) : l.baseQty
      d.revenue += l.revenue
      byDay.set(l.businessDate, d)
    }
    const days: string[] = []
    for (let n = Date.parse(`${range.from}T00:00:00Z`); n <= Date.parse(`${range.to}T00:00:00Z`); n += 86_400_000) days.push(new Date(n).toISOString().slice(0, 10))
    const total = sum(days, (d) => byDay.get(d)?.revenue ?? 0)
    const items: Omit<DailySalesRow, 'key'>[] = days.map((date) => {
      const v = byDay.get(date) ?? { qty: 0, revenue: 0 }
      return { date, qty: v.qty, revenue: v.revenue, ratio: total ? (v.revenue * 100) / total : 0 }
    })
    return respond(items, { year, month, from: range.from, to: range.to, sums: { qty: sum(items, (r) => r.qty), revenue: total }, branch: db.session.branch.code })
  }),
]
