// @vitest-environment node
import { existsSync, readFileSync, writeFileSync, mkdirSync } from 'node:fs'
import { dirname, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { applyBillZ, type BillZResult } from './billZ'
import { BILLZ_GOLDEN_COUNT, billZGolden, type BillZGoldenFile } from './billZ.golden'

// [2026-12-30 Võ Hoàng] G7 — cổng bill Z: bộ giỏ mẫu đóng băng phải ra đúng luật TS hiện tại; PHP chạy cùng tệp ở tests/test-z-mau.php
// (GATE-8). Đổi luật có chủ ý: UPDATE_GOLDEN=1 rồi chạy lại cả hai (đóng góp)

const FILE = resolve(process.cwd(), '../tests/golden-carts/z-mau.json')

describe('giỏ mẫu luật bill Z (TS ↔ PHP)', () => {
  if (process.env.UPDATE_GOLDEN === '1') {
    it('ghi lại tệp giỏ mẫu', () => {
      mkdirSync(dirname(FILE), { recursive: true })
      writeFileSync(FILE, JSON.stringify(billZGolden()) + '\n')
      expect(existsSync(FILE)).toBe(true)
    })
    return
  }
  const golden = JSON.parse(readFileSync(FILE, 'utf8')) as BillZGoldenFile

  it('bộ sinh tái lập đúng tệp đã đóng băng', () => {
    expect(golden.carts).toHaveLength(BILLZ_GOLDEN_COUNT + 9)
    expect(billZGolden(golden.seed).carts.map((c) => c.input)).toEqual(golden.carts.map((c) => c.input))
  })

  it('mọi giỏ: luật TS ra đúng kết quả đã đóng băng', () => {
    const bad = golden.carts.filter((c) => JSON.stringify(applyBillZ(c.input)) !== JSON.stringify(c.expected)).map((c) => c.id)
    expect(bad).toEqual([])
  })

  it('bộ giỏ phủ đủ nhánh: tách bill Z, không tách, hai mã lỗi, mất mạng, chế độ any', () => {
    const ok = golden.carts.filter((c) => c.expected.ok)
    const codes = new Set(golden.carts.flatMap((c) => (c.expected.ok ? [] : [c.expected.problem.code])))
    expect(codes).toEqual(new Set(['BILLZ_ONLY_GIFT', 'BILLZ_NEED_MAIN']))
    expect(ok.filter((c) => c.expected.ok && c.expected.z.length > 0).length).toBeGreaterThan(50)
    expect(ok.filter((c) => c.expected.ok && c.expected.z.length === 0 && c.expected.lines.some((l) => !l.sendTax)).length).toBeGreaterThan(20)
    expect(ok.filter((c) => c.expected.ok && c.expected.lines.some((l) => !l.xuatVat)).length).toBeGreaterThan(20)
  })

  it('ví dụ NT-BH-127 §4: quà bỏ tích → bill Z; hàng bỏ tích → không lên hoá đơn, không tách', () => {
    const ex = golden.carts.slice(0, 9).map((c) => c.expected as BillZResult)
    const ok = (i: number) => { const r = ex[i]; if (!r?.ok) throw new Error(`ca ${i} phải đạt`); return r }
    const bad = (i: number) => { const r = ex[i]; if (!r || r.ok) throw new Error(`ca ${i} phải lỗi`); return r.problem }
    expect(ex[0]).toEqual({ ok: true, lines: [{ lineId: 'L1', zBill: false, xuatVat: true, sendTax: true }, { lineId: 'G1', zBill: true, xuatVat: true, sendTax: false }], main: ['L1'], z: ['G1'] })
    expect(ex[1]).toEqual({ ok: true, lines: [{ lineId: 'L1', zBill: false, xuatVat: false, sendTax: false }, { lineId: 'G1', zBill: false, xuatVat: true, sendTax: true }], main: ['L1', 'G1'], z: [] })
    expect(ok(2).z).toEqual([])
    expect(ok(3).lines.every((l) => l.sendTax)).toBe(true)
    expect(bad(4).code).toBe('BILLZ_NEED_MAIN')
    expect(bad(5)).toEqual({ code: 'BILLZ_ONLY_GIFT', lineId: 'L1', message: 'Bill Z chỉ được tặng quà 0đ — dòng BIOMIL không phải quà' })
    expect(ok(6).ok && ok(7).ok).toBe(true)
    expect(ok(8).z).toEqual([])
  })
})
