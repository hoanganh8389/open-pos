// @vitest-environment node
import { existsSync, readFileSync, writeFileSync, mkdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { checkOrderDraft } from './orderRules'
import { GOLDEN_COUNT, goldenCarts, type GoldenFile } from './orderRules.golden'

// [2026-12-24 Võ Hoàng] G5 — cổng TG: bộ giỏ mẫu đóng băng phải ra đúng kết quả của luật TS hiện tại; PHP chạy cùng tệp ở
// tests/test-gio-mau.php (GATE-8). Đổi luật có chủ ý: UPDATE_GOLDEN=1 rồi chạy lại cả hai (đóng góp)

// vitest chạy ở thư mục react/ (npm run test, GATE-8).
const FILE = resolve(process.cwd(), '../tests/golden-carts/gio-mau.json')

describe('giỏ mẫu luật kiểm đơn (TG)', () => {
  if (process.env.UPDATE_GOLDEN === '1') {
    it('ghi lại tệp giỏ mẫu', () => {
      mkdirSync(dirname(FILE), { recursive: true })
      writeFileSync(FILE, JSON.stringify(goldenCarts()) + '\n')
      expect(existsSync(FILE)).toBe(true)
    })
    return
  }

  const golden = JSON.parse(readFileSync(FILE, 'utf8')) as GoldenFile

  it('đủ ~1.000 giỏ, bộ sinh tái lập đúng tệp đã đóng băng (không lẫn dữ liệu ngoài bộ sinh)', () => {
    expect(golden.carts).toHaveLength(GOLDEN_COUNT)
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
      'MANUAL_DISCOUNT', 'MANUAL_REASON_REQUIRED', 'DISCOUNT_INVALID', 'PROMO_QTY_INVALID', 'TOTAL_MISMATCH', 'BELOW_MIN_TOTAL', 'PAYMENT_METHOD_NOT_ALLOWED',
      'CASH_INSUFFICIENT', 'PAYMENT_MISMATCH', 'DEBT_NOT_ALLOWED', 'VOUCHER_NOT_AVAILABLE', 'SHIP_COLLECT_NOT_ALLOWED', 'CODE_FROM_KETOAN']) {
      expect(codes, code).toContain(code)
    }
  })

  it('không có SĐT / tên khách trong tệp giỏ mẫu', () => {
    const text = readFileSync(FILE, 'utf8')
    expect(text).not.toMatch(/"0\d{9}"/)
    expect(text).not.toMatch(/"(phone|customer|name)"/)
  })
})
