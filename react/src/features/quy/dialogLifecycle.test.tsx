import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { resetWpQuyMock } from '@/mocks/handlers/group-b/wpQuy'
import { server } from '@/mocks/node'
import { DIRTY_CLOSE_TITLE } from '@/shared/overlay/useDirtyGuard'
import CashFundPage from './CashFundPage'
import MoneyTransferCreatePage from './MoneyTransferCreatePage'
import MoneyTransferPage from './MoneyTransferPage'

// POS-24: vòng đời hộp form ở màn quỹ — đóng sạch, đóng khi đang soạn (hỏi lại), Esc lồng, trả focus, cảnh báo rời trang.

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpQuyMock())
afterEach(() => server.resetHandlers())

const wrap = (ui: React.ReactNode) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
const escape = () => fireEvent.keyDown(document.activeElement ?? document.body, { key: 'Escape' })

describe('Sổ quỹ — hộp Ghi sổ quỹ / Cài đặt', () => {
  it('mở rồi Esc khi chưa nhập → đóng ngay, focus về nút mở', async () => {
    wrap(<CashFundPage />)
    await screen.findByTestId('quy-balance')
    const opener = screen.getByRole('button', { name: /Ghi sổ quỹ/ })
    opener.focus()
    fireEvent.click(opener)
    await screen.findByRole('dialog', { name: 'Ghi sổ quỹ' })
    escape()
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(screen.queryByRole('alertdialog')).toBeNull()
    await waitFor(() => expect(document.activeElement).toBe(opener))
  })

  it('đã nhập số tiền: Esc / Hủy hỏi lại; "Tiếp tục sửa" giữ số; "Bỏ thay đổi" đóng và mở lại là form trống', async () => {
    wrap(<CashFundPage />)
    await screen.findByTestId('quy-balance')
    fireEvent.click(screen.getByRole('button', { name: /Ghi sổ quỹ/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Ghi sổ quỹ' })
    fireEvent.change(within(dlg).getByLabelText('Số tiền'), { target: { value: '200000' } })
    within(dlg).getByLabelText('Số tiền').focus()
    escape()
    const ask = await screen.findByRole('alertdialog', { name: DIRTY_CLOSE_TITLE })
    fireEvent.click(within(ask).getByRole('button', { name: 'Tiếp tục sửa' }))
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(within(dlg).getByLabelText('Số tiền')).toHaveValue('200.000')

    fireEvent.click(within(dlg).getByRole('button', { name: 'Hủy' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Bỏ thay đổi' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    fireEvent.click(screen.getByRole('button', { name: /Ghi sổ quỹ/ }))
    const again = await screen.findByRole('dialog', { name: 'Ghi sổ quỹ' })
    expect(within(again).getByLabelText('Số tiền')).toHaveValue('')
  })

  it('Cài đặt: đổi số ngày nhắc rồi bấm X → hỏi lại; Esc ở hộp hỏi chỉ đóng hộp hỏi', async () => {
    wrap(<CashFundPage />)
    await screen.findByTestId('quy-balance')
    fireEvent.click(screen.getByRole('button', { name: /Cài đặt/ }))
    const dlg = await screen.findByRole('dialog', { name: 'Cài đặt sổ quỹ' })
    const days = within(dlg).getAllByRole('spinbutton').at(-1) ?? within(dlg).getAllByRole('textbox').at(-1)!
    fireEvent.change(days, { target: { value: '9' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    const ask = await screen.findByRole('alertdialog', { name: DIRTY_CLOSE_TITLE })
    fireEvent.keyDown(ask, { key: 'Escape' })
    await waitFor(() => expect(screen.queryByRole('alertdialog')).toBeNull())
    expect(screen.getByRole('dialog', { name: 'Cài đặt sổ quỹ' })).toBeInTheDocument()
  })
})

describe('Phiếu chuyển tiền — hộp tạo phiếu', () => {
  it('form chưa sửa → Esc đóng ngay; sửa số tiền → Esc hỏi lại, "Bỏ thay đổi" đóng', async () => {
    wrap(<MoneyTransferPage />)
    await screen.findByText('26002BT7A1F2')
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu mới/ }))
    let dlg = await screen.findByRole('dialog')
    await within(dlg).findByLabelText('Chi nhánh gửi *')
    escape()
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(screen.queryByRole('alertdialog')).toBeNull()

    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu mới/ }))
    dlg = await screen.findByRole('dialog')
    fireEvent.change(await within(dlg).findByLabelText('Số tiền (VND) *'), { target: { value: '2500000' } })
    escape()
    fireEvent.click(await screen.findByRole('button', { name: 'Bỏ thay đổi' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })
})

describe('Tạo phiếu chuyển tiền dạng trang', () => {
  it('còn thay đổi chưa lưu → trình duyệt hỏi trước khi rời trang', async () => {
    wrap(<MoneyTransferCreatePage />)
    const unload = () => {
      const e = new Event('beforeunload', { cancelable: true })
      window.dispatchEvent(e)
      return e.defaultPrevented
    }
    const amount = await screen.findByLabelText('Số tiền (VND) *')
    expect(unload()).toBe(false)
    act(() => {
      fireEvent.change(amount, { target: { value: '100000' } })
    })
    await waitFor(() => expect(unload()).toBe(true))
  })
})
