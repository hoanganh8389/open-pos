import type { z } from 'zod'
import * as S from './schemas'
import { checkCodeRange, checkSingleCode, sameBranch, zodIssues, type Issue } from './rules'

// G1 — ranh giới tin cậy, phần đọc (KE-HOACH-DOC-LAP-KE-TOAN §5): mọi phản hồi kế toán mà đường bán dùng đi qua MỘT lớp kiểm
// ở api/client.ts `request()` trước khi tới React Query / IndexedDB / state:
//   1. kiểm chung (mọi phản hồi): khoá nguy hiểm (__proto__, constructor, prototype), số không hữu hạn, lồng quá sâu;
//   2. khuôn (zod) của endpoint → mã POS-API-BAD_RESPONSE;
//   3. kiểm hợp lý về tiền / phạm vi (giá ≥ 0, thuế trong tập cho phép, tổng khớp dòng, chi nhánh đúng phạm vi, dải số đúng dãy và
//      tăng dần, đơn trả về đúng id / tổng đã gửi) → mã POS-API-IMPLAUSIBLE.
// Lớp này thuần: không ném ApiError (tránh vòng phụ thuộc với client.ts), không ghi gì; client.ts đổi kết quả thành lỗi.

export const INBOUND_BAD_RESPONSE = 'POS-API-BAD_RESPONSE'
export const INBOUND_IMPLAUSIBLE = 'POS-API-IMPLAUSIBLE'
export type InboundCode = typeof INBOUND_BAD_RESPONSE | typeof INBOUND_IMPLAUSIBLE

/** Lời gọi đang kiểm: phương thức, đường dẫn trước moduleRoute, chi nhánh của phiên lúc gửi, query / thân đã gửi. */
export type InboundContext = {
  method: string
  path: string
  branch: string | null
  query?: Record<string, string | number | undefined>
  body?: unknown
  /** [2026-12-30] Đường đi REST WP của shop nguồn `local` (localRoute), không phải module pos của kế toán. */
  local?: boolean
}

export type InboundVerdict = { code: InboundCode; endpoint: string; issues: Issue[] }

type Check = (data: any, ctx: InboundContext, match: RegExpExecArray) => Issue[] // eslint-disable-line @typescript-eslint/no-explicit-any

type Endpoint = { id: string; method: 'GET' | 'POST'; pattern: RegExp; schema: z.ZodType; check?: Check }

const MAX_DEPTH = 32
/** Luật zod / luật riêng về MIỀN giá trị (kiểu đúng): vi phạm = POS-API-IMPLAUSIBLE. */
const VALUE_RULES = new Set(['too_big', 'too_small', 'not_multiple_of', 'tax-rate-not-allowed', 'positive', 'quantity-precision', 'non-negative', 'range'])
const DANGEROUS_KEYS = new Set(['__proto__', 'constructor', 'prototype'])

/** Kiểm chung một lượt O(n) không đệ quy: khoá nguy hiểm, số không hữu hạn (JSON 1e999 → Infinity), độ sâu. */
export function scanStructure(data: unknown): Issue[] {
  const out: Issue[] = []
  const stack: [unknown, string, number][] = [[data, '', 0]]
  while (stack.length && out.length < 20) {
    const [v, path, depth] = stack.pop()!
    if (typeof v === 'number') {
      if (!Number.isFinite(v)) out.push({ path: path || '(root)', rule: 'non-finite-number' })
      continue
    }
    if (v === null || typeof v !== 'object') continue
    if (depth > MAX_DEPTH) {
      out.push({ path: path || '(root)', rule: 'too-deep' })
      continue
    }
    if (Array.isArray(v)) {
      for (let i = 0; i < v.length; i++) stack.push([v[i], path ? `${path}.${i}` : String(i), depth + 1])
      continue
    }
    for (const k of Object.keys(v)) {
      if (DANGEROUS_KEYS.has(k)) {
        out.push({ path: path ? `${path}.${k}` : k, rule: 'dangerous-key' })
        continue
      }
      stack.push([(v as Record<string, unknown>)[k], path ? `${path}.${k}` : k, depth + 1])
    }
  }
  return out
}

// ---------------------------------------------------------------- Kiểm hợp lý

const requestBody = (ctx: InboundContext) => (ctx.body && typeof ctx.body === 'object' && !Array.isArray(ctx.body) ? ctx.body as Record<string, unknown> : {})

/** Chi nhánh của lời gọi: query `branch` (bootstrap) → thân `branchCode` (lệnh ghi) → chi nhánh của phiên. */
function scopeBranch(ctx: InboundContext): string | null {
  const q = ctx.query?.branch
  if (typeof q === 'string' && q) return q
  const b = requestBody(ctx).branchCode
  return typeof b === 'string' && b ? b : ctx.branch
}

const sum = (rows: readonly { amount?: number; taxAmount?: number }[], key: 'amount' | 'taxAmount') => rows.reduce((t, r) => t + (r[key] ?? 0), 0)

/** Đơn: tổng khớp dòng (tiền nguyên đồng nên so bằng), tổng không vượt tiền hàng + thuế, chi nhánh và mã đúng phạm vi. */
function checkOrder(o: S.OrderShape, branch: string | null, at: string): Issue[] {
  const out: Issue[] = []
  const lines = [...o.lines, ...(o.zBill?.lines ?? [])]
  if (sum(lines, 'amount') !== o.subtotal) out.push({ path: `${at}.subtotal`, rule: 'subtotal-mismatch-lines' })
  if (sum(lines, 'taxAmount') !== o.taxTotal) out.push({ path: `${at}.taxTotal`, rule: 'tax-mismatch-lines' })
  if (o.total > o.subtotal + o.taxTotal) out.push({ path: `${at}.total`, rule: 'total-above-lines' })
  if (o.branch && branch && !sameBranch(o.branch.code, branch)) out.push({ path: `${at}.branch.code`, rule: 'foreign-branch' })
  out.push(...checkSingleCode(o.code, branch, 'sale', `${at}.code`))
  if (o.zBill) out.push(...checkSingleCode(o.zBill.code, branch, 'sale', `${at}.zBill.code`))
  return out
}

const checkCreateOrder: Check = (r: S.CreateOrderShape, ctx) => {
  const sent = requestBody(ctx)
  const branch = scopeBranch(ctx)
  const out = checkOrder(r.order, branch, 'order')
  if (r.order.id !== sent.id) out.push({ path: 'order.id', rule: 'order-id-mismatch' })
  // Đơn thường: kế toán từ chối PRICE_CHANGED khi tổng khác clientTotal (order.ts computeOrder), nên phản hồi thành công có tổng
  // khác = phản hồi giả / bị sửa. Đơn gửi bù (offlineCreatedAt) được ghi theo tiền đã thu nhưng có thể lệch khi không chia được.
  if (!sent.offlineCreatedAt && typeof sent.clientTotal === 'number' && r.order.total !== sent.clientTotal) {
    out.push({ path: 'order.total', rule: 'order-total-mismatch' })
  }
  out.push(...checkCodeRange(r.nextReservedCodes, branch, 'sale', 'nextReservedCodes'))
  return out
}

const pathId = (m: RegExpExecArray) => decodeURIComponent(m[1] ?? '')

const checkOrderById: Check = (o: S.OrderShape, _ctx, m) => {
  const out = checkOrder(o, null, 'order')
  if (o.id !== pathId(m)) out.push({ path: 'id', rule: 'order-id-mismatch' })
  return out
}

const checkBootstrap: Check = (b: z.infer<typeof S.bootstrap>, ctx) => {
  const branch = scopeBranch(ctx)
  const out: Issue[] = []
  if (branch && !sameBranch(b.branch.code, branch)) out.push({ path: 'branch.code', rule: 'foreign-branch' })
  const methods = new Set<string>()
  b.paymentMethods.forEach((p, i) => {
    if (methods.has(p.code)) out.push({ path: `paymentMethods.${i}.code`, rule: 'duplicate' })
    methods.add(p.code)
  })
  out.push(...checkCodeRange(b.reservedCodes.sale, branch, 'sale', 'reservedCodes.sale'))
  return out
}

const checkCatalog = (items: readonly S.ProductShape[], at: string): Issue[] => {
  const out: Issue[] = []
  const skus = new Set<string>()
  for (let i = 0; i < items.length && out.length < 20; i++) {
    const p = items[i]!
    const key = p.sku.trim().toUpperCase()
    if (skus.has(key)) out.push({ path: `${at}${i}.sku`, rule: 'duplicate-sku' })
    skus.add(key)
  }
  return out
}

const checkStock: Check = (rows: z.infer<typeof S.stockList>, ctx) => {
  const asked = new Set(String(ctx.query?.skus ?? '').split(',').map((s) => s.trim().toUpperCase()).filter(Boolean))
  if (!asked.size) return []
  const out: Issue[] = []
  rows.forEach((r, i) => {
    if (!asked.has(r.sku.trim().toUpperCase())) out.push({ path: `${i}.sku`, rule: 'sku-not-requested' })
  })
  return out
}

const checkReserve: Check = (r: z.infer<typeof S.sequenceReservation>, ctx) => {
  const sent = requestBody(ctx)
  const out: Issue[] = []
  if (typeof sent.kind === 'string' && r.kind !== sent.kind) out.push({ path: 'kind', rule: 'kind-mismatch' })
  // [2026-12-30] Shop nguồn `local` (G9a): WP trả MỌI số chưa dùng của máy (dải 200 số / máy, còn < 20 thì thêm một dải) — không cắt theo
  // `count`, máy gộp + bỏ trùng (mergePool). Chặn "nhiều hơn số xin" ở đây làm dải không bao giờ vào máy → mất mạng không bán được
  // (diễn tập UAT T3). Vẫn giữ trần LIMITS.codes, đúng chi nhánh, tăng dần, không trùng. Kế toán giữ luật cũ.
  if (!ctx.local && typeof sent.count === 'number' && r.codes.length > sent.count) out.push({ path: 'codes', rule: 'more-codes-than-requested' })
  out.push(...checkCodeRange(r.codes, scopeBranch(ctx), r.kind, 'codes'))
  return out
}

/**
 * Khuyến mãi: tiền giảm chỉ ở dòng đã gửi, cộng theo dòng không vượt tiền dòng (SL × giá đã gửi — Core tính trên đúng số này).
 * Không so mã hàng của dòng giảm: máy bán chỉ dùng lineKey (corePromotions.coreOutcome).
 */
const checkEvaluate: Check = (r: z.infer<typeof S.coreEvaluate>, ctx) => {
  const sent = requestBody(ctx)
  const lines = new Map<string, { gross: number }>()
  for (const l of Array.isArray(sent.lines) ? sent.lines as { lineKey?: unknown; qty?: unknown; price?: unknown }[] : []) {
    if (typeof l.lineKey === 'string') lines.set(l.lineKey, { gross: Number(l.qty ?? 0) * Number(l.price ?? 0) })
  }
  const out: Issue[] = []
  const used = new Map<string, number>()
  r.discounts.forEach((d, i) => {
    const line = lines.get(d.lineKey)
    if (!line) return void out.push({ path: `discounts.${i}.lineKey`, rule: 'unknown-line' })
    used.set(d.lineKey, (used.get(d.lineKey) ?? 0) + d.amount)
  })
  for (const [key, amount] of used) {
    if (amount > (lines.get(key)?.gross ?? 0)) out.push({ path: `discounts[${key}]`, rule: 'discount-above-line' })
  }
  return out
}

const checkReturn = (r: z.infer<typeof S.returnOrder>, sent: Record<string, unknown>, branch: string | null, at: string): Issue[] => {
  const out: Issue[] = []
  if (typeof sent.id === 'string' && r.id !== sent.id) out.push({ path: `${at}id`, rule: 'return-id-mismatch' })
  if (typeof sent.orderId === 'string' && r.orderId !== sent.orderId) out.push({ path: `${at}orderId`, rule: 'order-id-mismatch' })
  out.push(...checkSingleCode(r.code, branch, 'return', `${at}code`))
  return out
}

const checkExchange: Check = (r: z.infer<typeof S.exchangeResult>, ctx) => {
  const sent = requestBody(ctx)
  const branch = scopeBranch(ctx)
  const sentOrder = (sent.order ?? {}) as Record<string, unknown>
  const out = [
    ...checkReturn(r.return, (sent.return ?? {}) as Record<string, unknown>, branch, 'return.'),
    ...checkOrder(r.order.order, branch, 'order.order'),
    ...checkCodeRange(r.order.nextReservedCodes, branch, 'sale', 'order.nextReservedCodes'),
  ]
  if (typeof sentOrder.id === 'string' && r.order.order.id !== sentOrder.id) out.push({ path: 'order.order.id', rule: 'order-id-mismatch' })
  return out
}

const ORDER_ID = '([^/]+)'

/** Endpoint đường bán đi qua lớp kiểm (kế toán module pos `…/m`, Core `/policies/evaluate`). Khớp theo đường trước moduleRoute. */
export const INBOUND_ENDPOINTS: readonly Endpoint[] = [
  { id: 'pos.bootstrap', method: 'GET', pattern: /^\/pos\/bootstrap$/, schema: S.bootstrap, check: checkBootstrap },
  { id: 'pos.catalog.snapshot', method: 'GET', pattern: /^\/pos\/catalog\/snapshot$/, schema: S.catalogSnapshot, check: (d: z.infer<typeof S.catalogSnapshot>) => checkCatalog(d.items, 'items.') },
  { id: 'pos.catalog.search', method: 'GET', pattern: /^\/pos\/catalog\/search$/, schema: S.productList, check: (d: S.ProductShape[]) => checkCatalog(d, '') },
  { id: 'pos.catalog.barcode', method: 'GET', pattern: /^\/pos\/catalog\/barcode\/[^/]+$/, schema: S.product.nullable() },
  { id: 'pos.stock', method: 'GET', pattern: /^\/pos\/stock$/, schema: S.stockList, check: checkStock },
  { id: 'pos.customers.search', method: 'GET', pattern: /^\/pos\/customers$/, schema: S.customerList },
  // Tra khách: chỉ kiểm khuôn. Không so SĐT trả về với SĐT hỏi — kế toán khớp theo mã khách / mobile / phone nhưng trả `mobile || phone`
  // (modules/pos/api/customers.ts customerByPhone), nên khách đúng vẫn có thể mang số khác.
  { id: 'pos.customers.lookup', method: 'GET', pattern: /^\/pos\/customers\/lookup$/, schema: S.customerOrNull },
  { id: 'pos.customers.check', method: 'GET', pattern: /^\/pos\/customers\/check$/, schema: S.customerCheck },
  { id: 'pos.sequences.reserve', method: 'POST', pattern: /^\/pos\/sequences\/reserve$/, schema: S.sequenceReservation, check: checkReserve },
  { id: 'pos.orders.create', method: 'POST', pattern: /^\/pos\/orders$/, schema: S.createOrderResult, check: checkCreateOrder },
  { id: 'pos.orders.lookup', method: 'GET', pattern: /^\/pos\/orders\/lookup$/, schema: S.order, check: (o: S.OrderShape) => checkOrder(o, null, 'order') },
  { id: 'pos.orders.get', method: 'GET', pattern: new RegExp(`^/pos/orders/${ORDER_ID}$`), schema: S.order, check: checkOrderById },
  { id: 'pos.orders.qr.confirm', method: 'POST', pattern: new RegExp(`^/pos/orders/${ORDER_ID}/qr/confirm$`), schema: S.order, check: checkOrderById },
  { id: 'pos.orders.qr.renew', method: 'POST', pattern: new RegExp(`^/pos/orders/${ORDER_ID}/qr/renew$`), schema: S.order, check: checkOrderById },
  { id: 'pos.orders.cancel', method: 'POST', pattern: new RegExp(`^/pos/orders/${ORDER_ID}/cancel$`), schema: S.order, check: checkOrderById },
  { id: 'pos.returns.create', method: 'POST', pattern: /^\/pos\/returns$/, schema: S.returnOrder, check: (r, ctx) => checkReturn(r, requestBody(ctx), scopeBranch(ctx), '') },
  { id: 'pos.exchanges.create', method: 'POST', pattern: /^\/pos\/exchanges$/, schema: S.exchangeResult, check: checkExchange },
  { id: 'pos.shifts.current', method: 'GET', pattern: /^\/pos\/shifts\/current$/, schema: S.shiftSummary },
  { id: 'pos.shifts.open', method: 'POST', pattern: /^\/pos\/shifts\/open$/, schema: S.shiftRef },
  { id: 'pos.shifts.close', method: 'POST', pattern: /^\/pos\/shifts\/close$/, schema: S.shiftReport },
  { id: 'core.policies.evaluate', method: 'POST', pattern: /^\/policies\/evaluate$/, schema: S.coreEvaluate, check: checkEvaluate },
  { id: 'pos.promo.limits', method: 'GET', pattern: /^\/pos\/promo\/limits$/, schema: S.promoLimits },
  { id: 'pos.promo.quota', method: 'GET', pattern: /^\/pos\/promo\/quota$/, schema: S.promoQuota },
  { id: 'pos.loyalty.program', method: 'GET', pattern: /^\/pos\/loyalty\/program$/, schema: S.loyaltyProgram },
  { id: 'pos.loyalty.customer', method: 'GET', pattern: /^\/pos\/customers\/[^/]+\/loyalty$/, schema: S.customerLoyalty },
  { id: 'pos.loyalty.voucher', method: 'GET', pattern: /^\/pos\/loyalty\/vouchers\/[^/]+$/, schema: S.loyaltyVoucher },
  { id: 'pos.vouchers.customer', method: 'GET', pattern: /^\/pos\/vouchers\/customer$/, schema: S.shopVouchers },
]

export function findInboundEndpoint(method: string, path: string): { endpoint: Endpoint; match: RegExpExecArray } | null {
  for (const endpoint of INBOUND_ENDPOINTS) {
    if (endpoint.method !== method) continue
    const match = endpoint.pattern.exec(path)
    if (match) return { endpoint, match }
  }
  return null
}

/**
 * Kiểm một phản hồi thành công. null = dùng được (dữ liệu trả nguyên bản, không sửa). Có kết quả = không được dùng.
 * Endpoint ngoài danh sách chỉ qua bước kiểm chung (khoá nguy hiểm, số không hữu hạn).
 */
export function inspectInbound(ctx: InboundContext, data: unknown): InboundVerdict | null {
  const hit = findInboundEndpoint(ctx.method, ctx.path)
  const endpoint = hit?.endpoint.id ?? 'other'
  const structural = scanStructure(data)
  if (structural.length) return { code: INBOUND_BAD_RESPONSE, endpoint, issues: structural }
  if (!hit) return null
  const parsed = hit.endpoint.schema.safeParse(data)
  if (!parsed.success) {
    const issues = zodIssues(parsed.error)
    // Đúng kiểu nhưng giá trị ngoài miền (giá âm, thuế 99 %, mảng quá dài…) là "bất thường"; sai kiểu / thiếu trường là "sai khuôn".
    const implausible = issues.every((i) => VALUE_RULES.has(i.rule))
    return { code: implausible ? INBOUND_IMPLAUSIBLE : INBOUND_BAD_RESPONSE, endpoint, issues }
  }
  const issues = hit.endpoint.check?.(data, ctx, hit.match) ?? []
  return issues.length ? { code: INBOUND_IMPLAUSIBLE, endpoint, issues: issues.slice(0, 20) } : null
}

/**
 * Nhật ký không PII: chỉ mã, endpoint (mẫu, không phải URL — URL có SĐT / mã khách), mã yêu cầu, đường dẫn + luật vi phạm.
 * Không ghi giá trị, token, thân yêu cầu.
 */
export function logInbound(v: InboundVerdict, requestId: string | undefined, enforced: boolean): void {
  console.warn('[POS-API] inbound rejected', {
    code: v.code, endpoint: v.endpoint, enforced, ...(requestId ? { requestId } : {}),
    issues: v.issues.slice(0, 10).map((i) => `${i.path}:${i.rule}`),
  })
}
