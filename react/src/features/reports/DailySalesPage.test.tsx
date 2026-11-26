import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import DailySalesPage from './DailySalesPage'
import { GROUP_B, SKU_A, SKU_B, line, order, renderPage, ret, seed } from './testFixtures'

// Doanh số theo ngày: mỗi ngày của tháng một dòng (tháng này tới hôm nay), tỉ trọng, lọc nhóm hàng, đổi tháng.

const today = localBusinessDate()
const firstDay = `${today.slice(0, 8)}01`
const dayOfMonth = Number(today.slice(8))
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  seed(
    [
      order('o1', { code: 'S1BT00001', date: today, lines: [line('l1', { sku: SKU_A, qty: 3, price: 100000 })] }),
      order('o2', { code: 'S1BT00002', date: firstDay, lines: [line('l2', { sku: SKU_B, qty: 1, price: 100000 })] }),
    ],
    [ret('r1', { code: 'S1.B00001', date: today, orderId: 'o1', orderCode: 'S1BT00001', lines: [{ lineId: 'l1', sku: SKU_A, qty: 1, refund: 100000 }] })],
  )
})
afterEach(() => server.resetHandlers())

describe('DailySalesPage', () => {
  it('tháng này: mỗi ngày tới hôm nay một dòng; tổng số lượng, doanh thu, tỉ trọng 100%', async () => {
    renderPage(<DailySalesPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText(`${dayOfMonth} ngày`)).toBeInTheDocument())
    // 3 − 1 (trả) + 1 = 3; 300.000 − 100.000 + 100.000.
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('3')
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('300.000')
    expect(screen.getByTestId('tong-ratio')).toHaveTextContent('100,00%')
    if (dayOfMonth > 1) expect(t.getByText('66,67%')).toBeInTheDocument()
    fireEvent.click(await screen.findByRole('checkbox', { name: GROUP_B }))
    await waitFor(() => expect(screen.getByTestId('tong-revenue')).toHaveTextContent('100.000'))
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('1')
  })

  it('tháng trước: đủ số ngày của tháng, chưa bán thì 0', async () => {
    const [y, m] = today.split('-').map(Number) as [number, number]
    const prev = m === 1 ? { month: 12, year: y - 1 } : { month: m - 1, year: y }
    const days = new Date(prev.year, prev.month, 0).getDate()
    renderPage(<DailySalesPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText(`${dayOfMonth} ngày`)).toBeInTheDocument())
    fireEvent.change(screen.getByLabelText('Chọn năm'), { target: { value: String(prev.year) } })
    fireEvent.change(screen.getByLabelText('Chọn tháng'), { target: { value: String(prev.month) } })
    await waitFor(() => expect(within(screen.getByRole('table')).getByText(`${days} ngày`)).toBeInTheDocument())
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('0')
    expect(screen.getByTestId('tong-ratio')).toHaveTextContent('0%')
  })
})
