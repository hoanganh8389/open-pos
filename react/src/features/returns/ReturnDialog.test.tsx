import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { CORE_VERSION, cartTotals, uuidv7 } from '@tgs/pos-core'
import { exchangeTicket } from '@/api/auth'
import { api } from '@/api/client'
import { submitOrder } from '@/api/orders'
import type { Bootstrap, Order } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { decideApproval } from '@/mocks/handlers/group-b/backoffice'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { ReturnDialog } from './ReturnDialog'

// NT-BH-030: hộp hoàn hàng quá hạn — không còn ô gõ người duyệt; gửi yêu cầu trả quá hạn, hiện chờ duyệt / bị từ chối / đã duyệt.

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

async function sellLate(): Promise<Order> {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && x.price >= 10000 && (db.stock.get(x.sku) ?? 0) >= 5)!
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 2, taxRate: p.taxRate }])
  const { order } = await submitOrder({
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
    customer: { retail: true }, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 2, clientUnitPrice: p.price }],
    promotionSelections: [], payment: { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }, uuidv7())
  db.orders.get(order.id)!.businessDate = '2020-01-01'
  return order
}

const open = (orderId: string) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <ReturnDialog orderId={orderId} onClose={() => {}} />
      </MemoryRouter>
    </QueryClientProvider>,
  )

describe('ReturnDialog — trả quá hạn', () => {
  it('quá hạn: không có ô người duyệt; gửi yêu cầu → chờ duyệt; kế toán trưởng duyệt → hoàn tất được', async () => {
    const o = await sellLate()
    open(o.id)
    const send = await screen.findByRole('button', { name: /Gửi yêu cầu trả quá hạn/ })
    expect(screen.queryByLabelText('Người duyệt')).toBeNull()
    expect(screen.queryByRole('button', { name: /Xác nhận hoàn/ })).toBeNull()
    fireEvent.change(screen.getByLabelText(`Hoàn ${o.lines[0]!.sku}`), { target: { value: '1' } })
    fireEvent.blur(screen.getByLabelText(`Hoàn ${o.lines[0]!.sku}`))
    fireEvent.change(screen.getByLabelText('Lý do hoàn'), { target: { value: 'Khách đi xa về' } })
    fireEvent.click(send)
    expect(await screen.findByText(/chờ kế toán trưởng duyệt\. Chưa duyệt/)).toBeInTheDocument()
    const id = [...db.returnApprovals.keys()][0]!
    decideApproval(id, 'approve', 'Đồng ý')
    fireEvent.click(screen.getByRole('button', { name: 'Kiểm tra lại' }))
    expect(await screen.findByText(/Đã duyệt trả quá hạn — Kế toán trưởng/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Xác nhận hoàn/ })).toBeEnabled()
  })

  it('bị từ chối: hiện lý do, gửi lại yêu cầu được', async () => {
    const o = await sellLate()
    const id = uuidv7()
    await api.post('/pos/return-approvals', { id, orderId: o.id, lines: [{ lineId: o.lines[0]!.lineId, qty: 1 }], refundMethod: 'cash', reason: 'x' }, { idempotencyKey: uuidv7() })
    decideApproval(id, 'reject', 'Hàng đã mở')
    open(o.id)
    expect(await screen.findByText(/bị từ chối: Hàng đã mở/)).toBeInTheDocument()
    await waitFor(() => expect(screen.getByRole('button', { name: /Gửi yêu cầu trả quá hạn/ })).toBeInTheDocument())
  })
})
