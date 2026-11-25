import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import SalesReportPage from './SalesReportPage'
import { SKU_A, SKU_B, line, order, renderPage, ret, seed } from './testFixtures'

// Báo cáo bán hàng: dòng hàng từ đơn + phiếu hoàn của module pos (MSW), lọc Loại báo cáo, lọc cột, chân bảng cộng.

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
      order('o1', { code: 'S1BT00001', date: today, lines: [line('l1', { sku: SKU_A, qty: 2, price: 100000 }), line('l2', { sku: SKU_B, qty: 1, price: 54000, discount: 4000 })], customer: { id: 'kh1', name: 'Chị Lan', phone: '0912345678' } }),
      order('o2', { code: 'S1BT00002', date: today, lines: [line('l3', { sku: SKU_A, qty: 1, price: 100000 })] }),
      order('old', { code: 'S1BT00000', date: '2020-01-01', lines: [line('l9', { sku: SKU_A, qty: 9, price: 100000 })] }),
    ],
    [ret('r1', { code: 'S1.B00001', date: today, orderId: 'o1', orderCode: 'S1BT00001', lines: [{ lineId: 'l1', sku: SKU_A, qty: 1, refund: 100000 }] })],
  )
})
afterEach(() => server.resetHandlers())

const table = async () => within(await screen.findByRole('table'))

describe('SalesReportPage', () => {
  it('Bán hàng: một dòng một mặt hàng của đơn trong ngày, chân bảng cộng thành tiền / thuế / trước thuế', async () => {
    renderPage(<SalesReportPage />)
    const t = await table()
    await waitFor(() => expect(t.getAllByText('S1BT00001')).toHaveLength(2))
    expect(t.getByText('S1BT00002')).toBeInTheDocument()
    expect(t.queryByText('S1BT00000')).toBeNull()
    expect(t.getByText('3 dòng hàng')).toBeInTheDocument()
    // 200.000 + 50.000 + 100.000; thuế 8% tách ngược từng dòng.
    expect(screen.getByTestId('tong-amount')).toHaveTextContent('350.000')
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('350.000')
    expect(screen.getByTestId('tong-baseQty')).toHaveTextContent('4')
    expect(screen.getByTestId('tong-tax')).toHaveTextContent('25.926')
    expect(screen.getByTestId('tong-beforeTax')).toHaveTextContent('324.074')
    expect(t.getAllByText('Chị Lan')).toHaveLength(2)
    // Nhóm hàng theo danh mục lưu trên máy (tải sau đơn).
    await waitFor(() => expect(t.getAllByText('Nhóm 184')).toHaveLength(2))
    expect(t.getByText('Nhóm 185')).toBeInTheDocument()
  })

  it('Loại báo cáo Trả hàng: dòng phiếu hoàn NTH1, doanh thu âm; lọc cột mã hàng', async () => {
    renderPage(<SalesReportPage />)
    await (await table()).findAllByText('S1BT00001')
    fireEvent.change(screen.getByLabelText('Loại báo cáo'), { target: { value: 'return' } })
    const t = await table()
    await waitFor(() => expect(t.getByText('S1.B00001')).toBeInTheDocument())
    expect(t.getByText('NTH1')).toBeInTheDocument()
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('-100.000')
    fireEvent.change(screen.getByLabelText('Loại báo cáo'), { target: { value: 'all' } })
    await waitFor(() => expect(t.getByText('4 dòng hàng')).toBeInTheDocument())
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('250.000')
    fireEvent.change(screen.getByLabelText('Lọc mã hàng'), { target: { value: SKU_B } })
    await waitFor(() => expect(t.getByText('1 dòng hàng')).toBeInTheDocument())
    expect(screen.getByTestId('tong-amount')).toHaveTextContent('50.000')
    expect(t.getByText('4.000')).toBeInTheDocument()
  })
})
