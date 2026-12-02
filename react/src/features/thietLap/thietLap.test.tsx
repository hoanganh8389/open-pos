// [2026-11-25 Võ Hoàng] Kiểm hàm dùng chung; 2 màn đăng ký max: maxRequest.test.tsx (đóng góp)
import { describe, expect, it } from 'vitest'
import { applySellSpeed, collectCreateItems, mergeLoaded, numberValue, warningFor, type Change } from './thietLap'

// [2026-12-02 Võ Hoàng] ot-chuong: bỏ màn "Sắp xếp kệ kiểm kho" (đóng góp): bỏ test màn kệ kiểm kho.

describe('hàm dùng chung (chép phép tính JS trang cũ)', () => {
  it('cảnh báo dòng + dòng đem đi tạo phiếu', () => {
    expect(numberValue('')).toBeNull()
    expect(numberValue('1,5')).toBe(1.5)
    expect(numberValue('abc')).toBe(false)
    expect(warningFor(30, null).text).toBe('-')
    expect(warningFor(30, false).text).toBe('Max mới không hợp lệ')
    expect(warningFor(30, 30).text).toBe('Không đổi, sẽ bỏ qua')
    expect(warningFor(30, 45).text).toBe('Sẽ cập nhật: 30 → 45')
    const p = (sku: string, cur: string) => ({ product_sku: sku, product_name: sku, current_max_qty: cur })
    const changes: Record<string, Change> = {
      A: { product: p('A', '30'), raw: '30', proposed: 30, note: '' },
      B: { product: p('B', '0'), raw: '5', proposed: 5, note: 'x' },
      C: { product: p('C', '0'), raw: 'x', proposed: false, note: '' },
      D: { product: p('D', '0'), raw: '', proposed: null, note: 'chỉ ghi chú' },
    }
    expect(collectCreateItems(changes)).toEqual([{ product_sku: 'B', proposed_max_qty: 5, shop_note: 'x' }])
    // Dòng đã gõ lên đầu (kể cả không có trong kết quả tìm); tốc độ bán: đã điền → có bán (tổng giảm dần) → không bán.
    const merged = mergeLoaded([p('X', '0'), p('B', '0'), p('Y', '0')], { B: changes.B!, D: changes.D! })
    expect(merged.map((x) => x.product_sku)).toEqual(['D', 'B', 'X', 'Y'])
    const sorted = applySellSpeed([p('X', '0'), p('B', '0'), p('Y', '0'), p('Z', '0')], { Y: { total: 3, has_sales: true }, Z: { total: 9, has_sales: true } }, { B: changes.B! })
    expect(sorted.map((x) => x.product_sku)).toEqual(['B', 'Z', 'Y', 'X'])
  })
})
