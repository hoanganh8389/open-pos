import { HttpResponse, http } from 'msw'
import { isReturnLate, matchesAllWords, normalizePhone, requestHash, requiredGiftReturns, returnDeadline, sameTaxCode, uuidv7 } from '@tgs/pos-core'
import type { Dashboard, MethodAmount, Order, OrderBranch, Returnable, ReturnableLine, ReturnApprovalDraft, ReturnApprovalRequest, ReturnDraft, ReturnOrder, ShiftCloseDraft, ShiftReport, ShiftSummary } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { refundFor } from '@/features/returns/refund'
import { BAD_RETURN_WAREHOUSE, BRANCH_TAX_CODE, PAYMENT_METHODS, RETURN_POLICY, SALE_SOURCES, currentPromotions, db, nextReturnCode } from '../../db'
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

/** Shop đang đăng nhập (shop nhận trả). */
export function currentBranch(): OrderBranch {
  return { code: db.session.branch.code, name: db.session.branch.name, taxCode: BRANCH_TAX_CODE }
}

/** Đơn của shop này hoặc shop khác trong công ty. */
export function findOrder(id: string): Order | undefined {
  seedRemoteOrders()
  return db.orders.get(id) ?? db.remoteOrders.get(id)
}

/** 🧪 Hai đơn ở shop khác: shop2 cùng MST (trả được), shop9 khác MST (không trả được). */
export function seedRemoteOrders() {
  if (db.remoteOrders.size) return
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && x.price > 0)!
  const today = localBusinessDate()
  const mk = (code: string, branch: OrderBranch): Order => {
    const amount = Math.round((p.price * 2) / (1 + (p.taxRate ?? 0) / 100))
    const taxAmount = p.price * 2 - amount
    return {
      id: uuidv7(), code, status: 'completed', businessDate: today, createdAt: new Date().toISOString(),
      customer: { id: '', name: 'Khách lẻ', phone: '' },
      lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 2, clientUnitPrice: p.price, name: p.name, unitRatio: 1, unitPrice: p.price, taxRate: p.taxRate ?? 0, amount, taxAmount, promoDiscount: 0, promotions: [] }],
      subtotal: amount, taxTotal: taxAmount, total: p.price * 2, payment: { mode: 'cash', cashGiven: p.price * 2, change: 0 },
      flags: { oversold: false, promoMismatch: false }, promotions: [], mirror: { status: 'done' }, branch,
    }
  }
  for (const o of [
    mk('26002BT10001', { code: 'shop2', name: 'Shop 2 (cùng MST, giả)', taxCode: BRANCH_TAX_CODE }),
    mk('26009BT10001', { code: 'shop9', name: 'Shop 9 (MST khác, giả)', taxCode: '0109999999-009' }),
  ]) db.remoteOrders.set(o.id, o)
}

/** Mã hàng chính của từng chương trình có quà trong đơn (tính quà phải trả kèm). */
function promoSkusOf(order: Order): Record<string, string[]> {
  const ids = new Set([...order.lines, ...(order.zBill?.lines ?? [])].filter((l) => l.isGift && l.promotionId).map((l) => l.promotionId!))
  const out: Record<string, string[]> = {}
  for (const id of ids) out[String(id)] = currentPromotions().find((p) => p.id === id)?.productSkus ?? []
  return out
}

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

export function returnableOf(order: Order, today = localBusinessDate()): Returnable & { crossShop?: { needApproval: boolean; orderBranchCode: string; orderBranchName?: string } | null } {
  const done = returnedOf(order.id)
  const lines: ReturnableLine[] = [...order.lines, ...(order.zBill?.lines ?? [])].map((l) => {
    const returnedQty = done.qty.get(l.lineId) ?? 0
    // NT-BH-024: quà đổi bằng điểm (giftKey lp:…) không trả được.
    const loyaltyGift = !!l.isGift && !!l.giftKey?.startsWith('lp:')
    return {
      lineId: l.lineId,
      sku: l.sku,
      name: l.name,
      unitName: l.unitName,
      unitRatio: l.unitRatio,
      isGift: !!l.isGift,
      ...(l.promotionId ? { promotionId: l.promotionId } : {}),
      // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087: khoá suất quà — quà tay (tay:…) trả kèm khi trả hết hàng mua (đóng góp).
      ...(l.isGift && l.giftKey ? { giftKey: l.giftKey } : {}),
      soldQty: l.unitQty,
      returnedQty,
      returnableQty: loyaltyGift ? 0 : Math.max(0, l.unitQty - returnedQty),
      lineTotal: l.amount + l.taxAmount,
      refundedAmount: done.money.get(l.lineId) ?? 0,
      ...(loyaltyGift ? { loyaltyGift: true, notReturnable: 'LOYALTY_GIFT' as const } : {}),
    }
  })
  const warnings: string[] = []
  if (lines.some((l) => l.isGift)) warnings.push('Trả hàng chính thì quà trả theo: tính lại suất quà trên phần hàng khách giữ (khách không trả quà thì trừ tiền theo giá nào — chờ kế toán G1).')
  if (order.loyalty && (order.loyalty.earned > 0 || order.loyalty.redeemed > 0)) warnings.push('Đơn có tích / đổi điểm: chưa trừ lại điểm khi hoàn (chờ Q5-KT câu 3).')
  const here = currentBranch()
  const blockers: Returnable['blockers'] = []
  // NT-BH-070 H2: chặn vì công tắc → máy bán gửi yêu cầu trả / đổi khác shop (như máy chủ: `crossShop.needApproval`).
  const crossOff = !!order.branch && order.branch.code !== here.code && RETURN_POLICY.crossShop === 'same_shop'
  // NT-BH-030 Q1 (như module pos kế toán): shop khác chỉ hoàn được khi cùng MST chi nhánh; khác MST / chưa khai → OTHER_SHOP.
  if (order.branch && order.branch.code !== here.code) {
    // NT-BH-070: shop không nhận trả / đổi hàng shop khác (công tắc BH17) → cùng câu với máy chủ.
    if (RETURN_POLICY.crossShop === 'same_shop') blockers.push({ code: 'OTHER_SHOP', message: `Đơn mua ở ${order.branch.code} — cửa hàng này không nhận trả / đổi hàng của cửa hàng khác, mời khách ra ${order.branch.code} hoặc bấm "Gửi yêu cầu trả / đổi khác shop" chờ kế toán trưởng duyệt` })
    else if (!order.branch.taxCode?.trim() || !here.taxCode?.trim()) blockers.push({ code: 'OTHER_SHOP', message: `Đơn của cửa hàng ${order.branch.code}: chưa khai MST chi nhánh — chỉ trả khác cửa hàng khi hai cửa hàng cùng mã số thuế` })
    else if (!sameTaxCode(order.branch.taxCode, here.taxCode)) blockers.push({ code: 'OTHER_SHOP', message: `Đơn của cửa hàng ${order.branch.code} khác mã số thuế với cửa hàng ${here.code} — mang về trả ở cửa hàng cùng MST` })
  }
  // NT-BH-024: đơn có người mua hoá đơn kèm MST = đã xuất hoá đơn → máy bán không trả / đổi.
  const taxCode = order.invoiceBuyer?.taxCode?.trim() ?? ''
  if (taxCode) blockers.push({ code: 'TAX_INVOICE', message: `Đơn đã xuất hoá đơn cho MST ${taxCode} — máy bán không trả / đổi; kế toán lập phiếu trả BH11 kèm hoá đơn điều chỉnh` })
  return {
    order, lines, warnings, blockers,
    taxInvoice: taxCode ? { taxCode } : null,
    badWarehouse: BAD_RETURN_WAREHOUSE,
    deadline: returnDeadline(order.businessDate, RETURN_POLICY.days),
    late: isReturnLate(order.businessDate, today, RETURN_POLICY.days),
    promoSkus: promoSkusOf(order),
    days: RETURN_POLICY.days,
    orderBranchCode: order.branch?.code ?? here.code,
    approvals: [...db.returnApprovals.values()].filter((a) => a.orderId === order.id && a.branchCode === here.code).sort((a, b) => b.requestedAt.localeCompare(a.requestedAt)),
    crossShop: crossOff ? { needApproval: true, orderBranchCode: order.branch!.code, orderBranchName: order.branch!.name } : null,
  }
}

/* ---------------------- Yêu cầu trả quá hạn (NT-BH-030) ---------------------- */

const STATUS_TEXT: Record<ReturnApprovalRequest['status'], string> = { pending: 'chờ duyệt', approved: 'đã duyệt', rejected: 'bị từ chối', used: 'đã lập phiếu trả' }
type Err = { status: number; body: unknown }
const errOf = (code: string, status: number, message: string, details?: unknown): Err => ({ status, body: { ok: false, error: { code, message, details } } })

/** Dòng phiếu hoàn khớp đúng dòng của yêu cầu đã duyệt (SL, tình trạng; không thừa không thiếu). */
export function sameApprovalLines(a: ReturnApprovalDraft['lines'], b: ReturnDraft['lines']): boolean {
  const key = (l: { lineId: string; condition?: string }) => `${l.lineId}|${l.condition ?? 'good'}`
  const sum = (ls: { lineId: string; qty: number; condition?: string }[]) => ls.reduce((m, l) => m.set(key(l), (m.get(key(l)) ?? 0) + l.qty), new Map<string, number>())
  const x = sum(a)
  const y = sum(b)
  return x.size === y.size && [...x].every(([k, q]) => y.get(k) === q)
}

/** 🧪 Gửi yêu cầu trả quá hạn (như POST /api/v1/m/pos/return-approvals). */
export function createApproval(d: ReturnApprovalDraft): Err {
  const old = db.returnApprovals.get(d.id)
  if (old) return { status: 200, body: { ok: true, data: old } }
  const order = findOrder(d.orderId)
  if (!order) return errOf('NOT_FOUND', 404, 'Không tìm thấy đơn')
  if (!d.reason?.trim()) return errOf('VALIDATION_ERROR', 422, 'Thiếu lý do trả hàng', { field: 'reason' })
  const info = returnableOf(order)
  const crossShop = info.crossShop?.needApproval === true
  const hard = info.blockers.filter((b) => !(crossShop && b.code === 'OTHER_SHOP'))
  if (hard.length) return errOf('CONFLICT', 409, hard.map((b) => b.message).join('; '), { blockers: hard })
  if (!info.late && !crossShop) return errOf('RETURN_APPROVAL_STATE', 409, `Đơn ${order.code} còn trong hạn trả (hạn cuối ${info.deadline}) — lập phiếu trả luôn, không cần duyệt`, { status: 'not_late', deadline: info.deadline })
  const open = info.approvals?.find((a) => a.status === 'pending' || a.status === 'approved')
  if (open) return errOf('RETURN_APPROVAL_STATE', 409, `Đơn ${order.code} đã có yêu cầu trả quá hạn ${STATUS_TEXT[open.status]}`, { status: open.status, approvalId: open.id })
  const lines: ReturnApprovalRequest['lines'] = []
  for (const x of d.lines) {
    const l = info.lines.find((y) => y.lineId === x.lineId)
    if (!l || !(x.qty > 0) || x.qty > l.returnableQty) return errOf('VALIDATION_ERROR', 422, `Dòng ${x.lineId}: số lượng không hợp lệ`, { lineId: x.lineId })
    lines.push({ lineId: l.lineId, sku: l.sku, name: l.name, unitName: l.unitName, qty: x.qty, condition: x.condition ?? 'good', refund: refundFor(l, x.qty) })
  }
  const a: ReturnApprovalRequest & { kind: 'cross_shop' | 'late'; crossShop: boolean; late: boolean } = {
    kind: crossShop ? 'cross_shop' : 'late', crossShop, late: info.late,
    id: d.id, orderId: order.id, orderCode: order.code, orderBranchCode: order.branch?.code ?? currentBranch().code, orderDate: order.businessDate,
    branchCode: currentBranch().code, status: 'pending', statusText: STATUS_TEXT.pending, lines, refundMethod: d.refundMethod,
    refundTotal: lines.reduce((t, l) => t + l.refund, 0), reason: d.reason.trim(), note: d.note ?? '', deadline: info.deadline,
    requestedByName: db.session.user.name, requestedAt: new Date().toISOString(), decidedByName: '', decidedAt: null, decisionNote: '', rejectReason: '', returnId: null,
  }
  db.returnApprovals.set(a.id, a)
  return { status: 201, body: { ok: true, data: a } }
}

/** 🧪 Kế toán trưởng duyệt / từ chối (bản thật: màn BH14 của kế toán, quyền pos:return-approve). */
export function decideApproval(id: string, decision: 'approve' | 'reject', text = '', by = 'Kế toán trưởng'): Err {
  const a = db.returnApprovals.get(id)
  if (!a) return errOf('NOT_FOUND', 404, 'Không có yêu cầu')
  if (a.status !== 'pending') return errOf('RETURN_APPROVAL_STATE', 409, `Yêu cầu đang ở trạng thái "${STATUS_TEXT[a.status]}"`, { status: a.status })
  const status = decision === 'approve' ? 'approved' : 'rejected'
  Object.assign(a, { status, statusText: STATUS_TEXT[status], decidedByName: by, decidedAt: new Date().toISOString(), decisionNote: decision === 'approve' ? text : '', rejectReason: decision === 'reject' ? text : '' })
  return { status: 200, body: { ok: true, data: a } }
}

export function createReturn(d: ReturnDraft, opts: { exchange?: boolean } = {}): { status: number; body: unknown } {
  const err = (code: string, status: number, message: string, details?: unknown) => ({ status, body: { ok: false, error: { code, message, details } } })
  const existing = db.returns.get(d.id)
  if (existing) return { status: 200, body: { ok: true, data: existing } }
  const order = findOrder(d.orderId)
  if (!order) return err('NOT_FOUND', 404, 'Không tìm thấy đơn')
  if (order.status !== 'completed') return err('CONFLICT', 409, 'Chỉ hoàn được đơn đã hoàn tất')
  if (!d.reason?.trim()) return err('VALIDATION_ERROR', 422, 'Nhập lý do hoàn', { field: 'reason' })
  const kind = methodKind(d.refundMethod)
  if (opts.exchange ? kind !== 'offset' : kind !== 'cash' && kind !== 'transfer') {
    return err('VALIDATION_ERROR', 422, opts.exchange ? 'Đổi hàng: tiền hoàn đối trừ vào đơn mới' : 'Hoàn tiền bằng tiền mặt hoặc chuyển khoản', { field: 'refundMethod' })
  }
  const info = returnableOf(order)
  if (info.taxInvoice) return err('RETURN_TAX_INVOICE', 409, info.blockers.find((b) => b.code === 'TAX_INVOICE')!.message, { taxCode: info.taxInvoice.taxCode })
  const other = info.blockers.find((b) => b.code === 'OTHER_SHOP')
  // NT-BH-070 H2: bị công tắc chặn mà kèm yêu cầu trả / đổi khác shop (kiểm trạng thái / dòng như trả quá hạn ở dưới) → cho lập.
  const crossReq = info.crossShop?.needApproval && d.approvalId ? (db.returnApprovals.get(d.approvalId) as (ReturnApprovalRequest & { kind?: string }) | undefined) : undefined
  if (other && !(crossReq?.kind === 'cross_shop')) {
    return err('RETURN_OTHER_SHOP', 409, other.message, { orderBranch: order.branch?.code, ...(RETURN_POLICY.crossShop === 'same_shop' ? { cause: 'CROSS_SHOP_OFF', approvable: true } : {}) })
  }
  const rest = info.blockers.filter((b) => !(crossReq && b.code === 'OTHER_SHOP'))
  if (rest.length) return err('CONFLICT', 409, rest.map((b) => b.message).join('; '), { blockers: rest })
  // NT-BH-030 Q2: quá hạn → phiếu phải kèm approvalId của yêu cầu đã duyệt, đúng dòng đã duyệt.
  const approval = crossReq ?? (info.late && d.approvalId ? db.returnApprovals.get(d.approvalId) : undefined)
  if (info.late && !approval) {
    return err('RETURN_EXPIRED', 422, `Quá hạn trả (hạn cuối ${info.deadline}): gửi yêu cầu trả quá hạn, chờ kế toán trưởng duyệt rồi mới lập phiếu`, { deadline: info.deadline })
  }
  if (approval && approval.status !== 'approved') {
    const why = approval.status === 'rejected' ? `bị từ chối${approval.rejectReason ? `: ${approval.rejectReason}` : ''}` : approval.status === 'pending' ? 'chưa được duyệt — chờ kế toán trưởng duyệt' : 'đã dùng cho phiếu trả khác'
    return err('RETURN_APPROVAL_STATE', 409, `Yêu cầu trả quá hạn đơn ${order.code} ${why}`, { status: approval.status, approvalId: approval.id, ...(approval.rejectReason ? { rejectReason: approval.rejectReason } : {}) })
  }
  if (approval && (approval.orderId !== order.id || !sameApprovalLines(approval.lines, d.lines))) {
    return err('RETURN_APPROVAL_MISMATCH', 422, 'Phiếu trả khác dòng hàng / số lượng / tình trạng so với yêu cầu trả quá hạn đã duyệt — lập phiếu đúng nội dung đã duyệt hoặc gửi yêu cầu mới', { approvalId: approval.id })
  }
  // Quà trả theo hàng chính (họp 04/11): thiếu quà phải trả kèm → báo đúng số cần trả.
  const qtyMap = new Map(d.lines.map((x) => [x.lineId, x.qty]))
  const need = requiredGiftReturns(info.lines.map((l) => ({ lineId: l.lineId, sku: l.sku, isGift: l.isGift, ...(l.promotionId ? { promotionId: l.promotionId } : {}), ...(l.giftKey ? { giftKey: l.giftKey } : {}), soldQty: l.soldQty, returnedQty: l.returnedQty })), qtyMap, (id) => info.promoSkus?.[String(id)] ?? null)
  const short = [...need].filter(([lineId, q]) => (qtyMap.get(lineId) ?? 0) < q)
  if (short.length) {
    const names = short.map(([lineId, q]) => `${info.lines.find((l) => l.lineId === lineId)?.name ?? lineId} × ${q}`).join(', ')
    return err('VALIDATION_ERROR', 422, `Trả hàng chính thì quà trả theo: phải trả kèm ${names}`, { field: 'lines', code: 'GIFT_REQUIRED', gifts: short.map(([lineId, qty]) => ({ lineId, qty })) })
  }
  const lines: ReturnOrder['lines'] = []
  for (const x of d.lines) {
    const l = info.lines.find((y) => y.lineId === x.lineId)
    if (!l) return err('VALIDATION_ERROR', 422, `Đơn không có dòng ${x.lineId}`, { lineId: x.lineId })
    if (l.loyaltyGift) return err('RETURN_LOYALTY_GIFT', 422, `Dòng ${l.sku}: quà đổi bằng điểm không trả được`, { lineId: l.lineId, sku: l.sku })
    if (!(x.qty > 0) || x.qty > l.returnableQty) return err('VALIDATION_ERROR', 422, `${l.name}: chỉ còn hoàn được ${l.returnableQty} ${l.unitName}`, { lineId: x.lineId, returnableQty: l.returnableQty })
    const condition = x.condition ?? 'good'
    lines.push({
      lineId: l.lineId, sku: l.sku, name: l.name, unitName: l.unitName, unitRatio: l.unitRatio, qty: x.qty, isGift: l.isGift, refund: refundFor(l, x.qty),
      condition, ...(condition === 'bad' ? { warehouseCode: BAD_RETURN_WAREHOUSE } : {}),
    })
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
    ...(approval ? { approval: { id: approval.id, by: approval.decidedByName, at: approval.decidedAt, note: approval.decisionNote ?? '', requestedBy: approval.requestedByName } } : {}),
    // Shop nhận trả ghi giảm doanh thu, chi tiền, nhập kho (đề xuất G2); đơn gốc ở shop khác thì ghi lại shop bán.
    branch: currentBranch(),
    ...(order.branch && order.branch.code !== currentBranch().code ? { sourceBranch: order.branch } : {}),
  }
  // Nhập lại tồn theo đơn vị nhỏ nhất (bên giữ tồn).
  // Hàng lỗi vào kho KTL (NT-BH-024), không về tồn bán.
  for (const l of lines) if (l.condition !== 'bad') db.stock.set(l.sku, (db.stock.get(l.sku) ?? 0) + l.qty * l.unitRatio)
  db.returns.set(ret.id, ret)
  if (approval) Object.assign(approval, { status: 'used', statusText: STATUS_TEXT.used, returnId: ret.id })
  order.returnedAmount = (order.returnedAmount ?? 0) + ret.refundTotal
  return { status: 201, body: { ok: true, data: ret } }
}

/** Huỷ phiếu hoàn vừa ghi (đổi hàng: đơn mới hỏng thì không giữ phiếu hoàn). */
export function rollbackReturn(id: string): void {
  const ret = db.returns.get(id)
  if (!ret) return
  for (const l of ret.lines) if (l.condition !== 'bad') db.stock.set(l.sku, (db.stock.get(l.sku) ?? 0) - l.qty * l.unitRatio)
  const order = findOrder(ret.orderId)
  if (order) order.returnedAmount = (order.returnedAmount ?? 0) - ret.refundTotal
  db.returns.delete(id)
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
    ...(db.shiftWarnings.length ? { warnings: db.shiftWarnings } : {}),
  }
}

/* ------------------------------ Handlers ------------------------------ */

export async function once(request: Request, body: unknown, run: () => { status: number; body: unknown }) {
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
    const order = findOrder(String(params.id))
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

  http.post(url('/pos/return-approvals'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const draft = (await request.json()) as ReturnApprovalDraft
    return once(request, draft, () => createApproval(draft))
  }),

  http.get(url('/pos/return-approvals/:id'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const a = db.returnApprovals.get(String(params.id))
    return a ? ok(a) : fail('NOT_FOUND', undefined, 'Không có yêu cầu trả quá hạn', 404)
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
        // [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: kế toán lưu bảng đếm két theo mệnh giá, trả lại trong phiếu (đóng góp)
        ...(d.cashCount ? { cashCount: d.cashCount } : {}),
        ...(d.cashOther !== undefined ? { cashOther: d.cashOther } : {}),
      }
      db.closedShifts.push(report)
      db.shift = null
      return { status: 200, body: { ok: true, data: report } }
    })
  }),
]
