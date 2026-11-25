import type { Order, OrderLine, PaymentMethod, Product, ReturnOrder } from '@/api/types'
import { paidAmount, paymentText } from '@/features/orders/orderRows'
import { dateTime } from '@/shared/ui/time'

// Gom số liệu các báo cáo bán hàng của POS cũ (templates/front/partials/pos-bctk-sales-report.php, pos-sales-collection-report.php,
// pos-category-sales-report.php, pos-daily-sales-report.php) từ đơn + phiếu hoàn của module pos kế toán, ngay trên máy.
// Quy ước giữ như POS cũ (class-tgs-pos-bctk-sales-service.php): dòng bán lý do XBA, dòng trả NTH1; SL / thành tiền / thuế dòng
// trả ghi số dương, cột Doanh thu dòng trả ghi âm. Báo cáo theo danh mục / theo ngày trừ số lượng dòng trả.

export type ProductInfo = Pick<Product, 'sku' | 'groupCode' | 'unitName' | 'taxRate'>
export type ReportCtx = { methods: readonly PaymentMethod[]; products: ReadonlyMap<string, ProductInfo> }
export type ReportKind = 'sale' | 'return' | 'all'

export const KIND_LABEL: Record<ReportKind, string> = { sale: 'Bán hàng', return: 'Trả hàng', all: 'Tất cả' }
export const NO_GROUP = 'Chưa phân nhóm'

/** Danh mục chỉ có mã nhóm (Product.groupCode) — module pos chưa trả tên / cây danh mục. */
export const groupLabel = (code: string) => (code ? `Nhóm ${code}` : NO_GROUP)

const round = (n: number) => Math.round(n)
const customerName = (c: Order['customer']) => (c.id || c.phone ? c.name || c.phone : 'Khách lẻ')
const methodName = (code: string, methods: readonly PaymentMethod[]) => methods.find((m) => m.code === code)?.name ?? code

export function productMap(items: readonly ProductInfo[] | undefined): Map<string, ProductInfo> {
  return new Map((items ?? []).map((p) => [p.sku, p]))
}

// ── Báo cáo bán hàng: một dòng một mặt hàng của phiếu ──────────────────────────────────────────────────────────────────────────

export type LineRow = {
  key: string
  /** Đơn bán (dòng trả: đơn gốc) — bấm dòng mở chi tiết đơn. */
  orderId: string
  sku: string
  name: string
  groupCode: string
  group: string
  /** Ngày kinh doanh (yyyy-mm-dd) — gom theo ngày. */
  businessDate: string
  date: string
  doc: string
  reason: string
  isReturn: boolean
  returnText: string
  /** SL theo ĐVT cơ bản (đơn vị nhỏ nhất). */
  baseQty: number
  baseUnit: string
  basePrice: number
  unitPrice: number
  discount: number
  /** Thành tiền (gồm thuế, sau giảm giá). */
  amount: number
  /** Doanh thu: dòng trả ghi âm. */
  revenue: number
  tax: number
  beforeTax: number
  customerName: string
  phone: string
  saleUnit: string
  saleQty: number
  payment: string
  channel: string
  note: string
}

function saleLine(o: Order, l: OrderLine, doc: string, ctx: ReportCtx, payment: string): LineRow {
  const p = ctx.products.get(l.sku)
  const ratio = l.unitRatio || 1
  const amount = round(l.amount + l.taxAmount)
  return {
    key: `${o.id}:${doc}:${l.lineId}`,
    orderId: o.id,
    sku: l.sku,
    name: l.name,
    groupCode: p?.groupCode ?? '',
    group: groupLabel(p?.groupCode ?? ''),
    businessDate: o.businessDate,
    date: dateTime(o.createdAt),
    doc,
    reason: 'XBA',
    isReturn: false,
    returnText: '',
    baseQty: l.unitQty * ratio,
    baseUnit: p?.unitName ?? (ratio === 1 ? l.unitName : ''),
    basePrice: round(l.unitPrice / ratio),
    unitPrice: l.unitPrice,
    discount: Math.max(0, round(l.unitPrice * l.unitQty - amount)),
    amount,
    revenue: amount,
    tax: round(l.taxAmount),
    beforeTax: round(l.amount),
    customerName: customerName(o.customer),
    phone: o.customer.phone ?? '',
    saleUnit: l.unitName,
    saleQty: l.unitQty,
    payment,
    channel: o.saleSourceName ?? o.saleSource ?? '',
    note: l.note ?? '',
  }
}

/** Thuế suất dòng trả: theo dòng của đơn gốc nếu đơn gốc nằm trong khoảng đã tải, không thì theo danh mục hàng. */
function returnTaxRate(r: ReturnOrder, lineId: string, sku: string, orders: ReadonlyMap<string, Order>, ctx: ReportCtx): number {
  const o = orders.get(r.orderId)
  const line = o?.lines.find((x) => x.lineId === lineId) ?? o?.zBill?.lines.find((x) => x.lineId === lineId)
  return line?.taxRate ?? ctx.products.get(sku)?.taxRate ?? 0
}

export function lineRows(orders: readonly Order[], returns: readonly ReturnOrder[], kind: ReportKind, ctx: ReportCtx): LineRow[] {
  const out: LineRow[] = []
  if (kind !== 'return') {
    for (const o of orders) {
      if (o.status !== 'completed') continue
      const payment = paymentText(o, ctx.methods)
      for (const l of o.lines) out.push(saleLine(o, l, o.code, ctx, payment))
      if (o.zBill) for (const l of o.zBill.lines) out.push(saleLine(o, l, o.zBill.code, ctx, payment))
    }
  }
  if (kind !== 'sale') {
    const byId = new Map(orders.map((o) => [o.id, o]))
    for (const r of returns) {
      const payment = methodName(r.refundMethod, ctx.methods)
      for (const l of r.lines) {
        const p = ctx.products.get(l.sku)
        const ratio = l.unitRatio || 1
        const rate = returnTaxRate(r, l.lineId, l.sku, byId, ctx)
        const amount = round(l.refund)
        const beforeTax = round(amount / (1 + rate / 100))
        out.push({
          key: `${r.id}:${l.lineId}`,
          orderId: r.orderId,
          sku: l.sku,
          name: l.name,
          groupCode: p?.groupCode ?? '',
          group: groupLabel(p?.groupCode ?? ''),
          businessDate: r.businessDate,
          date: dateTime(r.createdAt),
          doc: r.code,
          reason: 'NTH1',
          isReturn: true,
          returnText: 'Có',
          baseQty: l.qty * ratio,
          baseUnit: p?.unitName ?? (ratio === 1 ? l.unitName : ''),
          basePrice: l.qty ? round(amount / (l.qty * ratio)) : 0,
          unitPrice: l.qty ? round(amount / l.qty) : 0,
          discount: 0,
          amount,
          revenue: -amount,
          tax: amount - beforeTax,
          beforeTax,
          customerName: customerName(r.customer),
          phone: r.customer.phone ?? '',
          saleUnit: l.unitName,
          saleQty: l.qty,
          payment,
          channel: '',
          note: r.reason,
        })
      }
    }
  }
  return out
}

// ── Tổng hợp bán hàng: một dòng một phiếu ──────────────────────────────────────────────────────────────────────────────────────

export type SummaryRow = {
  key: string
  orderId: string
  doc: string
  date: string
  reason: string
  isReturn: boolean
  returnText: string
  customerName: string
  phone: string
  payment: string
  /** Tổng tiền / Doanh thu: phiếu trả ghi âm. */
  total: number
  revenue: number
  paid: number
  debt: number
  channel: string
}

export function summaryRows(orders: readonly Order[], returns: readonly ReturnOrder[], kind: ReportKind, ctx: ReportCtx): SummaryRow[] {
  const out: SummaryRow[] = []
  if (kind !== 'return') {
    for (const o of orders) {
      if (o.status !== 'completed') continue
      const paid = paidAmount(o, ctx.methods)
      out.push({
        key: o.id,
        orderId: o.id,
        doc: o.code,
        date: dateTime(o.createdAt),
        reason: 'XBA',
        isReturn: false,
        returnText: '',
        customerName: customerName(o.customer),
        phone: o.customer.phone ?? '',
        payment: paymentText(o, ctx.methods),
        total: o.total,
        revenue: o.total,
        paid,
        debt: o.total - paid,
        channel: o.saleSourceName ?? o.saleSource ?? '',
      })
    }
  }
  if (kind !== 'sale') {
    for (const r of returns) {
      // Phiếu hoàn ở máy bán chi trả ngay theo hình thức hoàn (tiền mặt, đối trừ khi đổi hàng…) nên không còn nợ khách.
      out.push({
        key: r.id,
        orderId: r.orderId,
        doc: r.code,
        date: dateTime(r.createdAt),
        reason: 'NTH1',
        isReturn: true,
        returnText: 'Có',
        customerName: customerName(r.customer),
        phone: r.customer.phone ?? '',
        payment: methodName(r.refundMethod, ctx.methods),
        total: -r.refundTotal,
        revenue: -r.refundTotal,
        paid: r.refundTotal,
        debt: 0,
        channel: '',
      })
    }
  }
  return out
}

// ── Báo cáo thu tiền bán hàng: một dòng một lần thu (mỗi hình thức thanh toán của đơn) ─────────────────────────────────────────

export type CollectionRow = {
  key: string
  orderId: string
  receiptDate: string
  saleCode: string
  saleDate: string
  saleTotal: number
  paid: number
  customerCode: string
  customerName: string
  branch: string
  payment: string
  reason: string
  note: string
  type: string
}

/** Phần tiền đã thu của đơn theo hình thức; bán ghi nợ (thu sau) không phải tiền đã thu nên không có phiếu thu. */
export function collectedParts(o: Order, methods: readonly PaymentMethod[]): { method: string; amount: number }[] {
  if (o.status !== 'completed') return []
  const isCredit = (code: string) => code === 'credit' || methods.find((m) => m.code === code)?.kind === 'credit'
  const p = o.payment
  if (p.mode === 'credit') return []
  if (p.mode === 'split') return p.parts.filter((x) => !isCredit(x.method) && x.amount > 0).map((x) => ({ method: x.method, amount: x.amount }))
  return o.total > 0 ? [{ method: p.mode, amount: o.total }] : []
}

export function collectionRows(orders: readonly Order[], ctx: ReportCtx & { branchCode: string }): CollectionRow[] {
  const out: CollectionRow[] = []
  for (const o of orders) {
    const branch = o.branch?.code ?? ctx.branchCode
    collectedParts(o, ctx.methods).forEach((part, i) => {
      const m = ctx.methods.find((x) => x.code === part.method)
      const isCash = part.method === 'cash' || m?.kind === 'cash'
      const qrPaidAt = (m?.kind === 'qr' || part.method === 'qr') && o.qr?.paidAt ? o.qr.paidAt : null
      out.push({
        key: `${o.id}:${i}`,
        orderId: o.id,
        receiptDate: dateTime(qrPaidAt ?? o.createdAt),
        saleCode: o.code,
        saleDate: dateTime(o.createdAt),
        // Như POS cũ: báo cáo theo từng lần thu, đơn thu nhiều lần không lặp lại tổng đơn ở mỗi dòng.
        saleTotal: part.amount,
        paid: part.amount,
        customerCode: o.customer.id,
        customerName: customerName(o.customer),
        branch,
        payment: m?.name ?? (part.method === 'cash' ? 'Tiền mặt' : part.method),
        reason: isCash ? 'TBHTM' : 'TTBHK',
        note: 'Thanh toán ngay',
        type: 'Phiếu thu tiền khách hàng',
      })
    })
  }
  return out
}

// ── Theo danh mục / theo ngày ──────────────────────────────────────────────────────────────────────────────────────────────────

/** Lọc danh mục: chưa chọn nhóm nào = mọi nhóm (như POS cũ). */
export const inGroups = (selected: ReadonlySet<string>) => (r: LineRow) => selected.size === 0 || selected.has(r.groupCode)

export type CategoryRow = { key: string; sku: string; name: string; group: string; qty: number; revenue: number }

/** Gom theo mã hàng: số lượng (ĐVT cơ bản) trừ dòng trả, doanh thu = cột Doanh thu (dòng trả âm); xếp theo mã. */
export function categoryRows(lines: readonly LineRow[]): CategoryRow[] {
  const by = new Map<string, CategoryRow>()
  for (const l of lines) {
    const row = by.get(l.sku) ?? { key: l.sku, sku: l.sku, name: l.name, group: l.group, qty: 0, revenue: 0 }
    row.qty += l.isReturn ? -Math.abs(l.baseQty) : l.baseQty
    row.revenue += l.revenue
    by.set(l.sku, row)
  }
  return [...by.values()].sort((a, b) => a.sku.localeCompare(b.sku, 'vi', { numeric: true }) || a.name.localeCompare(b.name, 'vi'))
}

export type DailyRow = { key: string; date: string; qty: number; revenue: number; ratio: number }

const isoDay = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
export const viDate = (iso: string) => iso.split('-').reverse().join('/')

/** Khoảng ngày của tháng; tháng đang chạy thì tới hôm nay, tháng chưa tới thì rỗng (như POS cũ). */
export function monthRange(year: number, month: number, today: string): { from: string; to: string } | null {
  const from = `${year}-${String(month).padStart(2, '0')}-01`
  if (from > today) return null
  const last = isoDay(new Date(year, month, 0))
  return { from, to: last > today ? today : last }
}

/** Mỗi ngày trong khoảng một dòng (ngày không bán = 0); tỉ trọng = doanh thu ngày / tổng doanh thu. */
export function dailyRows(lines: readonly LineRow[], from: string, to: string): DailyRow[] {
  const by = new Map<string, { qty: number; revenue: number }>()
  for (const l of lines) {
    const d = by.get(l.businessDate) ?? { qty: 0, revenue: 0 }
    d.qty += l.isReturn ? -Math.abs(l.baseQty) : l.baseQty
    d.revenue += l.revenue
    by.set(l.businessDate, d)
  }
  const days: string[] = []
  const [y, m, d] = from.split('-').map(Number) as [number, number, number]
  for (let at = new Date(y, m - 1, d); isoDay(at) <= to; at.setDate(at.getDate() + 1)) days.push(isoDay(at))
  const total = days.reduce((s, day) => s + (by.get(day)?.revenue ?? 0), 0)
  return days.map((day) => {
    const v = by.get(day) ?? { qty: 0, revenue: 0 }
    return { key: day, date: viDate(day), qty: v.qty, revenue: v.revenue, ratio: total ? (v.revenue * 100) / total : 0 }
  })
}

export const percent = (n: number) => `${n.toLocaleString('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`
