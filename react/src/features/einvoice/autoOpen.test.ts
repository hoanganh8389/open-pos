import { describe, expect, it } from 'vitest'
import type { Order } from '@/api/types'
import { afterPayEinvoiceOrder } from './autoOpen'

// [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110: đơn chờ kế toán phát hành hoá đơn không mở màn phát hành sau thanh toán (đóng góp)
describe('mở màn hoá đơn sau thanh toán', () => {
  const paid = { id: 'o1', status: 'completed' } as Order
  it('đơn thường: mở; đã xử lý / công tắc tắt: không', () => {
    expect(afterPayEinvoiceOrder(paid, true, null)).toBe(paid)
    expect(afterPayEinvoiceOrder(paid, true, 'o1')).toBeNull()
    expect(afterPayEinvoiceOrder(paid, false, null)).toBeNull()
  })
  it('đơn chờ kế toán phát hành (einvoiceHold): không mở', () => {
    expect(afterPayEinvoiceOrder({ ...paid, einvoiceHold: { status: 'waiting' } }, true, null)).toBeNull()
  })
})
