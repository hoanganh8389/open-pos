import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import CategorySalesPage from './CategorySalesPage'
import { GROUP_A, GROUP_B, GROUP_PARENT, SKU_A, SKU_B, line, order, renderPage, ret, seed } from './testFixtures'

// Bán hàng theo danh mục: gom theo mã hàng (trả trừ số lượng, doanh thu âm), lọc nhóm hàng, kiểu hiển thị.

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
      order('o1', { code: 'S1BT00001', date: today, lines: [line('l1', { sku: SKU_A, qty: 2, price: 100000 }), line('l2', { sku: SKU_B, qty: 1, price: 50000 })] }),
      order('o2', { code: 'S1BT00002', date: today, lines: [line('l3', { sku: SKU_A, qty: 1, price: 100000 })] }),
    ],
    [ret('r1', { code: 'S1.B00001', date: today, orderId: 'o1', orderCode: 'S1BT00001', lines: [{ lineId: 'l1', sku: SKU_A, qty: 1, refund: 100000 }] })],
  )
})
afterEach(() => server.resetHandlers())

describe('CategorySalesPage', () => {
  it('gom theo mã hàng, trừ hàng trả; chọn nhóm hàng; kiểu hiển thị số lượng', async () => {
    renderPage(<CategorySalesPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('2 mặt hàng')).toBeInTheDocument())
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('3')
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('250.000')
    // Cột Nhóm = đường cây nhóm hàng.
    expect(t.getByText(GROUP_A)).toBeInTheDocument()
    // Chọn nhóm con (Nhóm 185) — máy chủ lọc.
    fireEvent.click(await screen.findByRole('checkbox', { name: GROUP_B }))
    await waitFor(() => expect(t.getByText('1 mặt hàng')).toBeInTheDocument())
    expect(t.getByText(SKU_B)).toBeInTheDocument()
    expect(screen.getByText('1 nhóm đã chọn (gồm cả nhóm con: 1)')).toBeInTheDocument()
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('50.000')
    fireEvent.change(screen.getByLabelText('Kiểu hiển thị'), { target: { value: 'qty' } })
    await waitFor(() => expect(screen.queryByTestId('tong-revenue')).toBeNull())
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('1')
  })

  it('bố cục: danh mục ở cột trái (luôn hiện, không nút mở), bảng ở cột phải', async () => {
    renderPage(<CategorySalesPage />)
    const t = await screen.findByRole('table')
    await within(t).findByText('2 mặt hàng')
    const split = screen.getByTestId('report-split')
    const side = within(split).getByRole('complementary', { name: 'Danh mục' })
    expect(split.firstElementChild).toBe(side)
    expect(side.nextElementSibling).toContainElement(t)
    expect(within(side).getByRole('list', { name: 'Cây danh mục' })).toBeVisible()
    expect(within(side).getByRole('button', { name: 'Chọn tất cả' })).toBeInTheDocument()
    expect(within(side).getByLabelText('Tìm danh mục')).toBeInTheDocument()
  })

  it('chọn nhóm cha lấy cả nhóm con', async () => {
    renderPage(<CategorySalesPage />)
    const t = within(await screen.findByRole('table'))
    await waitFor(() => expect(t.getByText('2 mặt hàng')).toBeInTheDocument())
    fireEvent.click(await screen.findByRole('checkbox', { name: GROUP_B }))
    await waitFor(() => expect(t.getByText('1 mặt hàng')).toBeInTheDocument())
    fireEvent.click(screen.getByRole('checkbox', { name: GROUP_B }))
    fireEvent.click(screen.getByRole('checkbox', { name: GROUP_PARENT }))
    await waitFor(() => expect(screen.getByRole('checkbox', { name: GROUP_A })).toBeDisabled())
    expect(screen.getByRole('checkbox', { name: GROUP_A })).toBeChecked()
    await waitFor(() => expect(t.getByText('2 mặt hàng')).toBeInTheDocument())
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('250.000')
  }, 15_000) // nhiều vòng gọi máy chủ giả: chạy cả bộ test máy bận có lúc quá 5 giây mặc định

  it('khoảng ngày quá 92 ngày: báo ở thanh lọc, không hiện bảng', async () => {
    renderPage(<CategorySalesPage />)
    await within(await screen.findByRole('table')).findByText('2 mặt hàng')
    fireEvent.change(screen.getByLabelText('Từ ngày'), { target: { value: '2020-01-01' } })
    expect(await screen.findByRole('alert')).toHaveTextContent('Khoảng ngày tối đa 92 ngày')
    expect(screen.queryByRole('table')).toBeNull()
  })
})
