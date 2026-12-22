import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { createdAdjDrafts, resetWpKhoTonXuatMock } from '@/mocks/handlers/group-b/wpKhoTonXuat'
import { server } from '@/mocks/node'
import { DIRTY_CLOSE_TITLE } from '@/shared/overlay/useDirtyGuard'
import AdjustmentExportPage from './AdjustmentExportPage'

// POS-24: hộp "Tạo phiếu xuất điều chỉnh" — Esc trong ô tìm, đóng khi đang soạn, nút Huỷ, trả focus.

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpKhoTonXuatMock())
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
})

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <AdjustmentExportPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )

async function openCreate() {
  page()
  await screen.findByText(/AB12C$/)
  const opener = screen.getByRole('button', { name: /Tạo phiếu mới/ })
  opener.focus()
  fireEvent.click(opener)
  return { opener, dlg: await screen.findByRole('dialog') }
}

describe('hộp tạo phiếu xuất điều chỉnh', () => {
  it('chưa soạn: nút Huỷ đóng ngay, không hỏi, focus về nút mở', async () => {
    const { opener, dlg } = await openCreate()
    fireEvent.click(within(dlg).getByRole('button', { name: 'Huỷ' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(screen.queryByRole('alertdialog')).toBeNull()
    await waitFor(() => expect(document.activeElement).toBe(opener))
  })

  it('Esc trong ô tìm đang có chữ chỉ xoá chữ; có dòng hàng rồi Esc thì hỏi lại; "Bỏ thay đổi" đóng, không tạo phiếu', async () => {
    const { dlg } = await openCreate()
    const search = within(dlg).getByLabelText('Ô tìm sản phẩm')
    fireEvent.change(search, { target: { value: 'túi' } })
    fireEvent.click(await within(dlg).findByRole('option', { name: /Túi nilon lớn/ }))
    fireEvent.change(search, { target: { value: 'sữa' } })
    search.focus()
    fireEvent.keyDown(search, { key: 'Escape' })
    expect(search).toHaveValue('')
    expect(screen.getByRole('dialog')).toBeInTheDocument()
    expect(screen.queryByRole('alertdialog')).toBeNull()

    fireEvent.keyDown(search, { key: 'Escape' })
    const ask = await screen.findByRole('alertdialog', { name: DIRTY_CLOSE_TITLE })
    fireEvent.click(within(ask).getByRole('button', { name: 'Tiếp tục sửa' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(within(dlg).getByLabelText('Số lượng VT-TUI01')).toBeInTheDocument()

    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Bỏ thay đổi' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(createdAdjDrafts).toHaveLength(0)
  })
})
