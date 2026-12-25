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

/** Quà chương trình máy bán đã chia (Core tính `entitled`, thu ngân cho `given`); hạ dưới mức thì bắt lý do (NT-BH-087 C6). */
export type RuleGiftEntitlement = { policyKey?: string; sku: string; entitled: number; given: number; reason?: string }

/** Phần đơn (OrderDraft) mà luật đọc. */
export type RuleDraft = {
  lines: readonly RuleLine[]
  payment: RulePayment
  clientTotal: Vnd
  reservedCode?: string
  shipCollect?: { amount: Vnd }
  loyalty?: { redeem: readonly string[] }
  giftEntitlements?: readonly RuleGiftEntitlement[]
  /**
   * [2026-12-25 Võ Hoàng] G8: khách trên đơn đủ tên + SĐT để ghi nợ (debtorReady() — máy bán: khách của tab; WP: khách theo SĐT / mã ở sổ
   * khách shop). Vắng = khách lẻ (đóng góp)
   */
  debtorReady?: boolean
}

/** G8: khách đủ để ghi nợ như kế toán NT-BH-108 — tên (bỏ khoảng trắng) không rỗng và có SĐT. */
export function debtorReady(name: unknown, phone: unknown): boolean {
  return typeof name === 'string' && name.trim() !== '' && typeof phone === 'string' && phone !== ''
}

export type RuleContext = {
  catalog: Readonly<Record<string, RuleItem>>
  /**
   * Người bán có quyền giảm tay / quà tay — một quyền chung như kế toán (bootstrap `manualPromo`, NT-BH-087 C1). Shop nguồn `local`: WP
   * tính theo vai trò được quản trị mạng chọn (chốt anh Hoàng 24/12 ý 3) hoặc cài đặt "mọi người" kéo từ kế toán.
   */
  allowManual: boolean
  /** Mã hình thức thu được dùng (chế độ `local` trước G8: chỉ tiền mặt — chốt anh Hoàng 24/12). */
  cashMethods: readonly string[]
  /**
   * [2026-12-25 Võ Hoàng] G8: mã hình thức thu NGAY khác tiền mặt (chuyển khoản, thẻ) được dùng trong chia tiền; vắng = không có (đóng góp)
   */
  payMethods?: readonly string[]
  /** G8: mã hình thức QR chờ tiền (như kế toán paymentKind 'qr'): trả hết bằng QR hoặc phần QR trong chia tiền → đơn chờ trả tiền. */
  qrMethods?: readonly string[]
  /** Tổng tối thiểu của đơn (bootstrap.minTotal), 0 = không giới hạn. */
  minTotal: Vnd
  /**
   * G8: được ghi nợ — công tắc BH17 "bán ghi nợ tại máy bán" (sellOnCredit) đã kéo về; chưa kéo bao giờ = tắt. TGS: luôn tắt (không nợ,
   * không dư). Như kế toán NT-BH-108: nợ cần khách đủ tên + SĐT; tiền mặt + nợ = số phải trả (không thối khi nợ).
   */
  allowDebt?: boolean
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
  | 'MANUAL_REASON_TOO_LONG'
  | 'GIFT_SHORT_REASON_REQUIRED'
  | 'DISCOUNT_INVALID'
  | 'PROMO_QTY_INVALID'
  | 'TOTAL_MISMATCH'
  | 'BELOW_MIN_TOTAL'
  | 'PAYMENT_METHOD_NOT_ALLOWED'
  | 'CASH_INSUFFICIENT'
  | 'PAYMENT_MISMATCH'
  | 'DEBT_NOT_ALLOWED'
  | 'DEBT_MISMATCH'
  | 'DEBT_NEED_CUSTOMER'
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
  /** G8: phần QR chưa về tiền (như kế toán qrAmount) — > 0 thì đơn chờ trả tiền; các phần QR theo hình thức. */
  qrAmount: Vnd
  qrParts: { method: string; amount: Vnd }[]
  /** G8: tiền ghi nợ được nhận (0 khi không nợ / bị từ chối). */
  debt: Vnd
}

/** Số dòng tối đa / số lượng tối đa một dòng — chặn đơn vô lý trước khi tính. */
export const RULE_MAX_LINES = 200
export const RULE_MAX_QTY = 100_000

/** Lý do giảm tay / quà tay / hạ quà: tối đa 200 ký tự sau khi bỏ khoảng trắng hai đầu (như kế toán, schema.ts manualReason). */
export const RULE_REASON_MAX = 200
/** Tiền tố giftKey của dòng quà tay (kế toán manual-promo.ts RULE_MANUAL_GIFT_PREFIX). */
export const RULE_MANUAL_GIFT_PREFIX = 'tay:'

/** Mã phiếu dạng số của kế toán (BH10 `BH` + yyMM + 6 số, BH11 `TL…`): đường POS không nhận (ADR G0 §5). */
export const KETOAN_CODE_PATTERN = /^(BH|TL)\d{10}$/

const finite = (n: unknown): n is number => typeof n === 'number' && Number.isFinite(n)
const isZero = (n: unknown): boolean => typeof n === 'number' && n === 0
/** policyRef đúng loại dòng (quà / giảm) và có mã chương trình. */
const policyLine = (ref: RulePolicyRef | null | undefined, kind: RulePolicyRef['line']): boolean =>
  ref != null && ref.line === kind && typeof ref.key === 'string' && ref.key.trim() !== ''
// [2026-12-24 Võ Hoàng] G5 — quà tay / giảm tay theo đúng định nghĩa kế toán (bizcity-open-ketoan modules/pos/api/domain/manual-promo.ts) (đóng góp)
/** Quà tay: dòng quà giftKey `tay:…`, KHÔNG theo chương trình (không policyRef / promotionId) — như kế toán isManualGift. */
export const isManualGiftLine = (l: Pick<RuleLine, 'isGift' | 'giftKey' | 'policyRef' | 'promotionId'>): boolean =>
  l.isGift === true && typeof l.giftKey === 'string' && l.giftKey.startsWith(RULE_MANUAL_GIFT_PREFIX) && l.policyRef == null && l.promotionId == null
/** Giảm tay: dòng hàng (không quà) có tiền / % giảm nhập tay > 0 — như kế toán isManualDiscount. */
export const isManualDiscountLine = (l: Pick<RuleLine, 'isGift' | 'manualDiscount'>): boolean =>
  l.isGift !== true && l.manualDiscount != null && finite(l.manualDiscount.value) && l.manualDiscount.value > 0
/** Lý do đã bỏ khoảng trắng hai đầu ('' = chưa có). */
const reasonOf = (v: unknown): string => (typeof v === 'string' ? v.trim() : '')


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
  // Hạ quà chương trình dưới mức: bắt lý do, KHÔNG cần quyền (NT-BH-087 C6, chốt 04/12).
  for (const g of Array.isArray(draft.giftEntitlements) ? draft.giftEntitlements : []) {
    if (g == null || typeof g !== 'object' || !finite(g.given) || !finite(g.entitled) || g.given >= g.entitled) continue
    const r = reasonOf(g.reason)
    const sku = typeof g.sku === 'string' ? g.sku : ''
    if (r === '') issues.push({ code: 'GIFT_SHORT_REASON_REQUIRED', sku })
    else if (r.length > RULE_REASON_MAX) issues.push({ code: 'MANUAL_REASON_TOO_LONG', sku })
  }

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
    const manualGift = isManualGiftLine(l)
    const hasManual = manualGift || isManualDiscountLine(l)
    if (hasManual && !ctx.allowManual) add('MANUAL_DISCOUNT', l)
    if (hasManual && reasonOf(l.manualReason) === '') add('MANUAL_REASON_REQUIRED', l)
    if (reasonOf(l.manualReason).length > RULE_REASON_MAX) add('MANUAL_REASON_TOO_LONG', l)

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
  let qrAmount = 0
  let qrParts: { method: string; amount: Vnd }[] = []
  const payMethods = ctx.payMethods ?? []
  const qrMethods = ctx.qrMethods ?? []
  const p = draft.payment
  // G8: ghi nợ (như kế toán order.ts: POS_DEBT_OFF / POS_DEBT_MISMATCH / POS_DEBT_NEED_CUSTOMER).
  const rawDebt = p.mode === 'cash' || p.mode === 'split' ? (p.debt ?? 0) : 0
  let debt = 0
  if (!isZero(rawDebt)) {
    if (!ctx.allowDebt) add('DEBT_NOT_ALLOWED')
    else if (!finite(rawDebt) || rawDebt < 0 || rawDebt > total) add('DEBT_MISMATCH')
    else {
      debt = rawDebt
      if (draft.debtorReady !== true) add('DEBT_NEED_CUSTOMER')
    }
  }
  if (p.mode === 'cash') {
    if (!ctx.cashMethods.length) add('PAYMENT_METHOD_NOT_ALLOWED')
    const pay = total - debt
    if (!finite(p.cashGiven) || p.cashGiven < pay) add('CASH_INSUFFICIENT')
    else if (debt > 0 && p.cashGiven !== pay) add('DEBT_MISMATCH')
    else change = p.cashGiven - pay
  } else if (p.mode === 'split') {
    const parts = Array.isArray(p.parts) ? p.parts : []
    const seen = new Set<string>()
    let sum = 0
    let bad = false
    for (const part of parts) {
      const isQr = qrMethods.includes(part.method)
      if (!ctx.cashMethods.includes(part.method) && !payMethods.includes(part.method) && !isQr) add('PAYMENT_METHOD_NOT_ALLOWED')
      if (seen.has(part.method) || !finite(part.amount) || part.amount <= 0) bad = true
      seen.add(part.method)
      sum += finite(part.amount) ? part.amount : 0
      if (isQr && finite(part.amount) && part.amount > 0) qrParts.push({ method: part.method, amount: part.amount })
    }
    if (bad || !parts.length || sum + debt !== total) add('PAYMENT_MISMATCH')
    qrAmount = qrParts.reduce((t, x) => t + x.amount, 0)
  } else if (p.mode === 'qr' && qrMethods.length) {
    // G8: trả hết bằng QR (như kế toán: hình thức QR đầu danh mục, đơn chờ trả tiền).
    qrAmount = total
    qrParts = total > 0 ? [{ method: qrMethods[0]!, amount: total }] : []
  } else {
    // Hình thức khác (đổi điểm, công nợ trả sau…): chưa có ở chế độ `local`.
    add('PAYMENT_METHOD_NOT_ALLOWED')
  }

  return { ok: issues.length === 0, issues: dedupe(issues), lines, subtotal, taxTotal, total, change, qrAmount, qrParts, debt }
}

/** Bỏ mã lỗi trùng (cùng mã + cùng dòng + cùng mã hàng), giữ thứ tự gặp đầu tiên. */
function dedupe(issues: RuleIssue[]): RuleIssue[] {
  const seen = new Set<string>()
  return issues.filter((i) => {
    const k = `${i.code}|${i.lineId ?? ''}|${i.sku ?? ''}`
    if (seen.has(k)) return false
    seen.add(k)
    return true
  })
}

// [2026-12-24 Võ Hoàng] G5 — câu báo thu ngân theo mã luật: CÙNG một bảng ở máy bán (kiểm trước khi gửi) và WP (TGS_POS_Order_Rules::MESSAGES),
// tệp tests/golden-carts/cau-bao.json giữ khớp hai bên (đóng góp)
/** Câu báo theo mã luật. Câu không kết thúc bằng dấu chấm thì ghép mã hàng: "<câu>: <mã>." */
export const RULE_MESSAGES: Readonly<Record<RuleIssueCode, string>> = {
  EMPTY_ORDER: 'Đơn chưa có hàng.',
  QTY_INVALID: 'Số lượng không hợp lệ',
  NOT_SELLABLE: 'Mã không bán được ở cửa hàng',
  TAX_NOT_DECLARED: 'Mã chưa khai thuế suất',
  UNIT_UNKNOWN: 'Đơn vị tính không có trong danh mục',
  NO_PRICE: 'Mã chưa có giá bán',
  PRICE_CHANGED: 'Giá đã đổi — tải lại danh mục',
  GIFT_WITHOUT_POLICY: 'Quà không thuộc chương trình',
  MANUAL_DISCOUNT: 'Tài khoản này chưa được giảm tay / tặng quà ngoài chương trình khuyến mại — nhờ người có quyền, hoặc bỏ dòng đó',
  MANUAL_REASON_REQUIRED: 'Giảm tay / quà tay cần lý do',
  MANUAL_REASON_TOO_LONG: 'Lý do tối đa 200 ký tự',
  GIFT_SHORT_REASON_REQUIRED: 'Hạ quà dưới mức chương trình cần lý do',
  DISCOUNT_INVALID: 'Tiền giảm không hợp lệ',
  PROMO_QTY_INVALID: 'Số lượng khuyến mãi không hợp lệ',
  TOTAL_MISMATCH: 'Tổng tiền máy tính khác tổng cửa hàng tính lại — tải lại danh mục.',
  BELOW_MIN_TOTAL: 'Đơn dưới giá trị tối thiểu.',
  PAYMENT_METHOD_NOT_ALLOWED: 'Hình thức thu này chưa dùng được ở chế độ bán độc lập.',
  CASH_INSUFFICIENT: 'Tiền khách đưa chưa đủ.',
  PAYMENT_MISMATCH: 'Các phần thanh toán không khớp tổng đơn.',
  DEBT_NOT_ALLOWED: 'Cửa hàng chưa bật bán ghi nợ tại máy bán (BH17) — khách phải trả đủ.',
  DEBT_MISMATCH: 'Ghi nợ thì tiền khách trả + nợ phải bằng số phải trả.',
  DEBT_NEED_CUSTOMER: 'Ghi nợ phải có khách: nhập tên + SĐT người nợ.',
  VOUCHER_NOT_AVAILABLE: 'Voucher / đổi điểm tạm chưa dùng được ở chế độ bán độc lập.',
  SHIP_COLLECT_NOT_ALLOWED: 'Chưa thu hộ tiền ship ở chế độ bán độc lập.',
  CODE_FROM_KETOAN: 'Số phiếu của phần mềm kế toán không dùng ở đây.',
}

/** Câu báo cho một lỗi luật (cùng cách ghép với WP TGS_POS_Order_Rules::message). */
export function ruleMessage(code: string, sku = ''): string {
  const text = (RULE_MESSAGES as Record<string, string>)[code] ?? 'Đơn không hợp lệ.'
  if (sku !== '' && !text.endsWith('.')) return `${text}: ${sku}.`
  return text.endsWith('.') ? text : `${text}.`
}
