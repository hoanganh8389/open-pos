import { type CartLineAmountInput } from './cart'
import { toVnd, type Vnd } from './money'
import { lineAmounts } from './tax'
import { sameUnit } from './units'

// [2026-12-24 Võ Hoàng] G5 — LUẬT KIỂM ĐƠN dạng hàm thuần (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §4.4, chốt Q8; ADR G0 §2 ý 5) (đóng góp)
//
// Máy bán (TS) và WordPress (PHP, includes/class-tgs-pos-order-rules.php) chạy CÙNG luật này trên đơn gửi lên ở chế độ nguồn `local`
// (tgs_pos_source_mode): đơn hợp lệ hay không, tiền từng dòng, tổng, tiền thối. Bộ ~1.000 giỏ mẫu (tests/golden-carts/gio-mau.json)
// chạy trên cả hai: lệch MỘT đồng hoặc khác một mã lỗi ở bất kỳ giỏ nào là cổng đỏ (orderRules.golden.test.ts + tests/test-gio-mau.php).
//
// Không đọc CSDL, không gọi mạng, không dùng giờ máy: mọi thứ cần biết (danh mục, quyền, hình thức thu) đi vào qua `ctx`.
// Tiền: giá niêm yết đã gồm thuế, tách thuế ngược như tax.ts (lineAmounts) — cùng số với đường cũ của kế toán / POS PHP.
//
// Sửa luật ở đây thì sửa PHP cùng lượt và chạy lại giỏ mẫu (UPDATE_GOLDEN=1 chỉ khi đã đổi luật có chủ ý; ghi vào mô tả PR).

/** Một mặt hàng trong danh mục dùng để kiểm (đọc từ bảng của shop ở WP; ở máy là bản snapshot). */
export type RuleItem = {
  sku: string
  /** Thuế suất %, null = chưa khai (không bán được dòng bán). */
  taxRate: number | null
  /** Còn bán (đang dùng, không cấm bán). */
  sellable: boolean
  /** ĐVT bán: giá trọn 1 ĐVT (gồm thuế), null = chưa khai giá. */
  units: readonly { unit: string; ratio: number; price: Vnd | null }[]
}

export type RulePolicyRef = { key: string; version: number; line: 'gift' | 'discount' }

export type RuleLine = {
  lineId: string
  sku: string
  unitName: string
  unitQty: number
  clientUnitPrice: Vnd
  manualDiscount?: { kind: 'amount'; value: Vnd } | { kind: 'percent'; value: number }
  manualReason?: string
  isGift?: boolean
  giftKey?: string
  promotionId?: number
  policyRef?: RulePolicyRef
  promoDiscount?: Vnd
  promoQty?: number
}

export type RulePayment =
  | { mode: 'cash'; cashGiven: Vnd; debt?: Vnd }
  | { mode: 'qr' }
  | { mode: 'credit' }
  | { mode: 'split'; parts: readonly { method: string; amount: Vnd }[]; debt?: Vnd }

/** Phần đơn (OrderDraft) mà luật đọc. */
export type RuleDraft = {
  lines: readonly RuleLine[]
  payment: RulePayment
  clientTotal: Vnd
  reservedCode?: string
  shipCollect?: { amount: Vnd }
  loyalty?: { redeem: readonly string[] }
}

export type RuleContext = {
  catalog: Readonly<Record<string, RuleItem>>
  /** Người bán có quyền giảm tay / quà tay (NT-BH-087). */
  allowManual: boolean
  /** Mã hình thức thu được dùng (chế độ `local` trước G8: chỉ tiền mặt — chốt anh Hoàng 24/12). */
  cashMethods: readonly string[]
  /** Tổng tối thiểu của đơn (bootstrap.minTotal), 0 = không giới hạn. */
  minTotal: Vnd
}

export type RuleIssueCode =
  | 'EMPTY_ORDER'
  | 'QTY_INVALID'
  | 'NOT_SELLABLE'
  | 'TAX_NOT_DECLARED'
  | 'UNIT_UNKNOWN'
  | 'NO_PRICE'
  | 'PRICE_CHANGED'
  | 'GIFT_WITHOUT_POLICY'
  | 'MANUAL_DISCOUNT'
  | 'MANUAL_REASON_REQUIRED'
  | 'DISCOUNT_INVALID'
  | 'PROMO_QTY_INVALID'
  | 'TOTAL_MISMATCH'
  | 'BELOW_MIN_TOTAL'
  | 'PAYMENT_METHOD_NOT_ALLOWED'
  | 'CASH_INSUFFICIENT'
  | 'PAYMENT_MISMATCH'
  | 'DEBT_NOT_ALLOWED'
  | 'VOUCHER_NOT_AVAILABLE'
  | 'SHIP_COLLECT_NOT_ALLOWED'
  | 'CODE_FROM_KETOAN'

export type RuleIssue = { code: RuleIssueCode; lineId?: string; sku?: string }

export type RuleLineResult = {
  lineId: string
  sku: string
  unitRatio: number
  /** Đơn giá trọn 1 ĐVT theo danh mục (quà = 0). */
  unitPrice: Vnd
  taxRate: number
  /** Khách trả cho dòng (gồm thuế, sau giảm). */
  gross: Vnd
  net: Vnd
  tax: Vnd
  /** Tiền giảm (gồm thuế) của dòng. */
  discount: Vnd
}

export type RuleResult = {
  ok: boolean
  issues: RuleIssue[]
  lines: RuleLineResult[]
  subtotal: Vnd
  taxTotal: Vnd
  total: Vnd
  /** Tiền thối (thu tiền mặt), 0 với hình thức khác. */
  change: Vnd
}

/** Số dòng tối đa / số lượng tối đa một dòng — chặn đơn vô lý trước khi tính. */
export const RULE_MAX_LINES = 200
export const RULE_MAX_QTY = 100_000

/** Mã phiếu dạng số của kế toán (BH10 `BH` + yyMM + 6 số, BH11 `TL…`): đường POS không nhận (ADR G0 §5). */
export const KETOAN_CODE_PATTERN = /^(BH|TL)\d{10}$/

const finite = (n: unknown): n is number => typeof n === 'number' && Number.isFinite(n)
const isZero = (n: unknown): boolean => typeof n === 'number' && n === 0
/** policyRef đúng loại dòng (quà / giảm) và có mã chương trình. */
const policyLine = (ref: RulePolicyRef | null | undefined, kind: RulePolicyRef['line']): boolean =>
  ref != null && ref.line === kind && typeof ref.key === 'string' && ref.key.trim() !== ''


export function checkOrderDraft(draft: RuleDraft, ctx: RuleContext): RuleResult {
  const issues: RuleIssue[] = []
  const add = (code: RuleIssueCode, line?: RuleLine) => {
    issues.push(line ? { code, lineId: line.lineId, sku: line.sku } : { code })
  }
  const lines: RuleLineResult[] = []

  const draftLines = Array.isArray(draft.lines) ? draft.lines : []
  if (!draftLines.length || draftLines.length > RULE_MAX_LINES) add('EMPTY_ORDER')
  if (typeof draft.reservedCode === 'string' && KETOAN_CODE_PATTERN.test(draft.reservedCode.trim().toUpperCase())) add('CODE_FROM_KETOAN')
  if (draft.loyalty != null && Array.isArray(draft.loyalty.redeem) && draft.loyalty.redeem.length > 0) add('VOUCHER_NOT_AVAILABLE')
  if (draft.shipCollect != null && finite(draft.shipCollect.amount) && draft.shipCollect.amount > 0) add('SHIP_COLLECT_NOT_ALLOWED')

  for (const l of draftLines.slice(0, RULE_MAX_LINES)) {
    // Trường tuỳ chọn null = không có (thân JSON từ máy có thể gửi null); PHP dùng isset() cùng nghĩa.
    if (!finite(l.unitQty) || l.unitQty <= 0 || l.unitQty > RULE_MAX_QTY) {
      add('QTY_INVALID', l)
      continue
    }
    const item = typeof l.sku === 'string' && Object.hasOwn(ctx.catalog, l.sku) ? ctx.catalog[l.sku] : undefined
    if (!item || !item.sellable) {
      add('NOT_SELLABLE', l)
      continue
    }
    const unit = item.units.find((u) => sameUnit(u.unit, String(l.unitName ?? '')))
    if (!unit || !finite(unit.ratio) || unit.ratio <= 0) {
      add('UNIT_UNKNOWN', l)
      continue
    }
    const gift = l.isGift === true
    const manualGift = gift && typeof l.giftKey === 'string' && l.giftKey.startsWith('tay:')
    const hasManual = l.manualDiscount != null || manualGift
    if (hasManual && !ctx.allowManual) add('MANUAL_DISCOUNT', l)
    if (hasManual && !(typeof l.manualReason === 'string' && l.manualReason.trim())) add('MANUAL_REASON_REQUIRED', l)

    if (gift) {
      const viaPolicy = policyLine(l.policyRef, 'gift')
      const viaPromotion = finite(l.promotionId) && l.promotionId > 0
      if (!manualGift && !viaPolicy && !viaPromotion) add('GIFT_WITHOUT_POLICY', l)
      if (l.manualDiscount != null || !isZero(l.promoDiscount ?? 0)) add('DISCOUNT_INVALID', l)
      lines.push({ lineId: l.lineId, sku: l.sku, unitRatio: unit.ratio, unitPrice: 0, taxRate: item.taxRate ?? 0, gross: 0, net: 0, tax: 0, discount: 0 })
      continue
    }

    if (item.taxRate === null) {
      add('TAX_NOT_DECLARED', l)
      continue
    }
    if (unit.price === null || !finite(unit.price) || unit.price <= 0) {
      add('NO_PRICE', l)
      continue
    }
    if (!finite(l.clientUnitPrice) || l.clientUnitPrice !== unit.price) add('PRICE_CHANGED', l)

    const promo = l.promoDiscount ?? 0
    const fullGross = toVnd(unit.price * l.unitQty)
    let discountInput: CartLineAmountInput['manualDiscount']
    if (l.manualDiscount != null) {
      const d = l.manualDiscount
      const bad = !finite(d.value) || d.value < 0 || (d.kind === 'percent' ? d.value > 100 : d.value > fullGross)
      if (bad || !isZero(promo)) add('DISCOUNT_INVALID', l)
      if (!bad) discountInput = d.kind === 'amount' ? { kind: 'amount', value: d.value } : { kind: 'percent', value: d.value }
    } else if (!isZero(promo)) {
      if (!finite(promo) || promo < 0 || promo > fullGross || !policyLine(l.policyRef, 'discount')) add('DISCOUNT_INVALID', l)
      else discountInput = { kind: 'amount', value: promo }
    }
    if (l.promoQty != null && (!finite(l.promoQty) || l.promoQty < 0 || l.promoQty > l.unitQty * unit.ratio)) add('PROMO_QTY_INVALID', l)

    const input: CartLineAmountInput = { unitPrice: unit.price, qty: l.unitQty, ...(discountInput ? { manualDiscount: discountInput } : {}) }
    // Tiền dòng = đúng lineAmounts của tax.ts (giảm tay thắng giảm theo chương trình).
    const m = lineAmounts({ ...input, taxRate: item.taxRate })
    lines.push({ lineId: l.lineId, sku: l.sku, unitRatio: unit.ratio, unitPrice: unit.price, taxRate: item.taxRate, gross: m.gross, net: m.net, tax: m.tax, discount: fullGross - m.gross })
  }

  const subtotal = lines.reduce((t, x) => t + x.net, 0)
  const taxTotal = lines.reduce((t, x) => t + x.tax, 0)
  const total = subtotal + taxTotal

  if (!finite(draft.clientTotal) || draft.clientTotal !== total) add('TOTAL_MISMATCH')
  if (ctx.minTotal > 0 && total < ctx.minTotal) add('BELOW_MIN_TOTAL')

  let change = 0
  const p = draft.payment
  if (p.mode === 'cash') {
    if (!ctx.cashMethods.length) add('PAYMENT_METHOD_NOT_ALLOWED')
    if (!isZero(p.debt ?? 0)) add('DEBT_NOT_ALLOWED')
    if (!finite(p.cashGiven) || p.cashGiven < total) add('CASH_INSUFFICIENT')
    else change = p.cashGiven - total
  } else if (p.mode === 'split') {
    if (!isZero(p.debt ?? 0)) add('DEBT_NOT_ALLOWED')
    const parts = Array.isArray(p.parts) ? p.parts : []
    const seen = new Set<string>()
    let sum = 0
    let bad = false
    for (const part of parts) {
      if (!ctx.cashMethods.includes(part.method)) add('PAYMENT_METHOD_NOT_ALLOWED')
      if (seen.has(part.method) || !finite(part.amount) || part.amount <= 0) bad = true
      seen.add(part.method)
      sum += finite(part.amount) ? part.amount : 0
    }
    if (bad || !parts.length || sum !== total) add('PAYMENT_MISMATCH')
  } else {
    // QR, ghi nợ: chưa có ở chế độ `local` (QR / chuyển khoản là G8; luật TGS không nợ).
    add('PAYMENT_METHOD_NOT_ALLOWED')
  }

  return { ok: issues.length === 0, issues: dedupe(issues), lines, subtotal, taxTotal, total, change }
}

/** Bỏ mã lỗi trùng (cùng mã + cùng dòng), giữ thứ tự gặp đầu tiên. */
function dedupe(issues: RuleIssue[]): RuleIssue[] {
  const seen = new Set<string>()
  return issues.filter((i) => {
    const k = `${i.code}|${i.lineId ?? ''}`
    if (seen.has(k)) return false
    seen.add(k)
    return true
  })
}
