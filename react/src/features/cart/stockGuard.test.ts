import { describe, expect, it } from 'vitest'
import { addProduct, initialCart, newTab, type CartProduct } from './cartLogic'
import { addBlockReason } from './stockGuard'

const NOW = Date.UTC(2026, 10, 3, 2, 0, 0)
const milk: CartProduct = {
  id: '1',
  sku: '120052009',
  name: 'Dielac 110ml',
  unitName: 'Hộp',
  price: 8750,
  taxRate: 8,
  units: [
    { unit: 'Hộp', ratio: 1, price: 8750, isDefault: false },
    { unit: 'Lốc_4', ratio: 4, price: 35000, isDefault: true },
  ],
}

describe('chặn thêm vượt tồn lúc quét', () => {
  it('không biết tồn thì cho thêm (server kiểm lại)', () => {
    expect(addBlockReason(initialCart(NOW), milk, undefined)).toBeNull()
  })

  it('trừ cả hàng ở hoá đơn khác, nói rõ hoá đơn nào đang giữ', () => {
    let s = addProduct(initialCart(NOW), milk, NOW) // Hoá đơn 1: 1 Lốc_4 = 4 hộp
    s = newTab(s, NOW)
    s = addProduct(s, milk, NOW, 1, 'Hộp') // Hoá đơn 2: 1 hộp
    expect(addBlockReason(s, milk, 9, 1, 'Lốc_4')).toBeNull() // còn 4 hộp = đủ 1 lốc
    expect(addBlockReason(s, milk, 8, 1, 'Lốc_4')).toBe('Đã lấy hết tồn Dielac 110ml vào giỏ (tồn 8) — Hoá đơn 1 đang giữ 4, Hoá đơn 2 đang giữ 1.')
    expect(addBlockReason(s, milk, 8, 1, 'Hộp')).toBeNull()
  })

  it('hết hàng / không đủ 1 ĐVT bán chính', () => {
    expect(addBlockReason(initialCart(NOW), milk, 0)).toBe('Dielac 110ml đã hết hàng.')
    expect(addBlockReason(initialCart(NOW), milk, 3)).toBe('Dielac 110ml: tồn 3, không đủ 1 Lốc_4.')
  })
})
