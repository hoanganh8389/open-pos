// @vitest-environment node
import { existsSync, readFileSync, writeFileSync, mkdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { checkOrderDraft } from './orderRules'
import { GOLDEN_COUNT, GOLDEN_MANUAL_COUNT, GOLDEN_PAY_COUNT, GOLDEN_DEBT_COUNT, goldenCarts, type GoldenFile } from './orderRules.golden'
import { RULE_MESSAGES, ruleMessage } from './orderRules'

// [2026-12-24 Võ Hoàng] G5 — cổng TG: bộ giỏ mẫu đóng băng phải ra đúng kết quả của luật TS hiện tại; PHP chạy cùng tệp ở
// tests/test-gio-mau.php (GATE-8). Đổi luật có chủ ý: UPDATE_GOLDEN=1 rồi chạy lại cả hai (đóng góp)

// vitest chạy ở thư mục react/ (npm run test, GATE-8).
const FILE = resolve(process.cwd(), '../tests/golden-carts/gio-mau.json')
// [2026-12-24 Võ Hoàng] Câu báo thu ngân: máy bán và WP cùng một bảng (tests/test-gio-mau.php so PHP với tệp này) (đóng góp)
const MSG_FILE = resolve(process.cwd(), '../tests/golden-carts/cau-bao.json')
const messageFile = () => {
  const samples: [string, string, string][] = []
  for (const code of Object.keys(RULE_MESSAGES)) {
    samples.push([code, '', ruleMessage(code)])
    samples.push([code, 'SP001', ruleMessage(code, 'SP001')])
  }
  samples.push(['MA_LA', '', ruleMessage('MA_LA')], ['MA_LA', 'SP001', ruleMessage('MA_LA', 'SP001')])
  return { version: 1, messages: RULE_MESSAGES, samples }
}

describe('giỏ mẫu luật kiểm đơn (TG)', () => {
  if (process.env.UPDATE_GOLDEN === '1') {
    it('ghi lại tệp giỏ mẫu', () => {
      mkdirSync(dirname(FILE), { recursive: true })
      writeFileSync(FILE, JSON.stringify(goldenCarts()) + '\n')
      writeFileSync(MSG_FILE, JSON.stringify(messageFile(), null, 1) + '\n')
      expect(existsSync(FILE) && existsSync(MSG_FILE)).toBe(true)
    })
    return
  }

  const golden = JSON.parse(readFileSync(FILE, 'utf8')) as GoldenFile

  it('đủ ~1.000 giỏ, bộ sinh tái lập đúng tệp đã đóng băng (không lẫn dữ liệu ngoài bộ sinh)', () => {
    expect(golden.carts).toHaveLength(GOLDEN_COUNT + GOLDEN_MANUAL_COUNT + GOLDEN_PAY_COUNT + GOLDEN_DEBT_COUNT)
    const again = goldenCarts(golden.seed)
    expect(again.catalog).toEqual(golden.catalog)
    expect(again.carts.map((c) => c.draft)).toEqual(golden.carts.map((c) => c.draft))
  })

  it('mọi giỏ: luật TS ra đúng kết quả đã đóng băng (lệch 1 đồng / 1 mã lỗi là đỏ)', () => {
    const bad: string[] = []
    for (const c of golden.carts) {
      const got = checkOrderDraft(c.draft, { ...c.ctx, catalog: golden.catalog })
      if (JSON.stringify(got) !== JSON.stringify(c.expected)) bad.push(c.id)
    }
    expect(bad).toEqual([])
  })

  it('bộ giỏ phủ đủ các nhánh luật (giỏ đúng và mọi mã lỗi)', () => {
    const codes = new Set(golden.carts.flatMap((c) => c.expected.issues.map((i) => i.code)))
    const okCount = golden.carts.filter((c) => c.expected.ok).length
    expect(okCount).toBeGreaterThan(150)
    for (const code of ['EMPTY_ORDER', 'QTY_INVALID', 'NOT_SELLABLE', 'TAX_NOT_DECLARED', 'UNIT_UNKNOWN', 'NO_PRICE', 'PRICE_CHANGED', 'GIFT_WITHOUT_POLICY',
      'MANUAL_DISCOUNT', 'MANUAL_REASON_REQUIRED', 'MANUAL_REASON_TOO_LONG', 'GIFT_SHORT_REASON_REQUIRED', 'DISCOUNT_INVALID', 'PROMO_QTY_INVALID', 'TOTAL_MISMATCH', 'BELOW_MIN_TOTAL', 'PAYMENT_METHOD_NOT_ALLOWED',
      'CASH_INSUFFICIENT', 'PAYMENT_MISMATCH', 'DEBT_NOT_ALLOWED', 'VOUCHER_NOT_AVAILABLE', 'SHIP_COLLECT_NOT_ALLOWED', 'CODE_FROM_KETOAN']) {
      expect(codes, code).toContain(code)
    }
  })

  it('giỏ quyền giảm tay / quà tay: có cả giỏ được (có quyền) và bị chặn (không quyền) cho giảm tay lẫn quà tay', () => {
    const q = golden.carts.filter((c) => c.id.startsWith('Q'))
    const manual = (c: (typeof q)[number]) => c.draft.lines.some((l) => (l.manualDiscount && l.manualDiscount.value > 0 && !l.isGift) || (l.isGift && l.giftKey?.startsWith('tay:') && !l.policyRef && l.promotionId == null))
    expect(q.some((c) => manual(c) && c.ctx.allowManual && c.expected.ok)).toBe(true)
    expect(q.some((c) => manual(c) && !c.ctx.allowManual && c.expected.issues.some((i) => i.code === 'MANUAL_DISCOUNT'))).toBe(true)
    // Giảm 0đ / quà `tay:` có chương trình không phải giảm tay / quà tay: không cần quyền.
    expect(q.some((c) => !c.ctx.allowManual && c.expected.ok && c.draft.lines.some((l) => l.giftKey?.startsWith('tay:') || l.manualDiscount?.value === 0))).toBe(true)
  })

  // [2026-12-25 Võ Hoàng] G8: giỏ hình thức thu của shop local phủ QR chờ tiền, chia tiền có QR, hình thức không được dùng (đóng góp)
  it('giỏ hình thức thu (G8): có QR trả hết, chia tiền có phần QR, chia CK / thẻ, và bị chặn khi danh mục không có hình thức', () => {
    const p = golden.carts.filter((c) => c.id.startsWith('P'))
    expect(p.some((c) => c.draft.payment.mode === 'qr' && c.expected.ok && c.expected.qrAmount === c.expected.total && c.expected.total > 0)).toBe(true)
    expect(p.some((c) => c.draft.payment.mode === 'qr' && !c.ctx.qrMethods && c.expected.issues.some((i) => i.code === 'PAYMENT_METHOD_NOT_ALLOWED'))).toBe(true)
    expect(p.some((c) => c.draft.payment.mode === 'split' && c.expected.ok && c.expected.qrAmount > 0 && c.expected.qrAmount < c.expected.total)).toBe(true)
    expect(p.some((c) => c.draft.payment.mode === 'split' && c.expected.ok && c.expected.qrAmount === 0 && c.draft.payment.parts.some((x) => x.method === 'CK' || x.method === 'POS'))).toBe(true)
    expect(p.some((c) => c.draft.payment.mode === 'split' && c.expected.issues.some((i) => i.code === 'PAYMENT_METHOD_NOT_ALLOWED'))).toBe(true)
    expect(p.some((c) => c.expected.issues.some((i) => i.code === 'PAYMENT_MISMATCH'))).toBe(true)
    // Giỏ cũ (trước G8, không khai qrMethods / payMethods): QR vẫn bị chặn như trước.
    expect(golden.carts.filter((c) => c.id.startsWith('G') && c.draft.payment.mode === 'qr').every((c) => c.expected.issues.some((i) => i.code === 'PAYMENT_METHOD_NOT_ALLOWED') && c.expected.qrAmount === 0)).toBe(true)
  })

  // [2026-12-25 Võ Hoàng] G8: giỏ ghi nợ phủ đủ nhánh luật nợ của kế toán (POS_DEBT_OFF / MISMATCH / NEED_CUSTOMER) (đóng góp)
  it('giỏ ghi nợ (G8): nợ hợp lệ tiền mặt / chia tiền, công tắc tắt, khách thiếu, nợ lệch', () => {
    const d = golden.carts.filter((c) => c.id.startsWith('D'))
    const has = (c: (typeof d)[number], code: string) => c.expected.issues.some((i) => i.code === code)
    const debtOf = (c: (typeof d)[number]) => (c.draft.payment.mode === 'cash' || c.draft.payment.mode === 'split' ? (c.draft.payment.debt ?? 0) : 0)
    expect(d.some((c) => c.draft.payment.mode === 'cash' && c.expected.ok && c.expected.debt > 0 && c.expected.change === 0)).toBe(true)
    expect(d.some((c) => c.draft.payment.mode === 'split' && c.expected.ok && c.expected.debt > 0)).toBe(true)
    expect(d.some((c) => c.expected.ok && c.expected.debt === c.expected.total)).toBe(true)
    expect(d.some((c) => !c.ctx.allowDebt && has(c, 'DEBT_NOT_ALLOWED'))).toBe(true)
    expect(d.some((c) => c.ctx.allowDebt && c.draft.debtorReady !== true && has(c, 'DEBT_NEED_CUSTOMER'))).toBe(true)
    expect(d.some((c) => c.ctx.allowDebt && debtOf(c) > c.expected.total && has(c, 'DEBT_MISMATCH'))).toBe(true)
    expect(d.some((c) => c.ctx.allowDebt && debtOf(c) < 0 && has(c, 'DEBT_MISMATCH'))).toBe(true)
    expect(d.some((c) => c.draft.payment.mode === 'cash' && c.ctx.allowDebt && debtOf(c) > 0 && debtOf(c) <= c.expected.total && has(c, 'DEBT_MISMATCH'))).toBe(true)
    // Công tắc tắt (TGS): mọi giỏ có nợ đều bị chặn, không nhận nợ.
    expect(d.filter((c) => !c.ctx.allowDebt && debtOf(c) !== 0).every((c) => has(c, 'DEBT_NOT_ALLOWED') && c.expected.debt === 0)).toBe(true)
    // Giỏ cũ (không khai allowDebt): nợ vẫn bị chặn như trước.
    expect(golden.carts.filter((c) => !c.id.startsWith('D') && debtOf(c) !== 0).every((c) => has(c, 'DEBT_NOT_ALLOWED'))).toBe(true)
  })

  it('câu báo: tệp cau-bao.json khớp bảng RULE_MESSAGES + cách ghép mã hàng (WP so cùng tệp)', () => {
    expect(JSON.parse(readFileSync(MSG_FILE, 'utf8'))).toEqual(JSON.parse(JSON.stringify(messageFile())))
  })

  it('không có SĐT / tên khách trong tệp giỏ mẫu', () => {
    const text = readFileSync(FILE, 'utf8')
    expect(text).not.toMatch(/"0\d{9}"/)
    expect(text).not.toMatch(/"(phone|customer|name)"/)
  })
})
