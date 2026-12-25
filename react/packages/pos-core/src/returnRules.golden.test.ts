// @vitest-environment node
// [2026-12-25 Võ Hoàng] G8 — cổng hoàn / đổi: giỏ mẫu đóng băng phải ra đúng luật TS hiện tại; PHP chạy cùng tệp ở tests/test-tra-mau.php (đóng góp)
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { computeReturnRules, sameApprovedLines } from './returnRules'
import { RETURN_GOLDEN_COUNT, returnGoldenCases, type ReturnGoldenFile } from './returnRules.golden'

const FILE = resolve(process.cwd(), '../tests/golden-carts/tra-mau.json')

describe('giỏ mẫu hoàn / đổi (G8)', () => {
  if (process.env.UPDATE_GOLDEN === '1') {
    it('ghi lại tệp giỏ mẫu hoàn / đổi', () => {
      mkdirSync(dirname(FILE), { recursive: true })
      writeFileSync(FILE, JSON.stringify(returnGoldenCases()) + '\n')
      expect(existsSync(FILE)).toBe(true)
    })
    return
  }
  const golden = JSON.parse(readFileSync(FILE, 'utf8')) as ReturnGoldenFile

  it('bộ sinh tái lập đúng tệp đã đóng băng, luật hiện tại ra đúng kết quả ghi sẵn', () => {
    expect(golden.cases).toHaveLength(RETURN_GOLDEN_COUNT)
    expect(JSON.parse(JSON.stringify(returnGoldenCases(golden.seed)))).toEqual(golden)
    for (const c of golden.cases) expect(JSON.parse(JSON.stringify(computeReturnRules(c.input)))).toEqual(c.expected)
  })

  it('phủ đủ nhánh luật kế toán: mọi mã lỗi + trả được (tiền mặt / chuyển khoản / đổi hàng, hàng lỗi, quà KKM, trả hết dòng)', () => {
    const reasons = new Set(golden.cases.flatMap((c) => ('problem' in c.expected ? [c.expected.problem.reason] : [])))
    for (const r of ['POS_ORDER_NOT_RETURNABLE', 'POS_RETURN_OTHER_SHOP', 'POS_RETURN_TAX_INVOICE', 'POS_RETURN_REASON', 'POS_REFUND_METHOD', 'POS_RETURN_EXPIRED',
      'POS_RETURN_CONDITION', 'POS_RETURN_QTY', 'POS_RETURN_LOYALTY_GIFT', 'POS_GIFT_REQUIRED', 'POS_RETURN_NO_BAD_WAREHOUSE']) expect(reasons, r).toContain(r)
    const causes = new Set(golden.cases.flatMap((c) => ('problem' in c.expected && c.expected.problem.reason === 'POS_RETURN_OTHER_SHOP' ? [(c.expected.problem.details as { cause: string }).cause] : [])))
    expect([...causes].sort()).toEqual(['CROSS_SHOP_OFF', 'TAX_CODE_DIFFERENT', 'TAX_CODE_MISSING'])
    const ok = golden.cases.flatMap((c) => ('problem' in c.expected ? [] : [{ c, r: c.expected }]))
    expect(ok.length).toBeGreaterThan(80)
    expect(ok.some(({ r }) => r.methodCode === 'TM')).toBe(true)
    expect(ok.some(({ r }) => r.methodCode === 'CK')).toBe(true)
    expect(ok.some(({ r }) => r.methodCode === null)).toBe(true)
    expect(ok.some(({ r }) => r.late)).toBe(true)
    expect(ok.some(({ r }) => r.lines.some((l) => l.warehouseCode === 'KTL01'))).toBe(true)
    expect(ok.some(({ r }) => r.lines.some((l) => l.warehouseCode === 'KKM01'))).toBe(true)
    expect(ok.some(({ r }) => r.lines.some((l) => !Number.isInteger(l.qty)))).toBe(true)
    expect(ok.some(({ c, r }) => r.lines.some((l) => l.qty + (c.input.done[l.lineId]?.qty ?? 0) >= l.soldQty && (c.input.done[l.lineId]?.qty ?? 0) > 0))).toBe(true)
    // Tiền hoàn luôn nguyên đồng, chưa thuế + thuế = tiền hoàn.
    expect(ok.every(({ r }) => r.lines.every((l) => Number.isInteger(l.refund) && l.refundNet + l.refundTax === l.refund) && r.refundTotal === r.net + r.tax)).toBe(true)
  })

  it('sameApprovedLines: khớp theo dòng × tình trạng, không thừa / thiếu', () => {
    expect(sameApprovedLines([{ lineId: 'L1', qty: 2 }], [{ lineId: 'L1', qty: 1 }, { lineId: 'L1', qty: 1, condition: 'good' }])).toBe(true)
    expect(sameApprovedLines([{ lineId: 'L1', qty: 2 }], [{ lineId: 'L1', qty: 2, condition: 'bad' }])).toBe(false)
    expect(sameApprovedLines([{ lineId: 'L1', qty: 2 }], [{ lineId: 'L1', qty: 2 }, { lineId: 'L2', qty: 1 }])).toBe(false)
  })
})
