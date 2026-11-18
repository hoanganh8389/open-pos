import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, uuidv7 } from '@tgs/pos-core'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { api } from './client'
import { submitOrder } from './orders'
import type { Bootstrap, CustomerLoyalty, LoyaltyProgramDto, LoyaltyVoucherDto, OrderDraft } from './types'

// Điểm thành viên trên fake API: điểm của khách (sổ điểm), tích điểm khi bán, đổi quà / voucher.

let boot: Bootstrap
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
})

const gold = () => db.customers.find((c) => c.memberLevel === 'gold')!
const plain = () => db.customers.find((c, i) => !c.memberLevel && i % 3 !== 0)!
const BIOMIL = '100021001' // 325.000đ

function draft(customerId: string, over: Partial<OrderDraft> = {}, gifts: { sku: string; key: string }[] = []): OrderDraft {
  const p = db.productsBySku.get(BIOMIL)!
  return {
    id: uuidv7(),
    reservedCode: boot.reservedCodes.sale[0],
    businessDate: '2026-11-02',
    shiftId: boot.openShift!.id,
    exportReasonCode: 'XBA',
    customer: { partnerId: customerId },
    lines: [
      { lineId: uuidv7(), productId: p.id, sku: BIOMIL, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price },
      ...gifts.map((g) => ({ lineId: uuidv7(), productId: g.sku, sku: g.sku, unitName: db.productsBySku.get(g.sku)!.unitName, unitQty: 1, clientUnitPrice: 0, isGift: true, giftKey: g.key })),
    ],
    promotionSelections: [],
    payment: { mode: 'cash', cashGiven: 325000 },
    clientTotal: 325000,
    coreVersion: CORE_VERSION,
    promotionsVersion: boot.promotionsVersion,
    ...over,
  }
}
const loyaltyOf = (id: string) => api.get<CustomerLoyalty>(`/pos/customers/${id}/loyalty`)

describe('điểm thành viên (fake)', () => {
  it('chương trình + điểm của khách: số dư, hạng, lô còn hạn, phần sắp hết hạn', async () => {
    const program = await api.get<LoyaltyProgramDto>('/pos/loyalty/program')
    expect(program.version).toBe(boot.loyaltyVersion)
    const l = await loyaltyOf(gold().id)
    expect(l).toMatchObject({ tierKey: 'gold', tierName: 'Vàng', totalEarned: 6000 })
    expect(l.balance).toBe(6000 - 20)
    expect(l.available).toBe(6000 - 20 - 40) // lô 40 điểm đã quá hạn chưa ghi dòng hết hạn
    expect(l.expiringSoon?.points).toBe(80)
  })

  it('bán cho khách có hồ sơ: tích điểm theo tổng đơn, nhân hệ số hạng TRƯỚC đơn, ghi sổ', async () => {
    const before = await loyaltyOf(gold().id)
    const { order } = await submitOrder(draft(gold().id), uuidv7())
    // 325.000 / 10.000 = 32 điểm × 1,5 (hạng Vàng)
    expect(order.loyalty).toMatchObject({ earned: 48, redeemed: 0, tierKey: 'gold' })
    const after = await loyaltyOf(gold().id)
    expect(after.balance).toBe(before.balance - 40 + 48) // lô quá hạn được ghi hết hạn trong cùng lượt
    expect(after.history[0]).toMatchObject({ kind: 'earn', points: 48, ref: { type: 'order', code: order.code } })
  })

  it('đổi điểm lấy quà: cần dòng quà lp:… đúng số lượng; thiếu thì chặn', async () => {
    const idx = 'lp_3_menmil'
    const ok = await submitOrder(draft(gold().id, { loyalty: { redeem: [idx] } }, [{ sku: '100045001Z', key: `lp:${idx}` }]), uuidv7())
    expect(ok.order.loyalty).toMatchObject({ redeemed: 100 })
    // Quà mã không gửi thuế (Nội bộ, 0đ) nằm ở bill Z
    expect(ok.order.zBill?.lines.find((l) => l.isGift)).toMatchObject({ sku: '100045001Z', unitPrice: 0 })
    await expect(submitOrder(draft(gold().id, { loyalty: { redeem: [idx] } }), uuidv7())).rejects.toMatchObject({ code: 'VALIDATION_ERROR' })
  })

  it('không đủ điểm → chặn; đổi voucher → phát mã', async () => {
    await expect(submitOrder(draft(plain().id, { loyalty: { redeem: ['lp_3_menmil'] } }, [{ sku: '100045001Z', key: 'lp:lp_3_menmil' }]), uuidv7())).rejects.toMatchObject({
      code: 'VALIDATION_ERROR',
    })
    const { order } = await submitOrder(draft(gold().id, { loyalty: { redeem: ['lp_4_vc50k'] } }), uuidv7())
    expect(order.loyalty?.vouchers[0]).toMatchObject({ discountType: 'fixed', discountValue: 50000 })
    expect(order.loyalty?.vouchers[0]?.code).toMatch(/^TGS50-/)
  })

  it('voucher đổi điểm dùng như mã giảm giá: tra được, giảm cả đơn, dùng xong không dùng lại được; khách khác không dùng được', async () => {
    const code = `VC50-${String(db.customers.indexOf(gold())).padStart(4, '0')}`
    expect((await loyaltyOf(gold().id)).vouchers?.map((v) => v.code)).toContain(code)
    expect(await api.get<LoyaltyVoucherDto>(`/pos/loyalty/vouchers/${code}`)).toMatchObject({ status: 'active', discountValue: 50000, customerId: gold().id })
    const withVoucher = (customerId: string, reserved: number) =>
      draft(customerId, {
        reservedCode: boot.reservedCodes.sale[reserved],
        promotionSelections: [{ kind: 'coupon', code }],
        payment: { mode: 'cash', cashGiven: 275000 },
        clientTotal: 275000,
      })
    await expect(submitOrder(withVoucher(plain().id, 0), uuidv7())).rejects.toMatchObject({ code: 'VALIDATION_ERROR', message: expect.stringContaining('khách hàng khác') })
    const { order } = await submitOrder(withVoucher(gold().id, 1), uuidv7())
    expect(order.total).toBe(275000)
    expect(order.usedVouchers).toEqual([code])
    expect(await api.get<LoyaltyVoucherDto>(`/pos/loyalty/vouchers/${code}`)).toMatchObject({ status: 'used', usedOrderCode: order.code })
    expect((await loyaltyOf(gold().id)).vouchers?.map((v) => v.code)).not.toContain(code)
    await expect(submitOrder(withVoucher(gold().id, 2), uuidv7())).rejects.toMatchObject({ code: 'VALIDATION_ERROR', message: expect.stringContaining('không còn hiệu lực') })
  })

  it('voucher phát khi đổi điểm vào kho voucher của khách, dùng được ở đơn sau', async () => {
    const { order } = await submitOrder(draft(gold().id, { loyalty: { redeem: ['lp_4_vc50k'] } }), uuidv7())
    const issued = order.loyalty!.vouchers[0]!.code
    expect((await loyaltyOf(gold().id)).vouchers?.map((v) => v.code)).toContain(issued)
    expect(await api.get<LoyaltyVoucherDto>(`/pos/loyalty/vouchers/${issued}`)).toMatchObject({ status: 'active', customerId: gold().id })
  })
})
