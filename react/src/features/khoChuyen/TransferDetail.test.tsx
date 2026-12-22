import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { resetKhoChuyenFake } from '@/mocks/handlers/group-b/wpKhoChuyen'
import { server } from '@/mocks/node'
import ChuyenKhoPage from './ChuyenKhoPage'

// Chi tiết phiếu chuyển kho: "Lưu ghi chú" khoá gửi đồng bộ (POS-24 / PH-5).

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), warning: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetKhoChuyenFake())
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
  vi.clearAllMocks()
})

describe('chi tiết phiếu chuyển kho', () => {
  it('bấm "Lưu ghi chú" hai lần liền → một yêu cầu, nút khoá trong lúc gửi', async () => {
    let posts = 0
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/notes')) posts++
    })
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter>
          <ChuyenKhoPage />
        </MemoryRouter>
      </QueryClientProvider>,
    )
    fireEvent.click(await screen.findByText('CK2611-0001'))
    fireEvent.change(await screen.findByLabelText('Ghi chú dòng 1'), { target: { value: 'Thiếu 1 hộp' } })
    const save = screen.getByRole('button', { name: 'Lưu ghi chú' })
    act(() => {
      fireEvent.click(save)
      fireEvent.click(save)
    })
    expect(save).toBeDisabled()
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu ghi chú.'))
    expect(posts).toBe(1)
  })
})
