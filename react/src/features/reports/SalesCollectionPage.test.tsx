import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import SalesCollectionPage from './SalesCollectionPage'
import { SKU_A, line, order, renderPage, seed } from './testFixtures'

// Báo cáo thu tiền bán hàng: mỗi hình thức đã thu của đơn một dòng; Ghi (thu sau) không có dòng; tiền mặt TBHTM, khác TTBHK.

const today = localBusinessDate()
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  seed([
    order('o1', { code: 'S1BT00001', date: today, lines: [line('l1', { sku: SKU_A, qty: 2, price: 125000 })], customer: { id: 'kh1', name: 'Chị Lan', phone: '0912345678' } }),
    order('o2', {
      code: 'S1BT00002', date: today, lines: [line('l2', { sku: SKU_A, qty: 1, price: 100000 })],
      payment: { mode: 'split', parts: [{ method: 'cash', amount: 60000 }, { method: 'credit', amount: 40000 }] },
    }),
    order('o3', { code: 'S1BT00003', date: today, lines: [line('l3', { sku: SKU_A, qty: 1, price: 80000 })], payment: { mode: 'qr' } }),
    order('o4', { code: 'S1BT00004', date: today, lines: [line('l4', { sku: SKU_A, qty: 1, price: 70000 })], payment: { mode: 'credit' } }),
  ])
})
afterEach(() => server.resetHandlers())

describe('SalesCollectionPage', () => {
  it('một dòng một lần thu; bán ghi nợ không có dòng; lọc lý do thu', async () => {
    renderPage(<SalesCollectionPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('3 lần thu')).toBeInTheDocument())
    expect(t.queryByText('S1BT00004')).toBeNull()
    expect(screen.getByTestId('tong-paid')).toHaveTextContent('390.000')
    expect(t.getAllByText('TBHTM')).toHaveLength(2)
    expect(t.getByText('TTBHK')).toBeInTheDocument()
    expect(t.getByText('kh1')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText('Lọc lý do thu'), { target: { value: 'TTBHK' } })
    await waitFor(() => expect(t.getByText('1 lần thu khớp lọc cột (trang này)')).toBeInTheDocument())
    expect(t.getAllByText('S1BT00003')).toHaveLength(2)
    expect(screen.getByTestId('tong-saleTotal')).toHaveTextContent('80.000')
  })

  it('Số phiếu thu = số đơn (chưa có mã tham chiếu), Ngân hàng, User tạo PTT; bấm ô hình thức lọc ở máy chủ', async () => {
    renderPage(<SalesCollectionPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('3 lần thu')).toBeInTheDocument())
    // Cột Số phiếu thu tiền và Số phiếu bán hàng cùng là số đơn.
    expect(t.getAllByText('S1BT00001')).toHaveLength(2)
    expect(t.getByText('NH-VTB (giả)')).toBeInTheDocument()
    expect(t.getAllByText('Thu ngân (giả)')).toHaveLength(3)
    fireEvent.click(screen.getByRole('button', { name: /^QR VTB CT/ }))
    await waitFor(() => expect(t.getByText('1 lần thu')).toBeInTheDocument())
    expect(screen.getByTestId('tong-paid')).toHaveTextContent('80.000')
    fireEvent.click(screen.getByRole('button', { name: 'Mọi hình thức' }))
    await waitFor(() => expect(t.getByText('3 lần thu')).toBeInTheDocument())
  })
})
