import { dmyOf } from '@/shared/ui/dateUtils'
import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import DailySalesPage from './DailySalesPage'
import { GROUP_B, SKU_A, SKU_B, line, order, renderPage, ret, seed, trimCatalog } from './testFixtures'

// Doanh số theo ngày: lọc khoảng Từ – Đến (mặc định đầu tháng → hôm nay) + nút nhanh, mỗi ngày một dòng, tỉ trọng, danh mục ở cột trái.

const today = localBusinessDate()
const firstDay = `${today.slice(0, 8)}01`
const dayOfMonth = Number(today.slice(8))
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  trimCatalog()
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
  it('mặc định đầu tháng này → hôm nay: mỗi ngày một dòng; tổng số lượng, doanh thu, tỉ trọng 100%; chọn nhóm ở cột trái', async () => {
    renderPage(<DailySalesPage />)
    expect(screen.getByLabelText('Từ ngày')).toHaveValue(dmyOf(firstDay))
    expect(screen.getByLabelText('Đến ngày')).toHaveValue(dmyOf(today))
    expect(screen.getByRole('button', { name: 'Tháng này' })).toHaveAttribute('aria-pressed', 'true')
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText(`${dayOfMonth} ngày`)).toBeInTheDocument())
    // 3 − 1 (trả) + 1 = 3; 300.000 − 100.000 + 100.000.
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('3')
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('300.000')
    expect(screen.getByTestId('tong-ratio')).toHaveTextContent('100,00%')
    if (dayOfMonth > 1) expect(t.getByText('66,67%')).toBeInTheDocument()
    // Không còn ô Tháng / Năm.
    expect(screen.queryByLabelText('Chọn tháng')).toBeNull()
    expect(screen.queryByLabelText('Chọn năm')).toBeNull()
    // Bố cục: danh mục ở cột trái, bảng ở cột phải (cùng một khung chia cột).
    const split = screen.getByTestId('report-split')
    const side = within(split).getByRole('complementary', { name: 'Danh mục' })
    expect(split.firstElementChild).toBe(side)
    expect(side.nextElementSibling).toContainElement(screen.getByRole('table'))
    fireEvent.click(await within(side).findByRole('checkbox', { name: GROUP_B }))
    await waitFor(() => expect(screen.getByTestId('tong-revenue')).toHaveTextContent('100.000'))
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('1')
  })

  it('nút nhanh: Hôm nay = 1 dòng; Tháng trước = trọn tháng trước, chưa bán thì 0; 7 ngày = 7 dòng (ghép qua tháng nếu cần)', async () => {
    const [y, m] = today.split('-').map(Number) as [number, number]
    const prev = m === 1 ? { month: 12, year: y - 1 } : { month: m - 1, year: y }
    const days = new Date(prev.year, prev.month, 0).getDate()
    renderPage(<DailySalesPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText(`${dayOfMonth} ngày`)).toBeInTheDocument())
    fireEvent.click(screen.getByRole('button', { name: 'Hôm nay' }))
    await waitFor(() => expect(within(screen.getByRole('table')).getByText('1 ngày')).toBeInTheDocument())
    expect(screen.getByLabelText('Từ ngày')).toHaveValue(dmyOf(today))
    // Hôm nay: bán 3 trả 1 → 200.000. Ngày 1 của tháng thì đơn o2 (đầu tháng) cũng là hôm nay → 300.000.
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent(dayOfMonth > 1 ? '200.000' : '300.000')
    fireEvent.click(screen.getByRole('button', { name: 'Tháng trước' }))
    await waitFor(() => expect(within(screen.getByRole('table')).getByText(`${days} ngày`)).toBeInTheDocument())
    expect(screen.getByLabelText('Từ ngày')).toHaveValue(dmyOf(`${prev.year}-${String(prev.month).padStart(2, '0')}-01`))
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('0')
    expect(screen.getByTestId('tong-ratio')).toHaveTextContent('0%')
    fireEvent.click(screen.getByRole('button', { name: '7 ngày' }))
    await waitFor(() => expect(within(screen.getByRole('table')).getByText('7 ngày')).toBeInTheDocument())
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent(dayOfMonth >= 7 ? '200.000' : '300.000')
  })

  it('khoảng ngày quá 92 ngày: báo ở thanh lọc, không hiện bảng', async () => {
    renderPage(<DailySalesPage />)
    await within(await screen.findByRole('table')).findByText(`${dayOfMonth} ngày`)
    fireEvent.change(screen.getByLabelText('Từ ngày'), { target: { value: '01/01/2020' } })
    expect(await screen.findByRole('alert')).toHaveTextContent('Khoảng ngày tối đa 92 ngày')
    expect(screen.queryByRole('table')).toBeNull()
  })
})
