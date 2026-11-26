import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import SalesSummaryPage from './SalesSummaryPage'
import { SKU_A, SKU_B, line, order, renderPage, ret, seed } from './testFixtures'

// Tổng hợp bán hàng: một dòng một phiếu; Đã trả / Còn nợ theo hình thức thanh toán (Ghi = chưa trả); phiếu hoàn ghi âm.

const today = localBusinessDate()
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  seed(
    [
      order('o1', { code: 'S1BT00001', date: today, lines: [line('l1', { sku: SKU_A, qty: 2, price: 100000 }), line('l2', { sku: SKU_B, qty: 1, price: 50000 })], customer: { id: 'kh1', name: 'Chị Lan', phone: '0912345678' } }),
      order('o2', {
        code: 'S1BT00002', date: today, lines: [line('l3', { sku: SKU_A, qty: 1, price: 100000 })],
        payment: { mode: 'split', parts: [{ method: 'cash', amount: 60000 }, { method: 'credit', amount: 40000 }] },
      }),
    ],
    [ret('r1', { code: 'S1.B00001', date: today, orderId: 'o1', orderCode: 'S1BT00001', lines: [{ lineId: 'l1', sku: SKU_A, qty: 1, refund: 100000 }] })],
  )
})
afterEach(() => server.resetHandlers())

describe('SalesSummaryPage', () => {
  it('Bán hàng: tổng tiền, đã trả, còn nợ của từng phiếu và chân bảng', async () => {
    renderPage(<SalesSummaryPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('2 phiếu')).toBeInTheDocument())
    expect(t.getByText('S1BT00001')).toBeInTheDocument()
    expect(t.getByText('Tiền mặt + Ghi (thu sau)')).toBeInTheDocument()
    // Nhân viên / Mã NV = thu ngân lập phiếu (NT-BH-043).
    expect(t.getAllByText('Thu ngân (giả)')).toHaveLength(2)
    expect(t.getAllByText('u-fake-1')).toHaveLength(2)
    expect(screen.getByTestId('tong-total')).toHaveTextContent('350.000')
    expect(screen.getByTestId('tong-paid')).toHaveTextContent('310.000')
    expect(screen.getByTestId('tong-debt')).toHaveTextContent('40.000')
    fireEvent.change(screen.getByLabelText('Lọc khách hàng'), { target: { value: 'lan' } })
    await waitFor(() => expect(t.getByText('1 phiếu khớp lọc cột (trang này)')).toBeInTheDocument())
    expect(screen.getByTestId('tong-debt')).toHaveTextContent('0')
  })

  it('Tất cả: thêm phiếu hoàn ghi âm, không còn nợ', async () => {
    renderPage(<SalesSummaryPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('2 phiếu')).toBeInTheDocument())
    fireEvent.change(screen.getByLabelText('Loại báo cáo'), { target: { value: 'all' } })
    await waitFor(() => expect(t.getByText('3 phiếu')).toBeInTheDocument())
    expect(t.getByText('S1.B00001')).toBeInTheDocument()
    expect(screen.getByTestId('tong-total')).toHaveTextContent('250.000')
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('250.000')
    expect(screen.getByTestId('tong-debt')).toHaveTextContent('40.000')
    // Phiếu trả: Ghi chú = lý do trả.
    expect(t.getByText('Khách đổi ý')).toBeInTheDocument()
  })

  it('ô tìm gửi máy chủ (tìm trên cả khoảng lọc)', async () => {
    renderPage(<SalesSummaryPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('2 phiếu')).toBeInTheDocument())
    fireEvent.change(screen.getByLabelText('Tìm trong báo cáo'), { target: { value: '0912345678' } })
    fireEvent.click(screen.getByRole('button', { name: 'Tìm' }))
    await waitFor(() => expect(t.getByText('1 phiếu')).toBeInTheDocument())
    expect(screen.getByTestId('tong-total')).toHaveTextContent('250.000')
  })
})
