// [2026-12-10 Võ Hoàng] NT-BH-108 (chốt 10/12): đổi hàng được ghi nợ phần chênh còn thiếu (đóng góp)
import { describe, expect, it } from 'vitest'
import { exchangePayment } from './useCheckout'

const codes = { cash: 'TM', offset: 'DOI_TRU' }

describe('đổi hàng + ghi nợ (NT-BH-108)', () => {
  it('đổi hộp 300k lấy hộp 500k, khách đưa 100k, nợ 100k → đối trừ 300k + TM 100k + nợ 100k', () => {
    expect(exchangePayment(300000, 500000, { mode: 'cash', cashGiven: 100000, debt: 100000 }, codes)).toEqual({
      mode: 'split', parts: [{ method: 'DOI_TRU', amount: 300000 }, { method: 'TM', amount: 100000 }], debt: 100000,
    })
  })
  it('nợ hết phần chênh → chỉ đối trừ + nợ', () => {
    expect(exchangePayment(300000, 500000, { mode: 'cash', cashGiven: 0, debt: 200000 }, codes)).toEqual({ mode: 'split', parts: [{ method: 'DOI_TRU', amount: 300000 }], debt: 200000 })
  })
  it('không ghi nợ → như cũ', () => {
    expect(exchangePayment(300000, 500000, { mode: 'cash', cashGiven: 250000 }, codes)).toEqual({ mode: 'split', parts: [{ method: 'DOI_TRU', amount: 300000 }, { method: 'TM', amount: 200000 }] })
  })
})
