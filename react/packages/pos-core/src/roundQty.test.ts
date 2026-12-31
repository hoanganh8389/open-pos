// [2026-12-31 Võ Hoàng] I-0: roundQty thay các bản Math.round(n * 10_000) / 10_000 ở bill / hạn mức / giá combo — phải cho đúng số cũ (đóng góp)
import { describe, expect, it } from 'vitest'
import { QTY_CALC_DECIMALS, roundQty } from './units'

const old = (n: number) => Math.round(n * 10_000) / 10_000

describe('roundQty', () => {
  it('khử sai số dấu phẩy động khi cộng / trừ / chia SL', () => {
    expect(QTY_CALC_DECIMALS).toBe(4)
    expect(roundQty(0.1 + 0.2)).toBe(0.3)
    expect(roundQty(1 - 0.9)).toBe(0.1)
    expect(roundQty(2 / 3)).toBe(0.6667)
    expect(roundQty(7 / 12)).toBe(0.5833)
    expect(roundQty(0.00005)).toBe(0.0001)
    expect(roundQty(-0.00004)).toBe(-0)
    expect(roundQty(5)).toBe(5)
    expect(roundQty(1.23456, 2)).toBe(1.23)
  })

  it('trùng từng số với công thức cũ trên 20.000 SL mẫu (bộ combo: SL / tỉ lệ ĐVT, cộng dồn, phần dư)', () => {
    let seed = 20261231
    const rnd = () => (seed = (seed * 1103515245 + 12345) % 2 ** 31) / 2 ** 31
    for (let i = 0; i < 20_000; i++) {
      const ratio = [1, 3, 4, 6, 12, 24, 48][i % 7]!
      const n = Math.floor(rnd() * 500) / ratio + Math.floor(rnd() * 1000) / 1000 - (i % 5 === 0 ? 0.3 : 0)
      expect(roundQty(n)).toBe(old(n))
    }
  })
})
