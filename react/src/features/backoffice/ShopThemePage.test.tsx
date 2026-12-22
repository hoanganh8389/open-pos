import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { delay, http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { wpRestUrl } from '@/api/wpRest'
import { resetWpBackoffice } from '@/mocks/handlers/group-b/wpBackoffice'
import { server } from '@/mocks/node'
import ShopThemePage from './ShopThemePage'

// Màn Giao diện bán hàng: hộp xác nhận đổi giao diện khoá gửi đồng bộ (POS-24 / PH-5).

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

describe('màn Giao diện bán hàng', () => {
  it('bấm "Đổi và tải lại" hai lần liền → một yêu cầu; lỗi thì báo và đóng hộp, focus về nút đã chọn', async () => {
    let posts = 0
    server.use(
      http.post(wpRestUrl('/shop-theme'), async () => {
        posts++
        await delay(30)
        return HttpResponse.json({ code: 'rest_forbidden', message: 'Không có quyền đổi giao diện.', data: { status: 403 } }, { status: 403 })
      }),
    )
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <ShopThemePage />
      </QueryClientProvider>,
    )
    const [pick] = await screen.findAllByRole('button', { pressed: false })
    if (!pick) throw new Error('thiếu giao diện để chọn')
    pick.focus()
    fireEvent.click(pick)
    const dialog = await screen.findByRole('alertdialog')
    const ok = within(dialog).getByRole('button', { name: /Đổi và tải lại/ })
    act(() => {
      fireEvent.click(ok)
      fireEvent.click(ok)
    })
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Không có quyền đổi giao diện.'))
    expect(posts).toBe(1)
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument())
    await waitFor(() => expect(pick).toHaveFocus())
  })
})
