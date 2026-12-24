import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, describe, expect, it } from 'vitest'
import { wpRestUrl } from '@/api/wpRest'
import { server } from '@/mocks/node'
import PaymentTransactionsPage from './PaymentTransactionsPage'

// Màn "Quản lý giao dịch thanh toán" (tab ghim) trên REST giả tgs-pos/v1/payments/transactions (57 giao dịch / khoảng ngày).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
afterEach(() => server.resetHandlers())

// Đếm dòng / liên kết bằng truy vấn DOM trong bảng thay vì getAllByRole trên cả trang: ByRole tính lại vai trò + khả kiến của
// ~700 ô mỗi lần gọi (và mỗi vòng waitFor), cả bộ test chạy song song có lúc chạm mốc 5 giây. Ý kiểm giữ nguyên.
const tableRows = () => screen.getByRole('table').querySelectorAll('tr')

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <PaymentTransactionsPage />
    </QueryClientProvider>,
  )

describe('màn giao dịch thanh toán', () => {
  it('mở là tải hôm nay, 50 dòng / trang, có phân trang + chân bảng cộng tiền', async () => {
    page()
    expect(await screen.findByText(/Trang 1 \/ 2/)).toBeTruthy()
    expect(screen.getByText('57')).toBeTruthy()
    // tiêu đề + 50 dòng + chân bảng
    expect(tableRows()).toHaveLength(52)
    expect(screen.getByText('Tổng trang này')).toBeTruthy()
    const detail = [...screen.getByRole('table').querySelectorAll('a')].filter((a) => /Chi tiết/.test(a.textContent ?? ''))
    expect(detail).toHaveLength(50)
    expect(detail[0]!.getAttribute('href')).toMatch(/^https:\/\/map\.vietinbank\.vn\//)
    // Mã lỗi khác 00 hiện chính mã
    expect(screen.getAllByText('68').length).toBeGreaterThan(0)

    fireEvent.click(within(screen.getByRole('navigation', { name: 'Phân trang' })).getByRole('button', { name: '2' }))
    expect(await screen.findByText(/Trang 2 \/ 2/)).toBeTruthy()
    await waitFor(() => expect(tableRows()).toHaveLength(9))
  })

  it('đổi số dòng / trang → về trang đầu', async () => {
    page()
    await screen.findByText(/Trang 1 \/ 2/)
    fireEvent.change(screen.getByLabelText('Số dòng / trang'), { target: { value: '10' } })
    expect(await screen.findByText(/Trang 1 \/ 6/)).toBeTruthy()
  })

  it('website báo lỗi (chưa cấu hình VietinBank) → hiện câu báo', async () => {
    server.use(http.get(wpRestUrl('/payments/transactions'), () => HttpResponse.json({ code: 'vtb_not_configured', message: 'Chưa cấu hình VietinBank.', data: { status: 503 } }, { status: 503 })))
    page()
    expect((await screen.findAllByText('Chưa cấu hình VietinBank.')).length).toBeGreaterThan(0)
  })
})
