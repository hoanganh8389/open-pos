import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import CategorySalesPage from './CategorySalesPage'
import { SKU_A, SKU_B, line, order, renderPage, ret, seed } from './testFixtures'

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
    // Danh mục (mã nhóm) từ danh mục hàng lưu trên máy.
    fireEvent.click(await screen.findByRole('button', { name: 'Nhóm 185' }))
    await waitFor(() => expect(t.getByText('1 mặt hàng')).toBeInTheDocument())
    expect(t.getByText(SKU_B)).toBeInTheDocument()
    expect(screen.getByText('1 mục đã chọn')).toBeInTheDocument()
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('50.000')
    fireEvent.change(screen.getByLabelText('Kiểu hiển thị'), { target: { value: 'qty' } })
    await waitFor(() => expect(screen.queryByTestId('tong-revenue')).toBeNull())
    expect(screen.getByTestId('tong-qty')).toHaveTextContent('1')
  })
})
