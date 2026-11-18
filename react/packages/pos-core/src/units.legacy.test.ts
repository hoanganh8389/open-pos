import fs from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import { DEFAULT_SALE_WINDOW, inSaleWindow, normTime } from './saleWindow'
import { buildSaleUnits, findSaleUnit, pickSellableUnit, preferredSaleUnit, type SaleUnit, type UnitRow } from './units'

// Số kỳ vọng do CHÍNH code POS cũ tính (scripts/doi-chieu-don-vi): JS pos-cart.js / pos-cart-verify.js cho ĐVT,
// PHP TGS_POS_Sale_Guard cho khung giờ. Sửa code cũ thì chạy lại hai script.

type Brief = { unit: string; ratio: number; price: number | null; synthetic: boolean } | null
type Case = {
  id: number
  rows: UnitRow[]
  lookup: { unit: string; ratio: number }
  available: number
  expect: { units: Brief[]; found: Brief; preferred: Brief; sellable: Brief }
}

const dir = path.resolve('scripts/doi-chieu-don-vi')
const cases = JSON.parse(fs.readFileSync(path.join(dir, 'legacy-units.json'), 'utf8')) as Case[]
const brief = (u: SaleUnit | null): Brief => (u ? { unit: u.unit, ratio: u.ratio, price: u.price, synthetic: false } : null)

describe('ĐVT khớp JS POS cũ (600 danh sách ngẫu nhiên)', () => {
  it('danh sách ĐVT: bỏ dòng hỏng, đảo tỉ lệ < 1, xếp tỉ lệ, bỏ trùng', () => {
    const diff = cases.filter((c) => JSON.stringify(buildSaleUnits(c.rows).map(brief)) !== JSON.stringify(c.expect.units))
    expect(diff.map((c) => c.id)).toEqual([])
  })

  it('tìm ĐVT: tên trước, tỉ lệ sau', () => {
    const diff = cases.filter((c) => JSON.stringify(brief(findSaleUnit(buildSaleUnits(c.rows), c.lookup.unit, c.lookup.ratio))) !== JSON.stringify(c.expect.found))
    expect(diff.map((c) => c.id)).toEqual([])
  })

  it('ĐVT chọn sẵn (POS cũ trả đơn vị gốc ảo khi không có ĐVT thật nào; ở đây trả null)', () => {
    const diff = cases.filter((c) => {
      const want = c.expect.preferred?.synthetic ? null : c.expect.preferred
      return JSON.stringify(brief(preferredSaleUnit(buildSaleUnits(c.rows)))) !== JSON.stringify(want)
    })
    expect(diff.map((c) => c.id)).toEqual([])
  })

  it('ĐVT lớn nhất còn bán được theo tồn', () => {
    const diff = cases.filter((c) => JSON.stringify(brief(pickSellableUnit(buildSaleUnits(c.rows), c.available))) !== JSON.stringify(c.expect.sellable))
    expect(diff.map((c) => c.id)).toEqual([])
  })
})

describe('khung giờ bán khớp TGS_POS_Sale_Guard', () => {
  const php = JSON.parse(fs.readFileSync(path.join(dir, 'sale-window.json'), 'utf8')) as {
    inWindow: { open: string; close: string; inside: string[] }[]
    normTime: { in: string; out: string }[]
  }
  const minutes = Array.from({ length: 1440 }, (_, m) => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`)

  it('từng phút trong ngày, 6 khung (thường, qua đêm, cả ngày, 1 phút…)', () => {
    for (const w of php.inWindow) expect(minutes.filter((t) => inSaleWindow(t, w.open, w.close))).toEqual(w.inside)
  })

  it('chuẩn hoá giờ cấu hình', () => {
    for (const t of php.normTime) expect(normTime(t.in)).toBe(t.out)
  })

  it('mặc định 06:30 → 22:15', () => {
    expect(DEFAULT_SALE_WINDOW).toEqual({ open: '06:30', close: '22:15' })
    expect(inSaleWindow('06:29')).toBe(false)
    expect(inSaleWindow('22:14')).toBe(true)
    expect(inSaleWindow('22:15')).toBe(false)
  })
})
