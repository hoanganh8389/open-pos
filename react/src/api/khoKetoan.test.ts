// [2026-11-28 Võ Hoàng] NT-BH-053: test Báo cáo tồn kho / Thẻ kho đọc kế toán — chỉ số lượng và giá bán (đóng góp)
import { describe, expect, it } from 'vitest'
import { buildStockRows, cardFromKetoan, groupLabels, movedFromMh24, pricing, saleQty } from './khoKetoan'
import type { Mh24Row } from './soKhoKetoan'
import type { Product } from './types'

const m = (p: Partial<Mh24Row>): Mh24Row => ({
  sku: 'A', name: 'Sữa A', unit: 'Hộp', openQty: 0, inQty: 0, inReturnQty: 0, inTransferQty: 0, outTransferQty: 0, saleQty: 0, returnQty: 0,
  outAdjustQty: 0, adjustQty: 0, otherQty: 0, closeQty: 0, ...p,
})
const prod = (p: Partial<Product>): Product => ({
  id: 'x', sku: 'A', name: 'Sữa A', unitName: 'Hộp', price: 30_000, taxRate: 8, groupCode: 'SUA', barcode: '', variant: 'normal', sendTax: true, ...p,
}) as Product

describe('NT-BH-053 Báo cáo tồn kho từ kế toán', () => {
  it('tồn = tồn cuối MH24; giá bán theo ĐVT nhỏ nhất; SL theo ĐVT bán; max MH17; cần nhập = max − tồn; không cột giá vốn', () => {
    const rows = buildStockRows(
      [m({ closeQty: 25 }), m({ sku: 'B', name: 'B', closeQty: 0 }), m({ sku: 'C', name: 'C', closeQty: 0 })],
      [prod({ units: [{ unit: 'Hộp', ratio: 1, price: 30_000, isDefault: false }, { unit: 'Thùng', ratio: 24, price: 700_000, isDefault: true }] })],
      [{ key: 'C', sku: 'C', name: 'C', unit: 'Hộp', currentMax: 10, suggestedMax: 10, avgPerDay: 1, windowDays: 7, proposedMax: 10 }],
    )
    expect(rows.map((r) => r.sku)).toEqual(['A', 'C']) // B: tồn 0, không max → bỏ
    expect(rows[0]).toMatchObject({ qty: 25, price: 30_000, sale_unit: 'Thùng', sale_unit_ratio: 24, sale_qty_text: '1 Thùng (+1 Hộp lẻ)', max: null, need: null,
      strategic_groups: ['SUA'] })
    expect(rows[1]).toMatchObject({ qty: 0, max: 10, need: 10 })
    for (const r of rows) {
      expect(r).not.toHaveProperty('amount')
      expect(r.in_transit).toBeUndefined()
    }
  })

  // [2026-11-30 Võ Hoàng] Bộ lọc Nhóm hàng hiện tên nhóm (không hiện mã số "26 (2)") (đóng góp)
  it('nhóm hàng: mã nhóm của danh mục bán → tên nhóm kế toán; trùng tên kèm mã; mã lạ / không tải được cây thì giữ mã', () => {
    const g = (code: string, name: string, fullName = name) => ({ code, name, fullName, parentCode: null, isActive: true })
    const groups = [g('26', 'Sữa bột', 'Sữa / Sữa bột'), g('29', 'Khác'), g('32', 'Khác')]
    expect(groupLabels(groups).get('26')).toEqual({ name: 'Sữa bột', path: 'Sữa / Sữa bột' })
    expect(groupLabels(groups).get('29')?.name).toBe('Khác (29)')
    const rows = buildStockRows(
      [m({ closeQty: 5 }), m({ sku: 'B', closeQty: 1 }), m({ sku: 'C', closeQty: 1 })],
      [prod({ groupCode: '26' }), prod({ sku: 'B', groupCode: '99' }), prod({ sku: 'C', groupCode: '32' })], [], groups,
    )
    expect(rows.map((r) => r.strategic_groups)).toEqual([['Sữa bột'], ['99'], ['Khác (32)']])
    expect(rows[0]!.strategic_group_path).toBe('Sữa / Sữa bột')
    expect(buildStockRows([m({ closeQty: 5 })], [prod({ groupCode: '26' })], [])[0]!.strategic_groups).toEqual(['26'])
  })

  it('giá bán: không ĐVT tỉ lệ 1 thì chia giá ĐVT bán cho tỉ lệ; không ĐVT nào thì giá mặt hàng', () => {
    expect(pricing(prod({ units: [{ unit: 'Thùng', ratio: 24, price: 720_000, isDefault: true }] }))).toMatchObject({ price: 30_000, saleUnit: 'Thùng', ratio: 24 })
    expect(pricing(prod({ units: [] }))).toMatchObject({ price: 30_000, ratio: 1 })
    expect(pricing(undefined)).toBeNull()
  })

  it('SL theo ĐVT bán: âm, đủ thùng, chỉ ĐVT nhỏ nhất', () => {
    expect(saleQty(-30, 24, 'Thùng', 'Hộp')).toMatchObject({ sale_qty_text: '-1 Thùng (+6 Hộp lẻ)', sale_qty_parts: { neg: true } })
    expect(saleQty(48, 24, 'Thùng', 'Hộp').sale_qty_text).toBe('2 Thùng')
    expect(saleQty(5, 1, '', 'Hộp').sale_qty_text).toBe('5 Hộp')
  })

  it('Kiểm đặc biệt: chỉ mã có phát sinh trong kỳ, tóm tắt theo cột MH24', () => {
    const r = movedFromMh24([m({ openQty: 10, inQty: 5, saleQty: 3, closeQty: 12 }), m({ sku: 'B', openQty: 7, closeQty: 7 })], { from: '2026-11-01', to: '2026-11-28' })
    expect(Object.keys(r.items)).toEqual(['A'])
    expect(r.items.A).toEqual({ lines: 2, summary: 'Nhập 5 · Xuất bán 3', ton_dau: 10, ton_cuoi: 12 })
    expect(movedFromMh24([m({ inReturnQty: 2, closeQty: 2 })], { from: '2026-11-01', to: '2026-11-28' }).items.A?.summary).toBe('Khách trả 2')
  })

  it('Thẻ kho kế toán → dạng màn: không đơn giá, không mở phiếu website', () => {
    const c = cardFromKetoan({ from: '2026-11-28', to: '2026-11-28', branch: 'CN02', product: { sku: 'A', ten: 'Sữa A', dvt: 'Hộp' }, ton_dau: 50, ton_cuoi: 47,
      rows: [{ ngay: '2026-11-28', phieu: 'CN02BT1', docKey: 'pos:CN02:sale:1', docType: 'sale', loai: 'Xuất bán', dien_giai: 'Xuất bán', nhap: 0, xuat: 3, ton_luy_ke: 47 }] })
    expect(c.rows[0]).toMatchObject({ phieu: 'CN02BT1', phieu_id: 0, don_gia: 0, xuat: 3, ton_luy_ke: 47, code_source: 'pos:CN02:sale:1' })
    expect(c.ton_cuoi).toBe(47)
  })
})
