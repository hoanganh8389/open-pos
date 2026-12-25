// [2026-12-25 Võ Hoàng] G8 — luật hoàn / đổi của kế toán chép sang máy bán + WP cho shop nguồn `local` (chốt anh Hoàng 25/12 ý 3) (đóng góp)
/**
 * Bản chép NGUYÊN luật thuần `computeReturn` của module pos kế toán (open-ketoan modules/pos/api/domain/returns.ts, NT-BH-005 / 024 / 030 /
 * 035 / 038 / 070 / 087) để shop nguồn `local` (WP ghi gốc) trả / đổi khi kế toán sập. Bản PHP: TGS_POS_Return_Rules; giỏ mẫu
 * tests/golden-carts/tra-mau.json giữ hai bên khớp từng đồng (returnRules.golden.ts). Sửa luật thì sửa cả kế toán → đây → PHP.
 *
 *   tiền hoàn dòng = làm tròn(tiền khách đã trả cho dòng × SL trả ÷ SL bán); trả hết dòng → đúng phần còn lại;
 *   chưa thuế = làm tròn(tiền hoàn ÷ (1 + thuế suất)); trả hết dòng → chưa thuế còn lại của dòng; thuế = tiền hoàn − chưa thuế.
 *   Hạn trả theo shop (quá hạn cần yêu cầu đã duyệt); trả khác shop: công tắc BH17 rồi cùng MST chi nhánh; đơn có hoá đơn MST → không trả;
 *   quà vượt suất phải trả kèm; quà đổi điểm không trả; hàng lỗi → kho KTL (chưa khai → chặn); quà nguyên vẹn → kho quà KKM.
 */

/** Lỗi nghiệp vụ (như OrderProblem của kế toán): `reason` = mã hợp đồng POS. */
import { roundMoneyVnd } from './money'
import { netFromGrossCore } from './tax'

export type ReturnProblem = { kind: 'validation' | 'conflict'; reason: string; message: string; details?: unknown }


/** Loại hình thức theo mã danh mục kế toán (paymentKind của kế toán, D-MP-4). Mã lạ coi như chuyển khoản. */
export function returnPaymentKind(code: string): 'cash' | 'qr' | 'transfer' | 'card' | 'voucher' | 'credit' | 'offset' {
  const k: Record<string, 'cash' | 'qr' | 'transfer' | 'card' | 'voucher' | 'credit' | 'offset'> = {
    TM: 'cash', CK: 'transfer', QR: 'qr', POS: 'card', VOUCHER: 'voucher', CONGNO: 'credit', DOI_TRU: 'offset',
  }
  return k[code.toUpperCase()] ?? 'transfer'
}

/** Phần đối trừ của đổi hàng (isOffsetMethod của kế toán). */
export const isReturnOffsetMethod = (code: string): boolean => returnPaymentKind(code) === 'offset' || code.toLowerCase() === 'doi_tru'

export type ReturnSoldLine = {
  lineId: string
  sku: string
  name: string
  unitName: string
  unitRatio: number
  soldQty: number
  net: number
  tax: number
  taxRate: number
  taxCode: string
  itemId: string | null
  isGift: boolean
  promotionId?: number
  policyKey?: string
  loyaltyGift?: boolean
  manualGift?: boolean
  giftKey?: string
}

export type ReturnDone = { qty: number; refund: number; net: number }

export type ReturnableRuleLine = {
  lineId: string
  sku: string
  name: string
  unitName: string
  unitRatio: number
  isGift: boolean
  promotionId?: number
  policyKey?: string
  soldQty: number
  returnedQty: number
  returnableQty: number
  lineTotal: number
  refundedAmount: number
  loyaltyGift?: boolean
  notReturnable?: 'LOYALTY_GIFT'
  manualGift?: boolean
  giftKey?: string
}

export function returnableRuleLines(lines: readonly ReturnSoldLine[], done: Readonly<Record<string, ReturnDone>>): ReturnableRuleLine[] {
  return lines.map((l) => {
    const d = done[l.lineId] ?? { qty: 0, refund: 0, net: 0 }
    return {
      lineId: l.lineId, sku: l.sku, name: l.name, unitName: l.unitName, unitRatio: l.unitRatio, isGift: l.isGift,
      ...(l.promotionId !== undefined ? { promotionId: l.promotionId } : {}),
      ...(l.policyKey !== undefined ? { policyKey: l.policyKey } : {}),
      soldQty: l.soldQty, returnedQty: d.qty, returnableQty: l.loyaltyGift ? 0 : Math.max(0, l.soldQty - d.qty),
      lineTotal: l.net + l.tax, refundedAmount: d.refund,
      ...(l.loyaltyGift ? { loyaltyGift: true, notReturnable: 'LOYALTY_GIFT' as const } : {}),
      ...(l.manualGift ? { manualGift: true } : {}),
      ...(l.isGift && l.giftKey ? { giftKey: l.giftKey } : {}),
    }
  })
}

function refundOf(l: Pick<ReturnableRuleLine, 'soldQty' | 'returnedQty' | 'lineTotal' | 'refundedAmount'>, qty: number): number {
  if (!(qty > 0)) return 0
  if (l.returnedQty + qty >= l.soldQty) return l.lineTotal - l.refundedAmount
  return roundMoneyVnd((l.lineTotal * qty) / l.soldQty)
}

function splitOf(line: ReturnSoldLine, done: ReturnDone, qty: number, refund: number): { net: number; tax: number } {
  const net = done.qty + qty >= line.soldQty ? line.net - done.net : netFromGrossCore(refund, line.taxRate)
  return { net, tax: refund - net }
}

function daysBetween(businessDate: string, today: string): number {
  const at = (d: string) => Date.UTC(+d.slice(0, 4), +d.slice(5, 7) - 1, +d.slice(8, 10))
  return Math.round((at(today) - at(businessDate)) / 86_400_000)
}

function deadlineOf(businessDate: string, days: number): string {
  const d = new Date(Date.UTC(+businessDate.slice(0, 4), +businessDate.slice(5, 7) - 1, +businessDate.slice(8, 10)))
  d.setUTCDate(d.getUTCDate() + days)
  return d.toISOString().slice(0, 10)
}

/** Quà vượt suất phải trả kèm (requiredGiftReturns của kế toán). lineId quà → SL tối thiểu trên phiếu. Thứ tự khoá = thứ tự gặp. */
export function giftReturnsRequired(
  lines: readonly ReturnableRuleLine[], qty: ReadonlyMap<string, number>, policySkus: (key: string) => readonly string[] | null,
): Map<string, number> {
  const out = new Map<string, number>()
  const groupOf = (l: ReturnableRuleLine): string | null =>
    !l.isGift || l.loyaltyGift ? null : l.manualGift ? 't:' : l.promotionId !== undefined ? `p:${l.promotionId}` : l.policyKey ? `k:${l.policyKey}` : null
  const groups = [...new Set(lines.map(groupOf).filter((g): g is string => g !== null))]
  for (const group of groups) {
    const skus = group === 't:' ? null : group.startsWith('p:') ? null : policySkus(group.slice(2))
    const mains = lines.filter((l) => !l.isGift && (!skus || skus.length === 0 || skus.includes(l.sku)))
    const sold = mains.reduce((t, l) => t + l.soldQty, 0)
    if (sold <= 0) continue
    const kept = mains.reduce((t, l) => t + l.soldQty - l.returnedQty - (qty.get(l.lineId) ?? 0), 0)
    const gifts = lines.filter((l) => groupOf(l) === group)
    const giftSold = gifts.reduce((t, l) => t + l.soldQty, 0)
    const entitled = group === 't:' ? (kept > 0 ? giftSold : 0) : Math.floor((giftSold * Math.max(0, kept)) / sold)
    let excess = gifts.reduce((t, l) => t + l.soldQty - l.returnedQty - (qty.get(l.lineId) ?? 0), 0) - entitled
    for (const g of gifts) {
      if (excess <= 0) break
      const take = Math.min(g.soldQty - g.returnedQty - (qty.get(g.lineId) ?? 0), excess)
      if (take > 0) out.set(g.lineId, (qty.get(g.lineId) ?? 0) + take)
      excess -= take
    }
  }
  return out
}

export type ReturnCrossShop = { enabled: boolean; offShops: readonly string[] }

const crossShopOffMessage = (orderBranch: string, orderBranchName?: string) => {
  const shop = orderBranchName && orderBranchName !== orderBranch ? `${orderBranch} (${orderBranchName})` : orderBranch
  return `Đơn mua ở ${shop} — cửa hàng này không nhận trả / đổi hàng của cửa hàng khác, mời khách ra ${orderBranch}`
    + ' hoặc bấm "Gửi yêu cầu trả / đổi khác shop" chờ kế toán trưởng duyệt'
}

function otherShop(orderBranch: string, orderTax: string | undefined, hereBranch: string, hereTax: string | undefined, cross?: ReturnCrossShop, orderBranchName?: string): ReturnProblem | null {
  if (orderBranch === hereBranch) return null
  if (cross && !(cross.enabled && !cross.offShops.includes(hereBranch))) {
    return { kind: 'conflict', reason: 'POS_RETURN_OTHER_SHOP', message: crossShopOffMessage(orderBranch, orderBranchName),
      details: { orderBranch, ...(orderBranchName ? { orderBranchName } : {}), cause: 'CROSS_SHOP_OFF', branch: hereBranch, scope: cross.enabled ? 'shop' : 'all', approvable: true } }
  }
  const a = (orderTax ?? '').trim()
  const b = (hereTax ?? '').trim()
  const missing = [...(a ? [] : [orderBranch]), ...(b ? [] : [hereBranch])]
  if (missing.length) {
    return { kind: 'conflict', reason: 'POS_RETURN_OTHER_SHOP',
      message: `Đơn của cửa hàng ${orderBranch}: chưa khai MST chi nhánh ${missing.join(', ')} ở Danh mục chi nhánh — chỉ trả khác cửa hàng khi hai cửa hàng cùng mã số thuế`,
      details: { orderBranch, cause: 'TAX_CODE_MISSING', branches: missing } }
  }
  if (a !== b) {
    return { kind: 'conflict', reason: 'POS_RETURN_OTHER_SHOP',
      message: `Đơn của cửa hàng ${orderBranch} khác mã số thuế với cửa hàng ${hereBranch} — mang về trả ở cửa hàng cùng MST`,
      details: { orderBranch, cause: 'TAX_CODE_DIFFERENT' } }
  }
  return null
}

export type ReturnCondition = 'good' | 'bad'
type ReqLine = { lineId: string; qty: number; condition?: ReturnCondition }

/** Dòng phiếu trả khớp đúng dòng của yêu cầu đã duyệt (sameReturnLines của kế toán, NT-BH-030 Q2). */
export function sameApprovedLines(approved: readonly ReqLine[], draft: readonly ReqLine[]): boolean {
  const norm = (ls: readonly ReqLine[]) => {
    const m = new Map<string, number>()
    for (const l of ls) {
      const k = `${l.lineId}|${l.condition ?? 'good'}`
      m.set(k, (m.get(k) ?? 0) + l.qty)
    }
    return m
  }
  const a = norm(approved)
  const b = norm(draft)
  if (a.size !== b.size) return false
  for (const [k, v] of a) {
    const w = b.get(k)
    if (w === undefined || Math.abs(w - v) > 1e-9) return false
  }
  return true
}

export type ReturnRuleInput = {
  draft: { id: string; lines: readonly ReqLine[]; refundMethod: string; reason: string }
  order: { status: string; branchCode: string; businessDate: string; buyerTaxCode?: string; branchTaxCode?: string; branchName?: string }
  lines: readonly ReturnSoldLine[]
  /** Đã trả ở các phiếu trước theo lineId. */
  done: Readonly<Record<string, ReturnDone>>
  branchCode: string
  branchTaxCode?: string
  crossShop?: ReturnCrossShop
  crossApproved?: boolean
  today: string
  days: number
  approved?: boolean
  paymentMethods: readonly { code: string; name: string }[]
  exchange: boolean
  badWarehouse?: string | null
  badWarehouseIssue?: string
  giftWarehouse?: string | null
  policySkus?: Readonly<Record<string, readonly string[] | null>>
}

export type ReturnRuleLine = ReturnSoldLine & { qty: number; refund: number; refundNet: number; refundTax: number; condition: ReturnCondition; warehouseCode?: string }
export type ReturnRuleResult = { lines: ReturnRuleLine[]; refundTotal: number; net: number; tax: number; late: boolean; deadline: string; methodCode: string | null }

const fail = (kind: ReturnProblem['kind'], reason: string, message: string, details?: unknown): { problem: ReturnProblem } => ({ problem: { kind, reason, message, ...(details !== undefined ? { details } : {}) } })

/** computeReturn của kế toán. */
export function computeReturnRules(input: ReturnRuleInput): ReturnRuleResult | { problem: ReturnProblem } {
  const { draft, order, lines, done } = input
  if (order.status !== 'completed') return fail('conflict', 'POS_ORDER_NOT_RETURNABLE', 'Chỉ trả hàng của đơn đã hoàn tất')
  const other = otherShop(order.branchCode, order.branchTaxCode, input.branchCode, input.branchTaxCode, input.crossApproved ? undefined : input.crossShop, order.branchName)
  if (other) return { problem: other }
  const taxCode = order.buyerTaxCode?.trim() ?? ''
  if (taxCode) return fail('conflict', 'POS_RETURN_TAX_INVOICE', `Đơn đã xuất hoá đơn cho MST ${taxCode} — máy bán không trả / đổi; kế toán lập phiếu trả BH11 kèm hoá đơn điều chỉnh`, { taxCode })
  if (!draft.reason.trim()) return fail('validation', 'POS_RETURN_REASON', 'Thiếu lý do trả hàng')

  let methodCode: string | null = null
  if (input.exchange) {
    if (!isReturnOffsetMethod(draft.refundMethod)) return fail('validation', 'POS_REFUND_METHOD', 'Đổi hàng: tiền hàng trả phải là đối trừ (doi_tru)')
  } else {
    const m = input.paymentMethods.find((x) => x.code === draft.refundMethod)
    const kind = m ? returnPaymentKind(m.code) : null
    if (!m || (kind !== 'cash' && kind !== 'transfer')) {
      return fail('validation', 'POS_REFUND_METHOD', `Trả tiền khách bằng tiền mặt hoặc chuyển khoản (mã ${draft.refundMethod} không dùng được)`, { method: draft.refundMethod })
    }
    methodCode = m.code
  }

  const deadline = deadlineOf(order.businessDate, input.days)
  const late = daysBetween(order.businessDate, input.today) > input.days
  if (late && !input.approved) {
    return fail('validation', 'POS_RETURN_EXPIRED', `Quá hạn trả (hạn cuối ${deadline}): gửi yêu cầu trả quá hạn, chờ kế toán trưởng duyệt rồi mới lập phiếu`, { deadline })
  }

  const byId = new Map(lines.map((l) => [l.lineId, l]))
  const avail = returnableRuleLines(lines, done)
  const availById = new Map(avail.map((l) => [l.lineId, l]))
  const qty = new Map<string, number>()
  const cond = new Map<string, ReturnCondition>()
  for (const x of draft.lines) {
    qty.set(x.lineId, (qty.get(x.lineId) ?? 0) + x.qty)
    const c = x.condition ?? 'good'
    const was = cond.get(x.lineId)
    if (was && was !== c) return fail('validation', 'POS_RETURN_CONDITION', `Dòng ${x.lineId}: một phiếu trả chỉ một tình trạng cho mỗi dòng — phần lỗi lập phiếu trả riêng`, { lineId: x.lineId })
    cond.set(x.lineId, c)
  }
  for (const [lineId, q] of qty) {
    const a = availById.get(lineId)
    if (!a) return fail('validation', 'POS_RETURN_QTY', `Dòng ${lineId} không có trong đơn`, { lineId })
    if (a.loyaltyGift) return fail('validation', 'POS_RETURN_LOYALTY_GIFT', `Dòng ${a.sku}: quà đổi bằng điểm không trả được`, { lineId, sku: a.sku })
    if (q > a.returnableQty) return fail('validation', 'POS_RETURN_QTY', `Dòng ${a.sku}: còn trả được ${a.returnableQty}, xin trả ${q}`, { lineId, returnableQty: a.returnableQty })
  }
  const needGifts = giftReturnsRequired(avail, qty, (key) => input.policySkus?.[key] ?? null)
  const missing = [...needGifts].filter(([id, need]) => (qty.get(id) ?? 0) < need).map(([lineId, need]) => ({ lineId, qty: need }))
  if (missing.length) return fail('validation', 'POS_GIFT_REQUIRED', 'Trả hàng chính thì phải trả kèm quà vượt suất', { gifts: missing })
  if ([...cond.values()].includes('bad') && !input.badWarehouse) {
    return fail('validation', 'POS_RETURN_NO_BAD_WAREHOUSE',
      `Cửa hàng ${input.branchCode} chưa có kho hàng trả lại (loại KTL) cho hàng lỗi / hết hạn — kế toán khai kho ở Danh mục kho (DM18) rồi chọn ở Cài đặt bán hàng (BH17)${input.badWarehouseIssue ? ` (${input.badWarehouseIssue})` : ''}`,
      { branchCode: input.branchCode })
  }

  const out: ReturnRuleLine[] = []
  for (const [lineId, q] of qty) {
    const l = byId.get(lineId)!
    const d = done[lineId] ?? { qty: 0, refund: 0, net: 0 }
    const refund = refundOf(availById.get(lineId)!, q)
    const { net, tax } = splitOf(l, d, q, refund)
    const condition = cond.get(lineId) ?? 'good'
    const wh = condition === 'bad' ? input.badWarehouse : l.isGift ? input.giftWarehouse : null
    out.push({ ...l, qty: q, refund, refundNet: net, refundTax: tax, condition, ...(wh ? { warehouseCode: wh } : {}) })
  }
  const net = out.reduce((t, l) => t + l.refundNet, 0)
  const tax = out.reduce((t, l) => t + l.refundTax, 0)
  return { lines: out, refundTotal: net + tax, net, tax, late, deadline, methodCode }
}
