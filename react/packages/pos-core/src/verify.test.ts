import { describe, expect, it } from 'vitest'
import { buildSaleUnits } from './units'
import { verifyLine, verifySkuTotals, type VerifyLine } from './verify'

// Tình huống lấy từ bộ test 8 tình huống của POS cũ (docs GIA_VA_DON_VI_TINH.md §10.5) và các lỗi đã gặp (§10.11–10.13).

const milk = buildSaleUnits([
  { unit: 'Lon', ratio: 1, price: 26000 / 4 },
  { unit: 'Lốc_4', ratio: 4, price: 26000, isDefault: true },
  { unit: 'Thùng_24', ratio: 24, price: 150000 },
])
const line = (over: Partial<VerifyLine> = {}): VerifyLine => ({ sku: 'S1', unit: 'Lốc_4', ratio: 4, qty: 2, unitPrice: 26000, taxRate: 8, ...over })

describe('cổng kiểm giỏ trước khi ra đơn', () => {
  it('không có gì đổi: im lặng', () => {
    expect(verifyLine(line(), { stock: 100, taxRate: 8, units: milk })).toEqual({ line: line(), changes: [], notes: [], blocker: null })
  })

  it('tồn 0: chặn, nêu đúng lý do', () => {
    expect(verifyLine(line(), { stock: 0, units: milk }).blocker).toBe('Hết hàng')
    expect(verifyLine(line(), { stock: 8, units: milk }, { otherTabs: 8, sameTabOtherLines: 0 }).blocker).toBe('Tồn còn 8, đang bị hoá đơn khác giữ hết 8')
    expect(verifyLine(line(), { stock: 8, units: milk }, { otherTabs: 0, sameTabOtherLines: 8 }).blocker).toBe(
      'Tồn còn 8, nhưng hoá đơn này đang đặt tổng cộng 16 — bỏ bớt dòng trùng',
    )
  })

  it('hạ ĐVT 2 cấp: 1 thùng mà tồn còn 3 lon → bán 3 lon', () => {
    const r = verifyLine(line({ unit: 'Thùng_24', ratio: 24, qty: 1, unitPrice: 150000 }), { stock: 3, units: milk })
    expect(r.blocker).toBeNull()
    expect(r.line).toMatchObject({ unit: 'Lon', ratio: 1, qty: 3, unitPrice: 6500 })
    expect(r.changes.map((c) => c.type)).toEqual(['unit_downgraded', 'qty_clamped'])
  })

  it('kẹp số lượng theo tồn, quy tròn theo ĐVT', () => {
    const r = verifyLine(line({ qty: 5 }), { stock: 10, units: milk })
    expect(r.line.qty).toBe(2)
    expect(r.changes).toEqual([{ type: 'qty_clamped', message: 'Số lượng 5 → 2 Lốc_4 (tồn chỉ còn 10)' }])
  })

  it('đổi giá: cập nhật và báo giá cũ → mới', () => {
    const r = verifyLine(line({ unitPrice: 25000 }), { stock: 100, units: milk })
    expect(r.line.unitPrice).toBe(26000)
    expect(r.changes).toEqual([{ type: 'price_changed', message: 'Đơn giá 25.000đ → 26.000đ / Lốc_4' }])
  })

  it('ĐVT biến mất khỏi bảng giá → ĐVT bán chính, KHÔNG giữ giá cũ (§10.11)', () => {
    const units = buildSaleUnits([{ unit: 'haha', ratio: 3, price: 45000 }])
    const r = verifyLine(line({ unit: 'Lon', ratio: 1, qty: 8, unitPrice: 490000 }), { stock: 100, units })
    expect(r.line).toMatchObject({ unit: 'haha', ratio: 3, unitPrice: 45000 })
    expect(r.changes[0]).toEqual({ type: 'unit_gone', message: 'ĐVT "Lon" không còn trong bảng giá → chuyển sang "haha"' })
  })

  it('hàng theo lô: không tự đổi số lượng', () => {
    const r = verifyLine(line({ unit: 'Lon', ratio: 1, qty: 5, unitPrice: 6500, isTracking: true }), { stock: 3, units: milk })
    expect(r.line.qty).toBe(5)
    expect(r.blocker).toBeNull()
  })

  it('hai ĐVT cùng tỉ lệ: "mì" không lấy giá của "Lon" (§10.13)', () => {
    const units = buildSaleUnits([
      { unit: 'Lon', ratio: 1, price: 333333, isDefault: true },
      { unit: 'mì', ratio: 1, price: 33333 },
    ])
    const r = verifyLine(line({ unit: 'mì', ratio: 1, qty: 1, unitPrice: 333333 }), { stock: 10, units })
    expect(r.line).toMatchObject({ unit: 'mì', unitPrice: 33333 })
  })

  it('thiếu giá không chặn: bán giá 0, ghi chú nhẹ', () => {
    const noPrice = verifyLine(line({ unit: 'Túi', ratio: 1, qty: 1, unitPrice: 0 }), { stock: 75, units: buildSaleUnits([{ unit: 'Túi', ratio: 1 }]) })
    expect(noPrice).toMatchObject({ blocker: null, changes: [], notes: ['ĐVT "Túi" chưa khai giá — đang bán giá 0'] })
    const noUnits = verifyLine(line({ unitPrice: 5000 }), { stock: 75, units: [] })
    expect(noUnits).toMatchObject({ blocker: null, notes: ['Bảng giá chưa khai ĐVT cho mã này — đang bán giá 0'] })
    expect(noUnits.line.unitPrice).toBe(0)
  })

  it('quà tặng: luôn giá 0, đổi thuế không báo, vẫn kiểm tồn', () => {
    const r = verifyLine(line({ unitPrice: 0, isGift: true }), { stock: 100, taxRate: 5, units: milk })
    expect(r.line).toMatchObject({ unitPrice: 0, taxRate: 5 })
    expect(r.changes).toEqual([])
    expect(verifyLine(line({ isGift: true }), { stock: 0, units: milk }).blocker).toBe('Hết hàng')
  })

  it('thuế suất bị xoá khỏi danh mục: báo, để bước tạo đơn chặn', () => {
    const r = verifyLine(line(), { stock: 100, taxRate: null, units: milk })
    expect(r.line.taxRate).toBeNull()
    expect(r.changes).toEqual([{ type: 'tax_changed', message: 'Mã này CHƯA khai thuế suất — không ra đơn được' }])
  })

  it('server không trả mã / không hỏi tồn: giữ nguyên', () => {
    expect(verifyLine(line(), undefined).line).toEqual(line())
    expect(verifyLine(line({ qty: 500 }), { stock: 0, stockSkipped: true, units: milk }).blocker).toBeNull()
  })

  it('tổng theo mã gồm cả quà (vụ 211132001 Phố Lu: 8 vỉ × 4 + tặng 2 hộp, tồn 33)', () => {
    const lines = [
      { sku: '211132001', qty: 8, ratio: 4 },
      { sku: '211132001', qty: 2, ratio: 1 },
    ]
    expect(verifySkuTotals(lines, { '211132001': { stock: 33 } })).toEqual([
      { sku: '211132001', message: 'Tổng cả hoá đơn (gồm hàng tặng cùng mã) cần 34, tồn chỉ còn 33 — giảm số lượng hoặc bỏ bớt quà' },
    ])
    expect(verifySkuTotals(lines, { '211132001': { stock: 34 } })).toEqual([])
    expect(verifySkuTotals(lines, { '211132001': { stock: 33 } }, new Set(['211132001']))).toEqual([])
  })
})

// [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033 T9: dòng số lẻ kẹp theo tồn tới 3 chữ số lẻ, không hạ ĐVT (đóng góp)
describe('NT-DM-033 — kẹp tồn dòng số lẻ', () => {
  const veg = buildSaleUnits([{ unit: 'Gam', ratio: 1, price: 25, allowDecimal: true }, { unit: 'Kg', ratio: 1000, price: 25000, isDefault: true, allowDecimal: true }])
  it('tồn 250 g, gõ 0,3 Kg → 0,25 Kg, câu báo in số lẻ', () => {
    const r = verifyLine({ sku: 'RAU', unit: 'Kg', ratio: 1000, qty: 0.3, unitPrice: 25000, taxRate: 0 }, { stock: 250, units: veg })
    expect(r.blocker).toBeNull()
    expect(r.line).toMatchObject({ unit: 'Kg', qty: 0.25 })
    expect(r.changes).toEqual([{ type: 'qty_clamped', message: 'Số lượng 0,3 → 0,25 Kg (tồn chỉ còn 250)' }])
  })
  it('buildSaleUnits giữ cờ allowDecimal; qtyDecimalsOf theo công tắc', async () => {
    const { qtyDecimalsOf, maxSaleQty, floorQty } = await import('./units')
    expect(veg.map((u) => u.allowDecimal)).toEqual([true, true])
    expect(buildSaleUnits([{ unit: 'Hộp', ratio: 1 }])[0]).not.toHaveProperty('allowDecimal')
    expect([qtyDecimalsOf(veg[1], true), qtyDecimalsOf(veg[1], false), qtyDecimalsOf({}, true), qtyDecimalsOf(null, true)]).toEqual([3, 0, 0, 0])
    expect([maxSaleQty(250, 1000), maxSaleQty(250, 1000, 3), maxSaleQty(1001, 3, 3), floorQty(0.3, 3)]).toEqual([0, 0.25, 333.666, 0.3])
  })
})
