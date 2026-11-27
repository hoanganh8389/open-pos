import 'fake-indexeddb/auto'
import { fireEvent, screen, waitFor, within } from '@testing-library/react'
import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { apiUrl } from '@/api/client'
import { localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import SalesReportPage from './SalesReportPage'
import { GROUP_A, GROUP_B, SKU_A, SKU_B, line, order, renderPage, ret, seed } from './testFixtures'

// Báo cáo bán hàng: dòng hàng do máy chủ gom (pos.report.sales-lines — MSW), lọc Loại báo cáo, lọc cột trên trang, chân bảng lấy
// meta.sums của cả khoảng lọc, cột Nhân viên / Mã NV / Số lô / Hạn dùng, cột Giá vốn chỉ khi máy chủ trả, khoảng ngày tối đa 92 ngày.

const today = localBusinessDate()
const yymm = `${today.slice(2, 4)}${today.slice(5, 7)}`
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
  it('Bán hàng: một dòng một mặt hàng của đơn trong ngày, chân bảng cộng thành tiền / thuế / trước thuế; nhóm theo cây, nhân viên, lô', async () => {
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
    expect(t.getAllByText(GROUP_A)).toHaveLength(2)
    expect(t.getByText(GROUP_B)).toBeInTheDocument()
    expect(t.getAllByText('Thu ngân (giả)')).toHaveLength(3)
    expect(t.getAllByText(`L${yymm}`)).toHaveLength(3)
    // Thu ngân (chỉ pos:sell): máy chủ không trả giá vốn → không có cột.
    expect(screen.queryByRole('columnheader', { name: 'Giá vốn' })).toBeNull()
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
    await waitFor(() => expect(t.getByText('1 dòng hàng khớp lọc cột (trang này)')).toBeInTheDocument())
    expect(screen.getByTestId('tong-amount')).toHaveTextContent('50.000')
    expect(t.getByText('4.000')).toBeInTheDocument()
  })

  // [2026-11-28 09:10 PM Võ Hoàng] Hoàng chốt 28/11: POS không hiện giá vốn với ai — máy chủ trả giá vốn (quản trị) màn vẫn không hiện (đóng góp)
  it('quản trị (pos:report, máy chủ có trả giá vốn): màn vẫn KHÔNG có cột Giá vốn', async () => {
    db.reportCanCost = true
    renderPage(<SalesReportPage />)
    const t = await table()
    await waitFor(() => expect(t.getByText('3 dòng hàng')).toBeInTheDocument())
    expect(screen.queryByRole('columnheader', { name: 'Giá vốn' })).toBeNull()
    expect(screen.queryByTestId('tong-cost')).toBeNull()
  })

  it('chân bảng lấy meta.sums của máy chủ (cả khoảng lọc), không cộng trang; có phân trang', async () => {
    const row = { key: 'k1', orderId: 'o1', sku: SKU_A, name: 'Hàng A', groupCode: '', groupName: '', group: 'Chưa phân nhóm', businessDate: today, createdAt: `${today}T02:00:00.000Z`, doc: 'S1BT09999', reason: 'XBA', isReturn: false, returnText: '', baseQty: 1, baseUnit: 'Lon', basePrice: 1000, unitPrice: 1000, discount: 0, amount: 1000, revenue: 1000, tax: 0, beforeTax: 1000, customerName: 'Khách lẻ', phone: '', saleUnit: 'Lon', saleQty: 1, payment: 'Tiền mặt', channel: '', note: '', cashier: '', cashierId: 'u1', lots: [] }
    const pages: string[] = []
    server.use(
      http.get(apiUrl('/pos/reports/sales-lines'), ({ request }) => {
        const p = new URL(request.url).searchParams
        pages.push(p.get('page') ?? '')
        return HttpResponse.json({ ok: true, data: [{ ...row, key: `k${p.get('page')}` }], meta: { page: Number(p.get('page')), pageSize: 500, total: 6200, sums: { qty: 6200, amount: 123_456_000, revenue: 120_000_000, tax: 1, beforeTax: 2 } } })
      }),
    )
    renderPage(<SalesReportPage />)
    const t = await table()
    await waitFor(() => expect(t.getByText('6.200 dòng hàng')).toBeInTheDocument())
    expect(screen.getByTestId('tong-amount')).toHaveTextContent('123.456.000')
    expect(screen.getByTestId('tong-revenue')).toHaveTextContent('120.000.000')
    expect(screen.getByRole('navigation', { name: 'Phân trang' })).toHaveTextContent('Trang 1 / 13')
    fireEvent.click(screen.getByRole('button', { name: 'Trang sau' }))
    await waitFor(() => expect(screen.getByRole('navigation', { name: 'Phân trang' })).toHaveTextContent('Trang 2 / 13'))
    // STT nối tiếp qua trang.
    await waitFor(() => expect(t.getByText('501')).toBeInTheDocument())
    expect(pages).toContain('2')
  })

  it('khoảng ngày quá 92 ngày: báo ở thanh lọc, không gọi máy chủ', async () => {
    renderPage(<SalesReportPage />)
    await (await table()).findAllByText('S1BT00001')
    fireEvent.change(screen.getByLabelText('Từ ngày'), { target: { value: '2020-01-01' } })
    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent('Khoảng ngày tối đa 92 ngày')
    expect(screen.queryByRole('table')).toBeNull()
  })
})
