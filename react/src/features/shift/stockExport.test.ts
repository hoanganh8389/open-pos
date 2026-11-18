import { describe, expect, it } from 'vitest'
import { stockSheetRows } from './stockExport'

describe('Excel tồn kho cuối ca (NT-BH-011)', () => {
  it('có đầu trang, cột STT / Mã / Tên / ĐVT / SL và dòng tổng cộng', () => {
    const rows = stockSheetRows(
      { branch: { code: 'CN01', name: 'Cửa hàng 1' }, rows: [{ sku: 'A', name: 'Sữa A', unit: 'Hộp', qty: 3 }, { sku: 'B', name: 'Sữa B', unit: null, qty: -1 }] },
      'Thu ngân 1',
    )
    expect(rows[0]).toEqual(['TỒN KHO CUỐI CA'])
    expect(rows[1]?.[0]).toContain('CN01')
    expect(rows[3]?.[0]).toContain('Thu ngân 1')
    expect(rows[5]).toEqual(['STT', 'Mã hàng', 'Tên hàng', 'ĐVT', 'Số lượng'])
    expect(rows[6]).toEqual([1, 'A', 'Sữa A', 'Hộp', 3])
    expect(rows[7]).toEqual([2, 'B', 'Sữa B', '', -1])
    expect(rows[8]).toEqual(['', '', 'TỔNG CỘNG', '', 2])
  })
})
