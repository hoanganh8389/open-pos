import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { wpRestUrl } from '@/api/wpRest'
import { resetWpBackoffice } from '@/mocks/handlers/group-b/wpBackoffice'
import { server } from '@/mocks/node'
import SettingsPage from './SettingsPage'

// Màn Cài đặt: khoá lưu đồng bộ, giữ bản nháp khi lỗi, cảnh báo rời trang khi còn thay đổi (POS-24 / PH-5).

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpBackoffice())
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
  vi.clearAllMocks()
})

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <SettingsPage />
    </QueryClientProvider>,
  )
const leaving = () => {
  const e = new Event('beforeunload', { cancelable: true })
  window.dispatchEvent(e)
  return e.defaultPrevented
}

describe('màn Cài đặt', () => {
  it('chưa sửa: nút Lưu khoá, rời trang không hỏi', async () => {
    page()
    const name = await screen.findByLabelText('Tên cửa hàng')
    expect(name).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Lưu cấu hình/ })).toBeDisabled()
    expect(leaving()).toBe(false)
  })

  it('sửa rồi bấm Lưu hai lần liền → một yêu cầu; lưu xong hết cảnh báo rời trang', async () => {
    let posts = 0
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/settings')) posts++
    })
    page()
    fireEvent.change(await screen.findByLabelText('Số điện thoại cửa hàng'), { target: { value: '0281234567' } })
    expect(leaving()).toBe(true)
    const save = screen.getByRole('button', { name: /Lưu cấu hình/ })
    act(() => {
      fireEvent.click(save)
      fireEvent.click(save)
    })
    expect(save).toBeDisabled()
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đã lưu cấu hình.', expect.anything()))
    expect(posts).toBe(1)
    await waitFor(() => expect(screen.getByLabelText('Số điện thoại cửa hàng')).toHaveValue('0281234567'))
    await waitFor(() => expect(leaving()).toBe(false))
  })

  it('máy chủ từ chối → báo lỗi, giữ bản nháp, lưu lại được', async () => {
    server.use(http.post(wpRestUrl('/settings'), () => HttpResponse.json({ code: 'rest_forbidden', message: 'Bạn không có quyền sửa cấu hình.', data: { status: 403 } }, { status: 403 }), { once: true }))
    page()
    fireEvent.change(await screen.findByLabelText('Giờ mở cửa'), { target: { value: '6h - 22h' } })
    fireEvent.click(screen.getByRole('button', { name: /Lưu cấu hình/ }))
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(expect.stringContaining('Bạn không có quyền sửa cấu hình.')))
    expect(screen.getByLabelText('Giờ mở cửa')).toHaveValue('6h - 22h')
    expect(screen.getByRole('button', { name: /Lưu cấu hình/ })).toBeEnabled()
    expect(leaving()).toBe(true)
  })
})
