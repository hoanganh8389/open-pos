import 'fake-indexeddb/auto'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { exchangeTicket } from '@/api/auth'
import { resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import CustomerLookupPage from './CustomerLookupPage'

// Tra cứu toàn quốc: khoá tra cứu đồng bộ, lỗi máy chủ hiện đúng câu + Thử lại (trước đây đổi thành câu chung như "không thấy khách").

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  await exchangeTicket('test-ticket')
})
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
})

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <CustomerLookupPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )

describe('tra cứu lịch sử toàn quốc', () => {
  it('Enter + bấm Tra cứu cùng lúc → một yêu cầu; đang tra hiện khung tải', async () => {
    let calls = 0
    server.events.on('request:start', ({ request }) => {
      if (new URL(request.url).pathname.endsWith('/pos/customers')) calls++
    })
    page()
    fireEvent.change(screen.getByLabelText('SĐT hoặc tên khách'), { target: { value: '0900' } })
    const button = screen.getByRole('button', { name: /Tra cứu/ })
    act(() => {
      fireEvent.submit(button.closest('form')!)
      fireEvent.click(button)
    })
    expect(screen.getByRole('status')).toHaveTextContent('Đang tra cứu…')
    await waitFor(() => expect(screen.queryByText('Đang tra cứu…')).toBeNull())
    expect(calls).toBe(1)
  })
})
