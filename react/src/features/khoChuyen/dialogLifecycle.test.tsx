import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { resetKhoChuyenFake } from '@/mocks/handlers/group-b/wpKhoChuyen'
import { resetWpDeNghiFake } from '@/mocks/handlers/group-b/wpDeNghi'
import { server } from '@/mocks/node'
import { DIRTY_CLOSE_TITLE } from '@/shared/overlay/useDirtyGuard'
import { TransferRequestFormDialog } from './TransferRequestFormPage'

// POS-24: hộp tạo đề nghị điều chuyển — đóng bằng X khi chưa soạn / đang soạn.

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetKhoChuyenFake()
  resetWpDeNghiFake()
})
afterEach(() => server.resetHandlers())

const open = (onClose: () => void) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <TransferRequestFormDialog onClose={onClose} />
      </MemoryRouter>
    </QueryClientProvider>,
  )

describe('hộp đề nghị điều chuyển', () => {
  it('chưa soạn: X đóng ngay', async () => {
    const onClose = vi.fn()
    open(onClose)
    const dlg = await screen.findByRole('dialog')
    await within(dlg).findByLabelText('Ghi chú phiếu')
    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    expect(onClose).toHaveBeenCalledTimes(1)
    expect(screen.queryByRole('alertdialog')).toBeNull()
  })

  it('đã gõ ghi chú: X hỏi lại; Esc trong ô nhập không đóng hộp; "Bỏ thay đổi" mới đóng', async () => {
    const onClose = vi.fn()
    open(onClose)
    const dlg = await screen.findByRole('dialog')
    const note = await within(dlg).findByLabelText('Ghi chú phiếu')
    fireEvent.change(note, { target: { value: 'Chuyển gấp' } })
    note.focus()
    fireEvent.keyDown(note, { key: 'Escape' })
    expect(screen.queryByRole('alertdialog')).toBeNull()
    expect(onClose).not.toHaveBeenCalled()

    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    const ask = await screen.findByRole('alertdialog', { name: DIRTY_CLOSE_TITLE })
    expect(onClose).not.toHaveBeenCalled()
    fireEvent.click(within(ask).getByRole('button', { name: 'Bỏ thay đổi' }))
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1))
  })
})
