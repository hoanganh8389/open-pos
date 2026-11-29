import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { localBusinessDate } from '@/features/checkout/checkout'
import { returnErrorMessage } from '@/features/returns/returnErrors'
import { db, resetDb } from '@/mocks/db'
import { decideApproval } from '@/mocks/handlers/group-b/backoffice'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError, api } from './client'
import { submitOrder } from './orders'
import type { Bootstrap, Order, OrderDraft, Product, Returnable, ReturnApprovalRequest, ReturnOrder } from './types'

// NT-BH-030 trả lại hàng bán đợt 3 (mock giống module pos kế toán): quá hạn → gửi yêu cầu trả quá hạn, chờ kế toán trưởng duyệt /
// từ chối; duyệt rồi hoàn đúng nội dung đã duyệt (approvalId); shop khác MST → RETURN_OTHER_SHOP.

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
afterEach(() => server.resetHandlers())

const product = (): Product => db.products.find((x) => x.sendTax && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 5)!

async function sellLate(qty = 2): Promise<Order> {
  const p = product()
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty, taxRate: p.taxRate }])
  const draft: OrderDraft = {
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
    customer: { retail: true }, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: qty, clientUnitPrice: p.price }],
    promotionSelections: [], payment: { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }
  const { order } = await submitOrder(draft, uuidv7())
  db.orders.get(order.id)!.businessDate = '2020-01-01'
  return order
}
const post = <T>(path: string, body: unknown) => api.post<T>(path, body, { idempotencyKey: uuidv7() }).then((r) => r.data)
const fail = (p: Promise<unknown>) => p.then(() => null, (e: ApiError) => e)
const cash = () => boot.paymentMethods.find((m) => m.kind === 'cash')!.code

describe('trả quá hạn có duyệt', () => {
  it('quá hạn: gửi yêu cầu → chờ duyệt (chưa hoàn được) → kế toán trưởng duyệt → hoàn đúng nội dung đã duyệt, yêu cầu thành đã dùng', async () => {
    const o = await sellLate()
    const lineId = o.lines[0]!.lineId
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info).toMatchObject({ late: true, approvals: [] })
    const id = uuidv7()
    const req = await post<ReturnApprovalRequest>('/pos/return-approvals', { id, orderId: o.id, lines: [{ lineId, qty: 1, condition: 'good' }], refundMethod: cash(), reason: 'Khách đi xa về' })
    expect(req).toMatchObject({ id, status: 'pending', orderCode: o.code })
    expect((await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)).approvals?.[0]).toMatchObject({ id, status: 'pending' })
    const base = { orderId: o.id, lines: [{ lineId, qty: 1, condition: 'good' }], refundMethod: cash(), reason: 'Khách đi xa về' }

    const wait = await fail(post('/pos/returns', { id: uuidv7(), ...base, approvalId: id }))
    expect(wait?.code).toBe('RETURN_APPROVAL_STATE')
    expect(returnErrorMessage(wait!.code, wait!.details)).toContain('chưa được duyệt')

    decideApproval(id, 'approve', 'Đồng ý')
    expect((await api.get<ReturnApprovalRequest>(`/pos/return-approvals/${id}`)).status).toBe('approved')
    const wrong = await fail(post('/pos/returns', { id: uuidv7(), ...base, lines: [{ lineId, qty: 2 }], approvalId: id }))
    expect(wrong?.code).toBe('RETURN_APPROVAL_MISMATCH')
    const ret = await post<ReturnOrder>('/pos/returns', { id: uuidv7(), ...base, approvalId: id })
    expect(ret.approval).toMatchObject({ id, by: 'Kế toán trưởng', note: 'Đồng ý' })
    expect((await api.get<ReturnApprovalRequest>(`/pos/return-approvals/${id}`)).status).toBe('used')
    expect((await fail(post('/pos/returns', { id: uuidv7(), ...base, approvalId: id })))?.code).toBe('RETURN_APPROVAL_STATE')
  })

  it('kế toán trưởng từ chối → máy thấy "bị từ chối" kèm lý do; không hoàn được; gửi yêu cầu mới được', async () => {
    const o = await sellLate()
    const lineId = o.lines[0]!.lineId
    const id = uuidv7()
    await post('/pos/return-approvals', { id, orderId: o.id, lines: [{ lineId, qty: 1 }], refundMethod: cash(), reason: 'Khách muốn trả' })
    decideApproval(id, 'reject', 'Hàng đã mở')
    const info = await api.get<Returnable>(`/pos/orders/${o.id}/returnable`)
    expect(info.approvals?.[0]).toMatchObject({ status: 'rejected', rejectReason: 'Hàng đã mở' })
    const e = await fail(post('/pos/returns', { id: uuidv7(), orderId: o.id, lines: [{ lineId, qty: 1 }], refundMethod: cash(), reason: 'x', approvalId: id }))
    expect(e?.code).toBe('RETURN_APPROVAL_STATE')
    expect(returnErrorMessage(e!.code, e!.details)).toBe('Yêu cầu trả quá hạn bị từ chối: Hàng đã mở.')
    expect((await post<ReturnApprovalRequest>('/pos/return-approvals', { id: uuidv7(), orderId: o.id, lines: [{ lineId, qty: 1 }], refundMethod: cash(), reason: 'Gửi lại' })).status).toBe('pending')
  })

  it('đơn còn hạn: gửi yêu cầu bị từ chối (not_late) — hoàn luôn', async () => {
    const p = product()
    const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 1, taxRate: p.taxRate }])
    const { order } = await submitOrder({
      id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
      customer: { retail: true }, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price }],
      promotionSelections: [], payment: { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
    }, uuidv7())
    const e = await fail(post('/pos/return-approvals', { id: uuidv7(), orderId: order.id, lines: [{ lineId: order.lines[0]!.lineId, qty: 1 }], refundMethod: cash(), reason: 'x' }))
    expect(e?.code).toBe('RETURN_APPROVAL_STATE')
    expect(returnErrorMessage(e!.code, e!.details)).toContain('còn trong hạn')
  })
})

describe('câu báo lỗi trả hàng đợt 3', () => {
  it('khác MST / chưa khai MST / quá hạn / khác nội dung đã duyệt', () => {
    expect(returnErrorMessage('RETURN_OTHER_SHOP', { orderBranch: 'CN01', cause: 'TAX_CODE_DIFFERENT' })).toContain('khác mã số thuế')
    expect(returnErrorMessage('RETURN_OTHER_SHOP', { cause: 'TAX_CODE_MISSING' })).toContain('chưa khai MST')
    expect(returnErrorMessage('RETURN_EXPIRED', { deadline: '2020-01-04' })).toContain('gửi yêu cầu trả quá hạn')
    expect(returnErrorMessage('RETURN_APPROVAL_MISMATCH', { approvalId: 'x' })).toContain('đúng nội dung đã duyệt')
  })
})

// NT-BH-070: công tắc trả / đổi hàng khác shop (BH17) — máy chủ trả cause CROSS_SHOP_OFF, câu nêu shop bán gốc.
describe('câu báo trả / đổi khác shop bị tắt (NT-BH-070)', () => {
  it('CROSS_SHOP_OFF → "Đơn mua ở CN01 — … mời khách ra CN01"; thiếu mã shop vẫn có câu', () => {
    expect(returnErrorMessage('RETURN_OTHER_SHOP', { orderBranch: 'CN01', cause: 'CROSS_SHOP_OFF' }))
      .toBe('Đơn mua ở CN01 — cửa hàng này không nhận trả / đổi hàng của cửa hàng khác, mời khách ra CN01 hoặc bấm "Gửi yêu cầu trả / đổi khác shop" chờ kế toán trưởng duyệt.')
    expect(returnErrorMessage('RETURN_OTHER_SHOP', { orderBranch: 'CN01', orderBranchName: 'Cầu Giấy', cause: 'CROSS_SHOP_OFF' })).toContain('Đơn mua ở CN01 (Cầu Giấy) —')
    expect(returnErrorMessage('RETURN_OTHER_SHOP', { cause: 'CROSS_SHOP_OFF' })).toContain('mời khách ra cửa hàng đã bán')
    expect(returnErrorMessage('RETURN_OTHER_SHOP', { orderBranch: 'CN01', cause: 'TAX_CODE_DIFFERENT' })).toContain('khác mã số thuế')
  })
})
