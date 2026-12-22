import { dmyOf, parseDmy } from '@/shared/ui/dateUtils'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { wpRestUrl } from '@/api/wpRest'
import { localBusinessDate } from '@/features/checkout/checkout'
import { resetWpQuyMock } from '@/mocks/handlers/group-b/wpQuy'
import { server } from '@/mocks/node'
import CashFundPage from './CashFundPage'

// Màn "Quản lý quỹ két" trên REST giả tgs-pos/v1/cash-fund (cùng luật kiểm với TGS_POS_Cash_Fund_Service).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpQuyMock())
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
})

function countWrites(method: string, path: string) {
  const write = vi.fn()
  server.events.on('request:start', ({ request }) => {
    if (request.method === method && new URL(request.url).pathname.endsWith(path)) write()
  })
  return write
}

function clickTwice(button: HTMLElement) {
  act(() => {
    fireEvent.click(button)
    fireEvent.click(button)
  })
}

const balance = () => Number(screen.getByTestId('quy-balance').textContent?.replace(/[^\d-]/g, ''))


const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <CashFundPage />
    </QueryClientProvider>,
  )

describe('màn quản lý quỹ két', () => {
  it('hiện số dư, tình trạng, sổ theo ngày, lịch sử quỹ; khoảng mặc định 30 ngày tới hôm nay', async () => {
    page()
    expect(await screen.findByTestId('quy-balance')).toBeTruthy()
    expect(screen.getByText('Quỹ đang ở trạng thái tốt')).toBeTruthy()
    expect(screen.getByText('Chị Hoa giao quỹ đầu tháng')).toBeTruthy()
    expect(screen.getByText('HÔM NAY')).toBeTruthy()
    const today = localBusinessDate()
    expect((screen.getByLabelText('Đến ngày') as HTMLInputElement).value).toBe(dmyOf(today))
    expect(parseDmy((screen.getByLabelText('Từ ngày') as HTMLInputElement).value)! < today).toBe(true)
  })

  it('đổi ngày là tự tải lại; "Hôm nay" chỉ còn ngày hôm nay', async () => {
    page()
    await screen.findByTestId('quy-balance')
    fireEvent.click(screen.getByRole('button', { name: 'Hôm nay' }))
    const today = localBusinessDate()
    await waitFor(() => expect((screen.getByLabelText('Từ ngày') as HTMLInputElement).value).toBe(dmyOf(today)))
    // Bút toán ghi hôm kia giờ nằm ở phần "trước kỳ đang xem".
    expect(await screen.findByText(/Ghi cho ngày trước kỳ đang xem/)).toBeTruthy()
  })

  it('ghi sổ: chặn số lẻ trên máy, lỗi máy chủ hiện nguyên câu, ghi được thì cập nhật sổ', async () => {
    page()
    await screen.findByTestId('quy-balance')
    fireEvent.click(screen.getByRole('button', { name: /Ghi sổ quỹ/ }))
    const dlg = await screen.findByRole('dialog')
    fireEvent.change(within(dlg).getByLabelText('Số tiền'), { target: { value: '1500' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Ghi vào sổ' }))
    expect((await within(dlg).findByRole('alert')).textContent).toBe('Tiền mặt phải chia hết cho 1.000. Số 1.500 có lẻ — kiểm tra lại.')

    // Ngày tương lai: máy chủ từ chối (câu của TGS_POS_Cash_Fund_Service::add_entry).
    fireEvent.change(within(dlg).getByLabelText('Số tiền'), { target: { value: '200000' } })
    fireEvent.change(within(dlg).getByLabelText('Ngày ghi sổ'), { target: { value: '01/01/2099' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Ghi vào sổ' }))
    expect((await within(dlg).findByRole('alert')).textContent).toBe('Không ghi sổ cho ngày ở tương lai.')

    expect(within(dlg).getByLabelText('Số tiền')).toHaveValue('200.000')
    const before = balance()
    const writes = countWrites('POST', '/cash-fund/entries')
    fireEvent.change(within(dlg).getByLabelText('Ngày ghi sổ'), { target: { value: dmyOf(localBusinessDate()) } })
    fireEvent.click(within(dlg).getByRole('radio', { name: /Thu khác/ }))
    fireEvent.click(within(dlg).getByRole('button', { name: '+100k' }))
    expect((within(dlg).getByLabelText('Số tiền') as HTMLInputElement).value).toBe('300.000')
    fireEvent.change(within(dlg).getByLabelText('Diễn giải'), { target: { value: 'Tiền lẻ thối khách' } })
    clickTwice(within(dlg).getByRole('button', { name: 'Ghi vào sổ' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(await screen.findByText('Tiền lẻ thối khách')).toBeTruthy()
    expect(screen.getByText('+300.000đ')).toBeTruthy()
    expect(writes).toHaveBeenCalledTimes(1)
    expect(balance()).toBe(before + 300_000)
  })

  it('xoá khoản ghi tay sau khi xác nhận', async () => {
    page()
    await screen.findByText('Mua túi nilon')
    fireEvent.click(screen.getByRole('button', { name: 'Xoá khoản QUY20261101-0002' }))
    const before = balance()
    const writes = countWrites('DELETE', '/cash-fund/entries/2')
    server.use(http.delete(wpRestUrl('/cash-fund/entries/2'), () =>
      HttpResponse.json({ code: 'delete_failed', message: 'Bút toán chưa xóa được.' }, { status: 422 }),
    { once: true }))
    const submit = await screen.findByRole('button', { name: 'Xoá' })
    clickTwice(submit)
    await waitFor(() => expect(submit).toBeEnabled())
    expect(screen.getByRole('alertdialog')).toBeInTheDocument()
    expect(balance()).toBe(before)
    expect(writes).toHaveBeenCalledTimes(1)

    clickTwice(submit)
    await waitFor(() => expect(screen.queryByText('Mua túi nilon')).toBeNull())
    expect(writes).toHaveBeenCalledTimes(2)
    expect(balance()).toBe(before + 150_000)
  })

  it('cài đặt: ngày mở sổ ở tương lai bị máy chủ từ chối', async () => {
    page()
    await screen.findByTestId('quy-balance')
    fireEvent.click(screen.getByRole('button', { name: /Cài đặt/ }))
    const dlg = await screen.findByRole('dialog')
    const openDate = within(dlg).getByLabelText('Ngày mở sổ') as HTMLInputElement
    const previousDate = openDate.value
    const before = balance()
    fireEvent.change(openDate, { target: { value: '01/01/2099' } })
    fireEvent.click(within(dlg).getByRole('button', { name: 'Lưu' }))
    expect((await within(dlg).findByRole('alert')).textContent).toBe('Ngày mở sổ không được ở tương lai.')
    expect(openDate).toHaveValue('01/01/2099')
    const writes = countWrites('POST', '/cash-fund/settings')
    fireEvent.change(openDate, { target: { value: previousDate } })
    fireEvent.change(within(dlg).getByLabelText('Nhắc khi giữ quá'), { target: { value: '9500000' } })
    clickTwice(within(dlg).getByRole('button', { name: 'Lưu' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(writes).toHaveBeenCalledTimes(1)
    expect(balance()).toBe(before)
    fireEvent.click(screen.getByRole('button', { name: /Cài đặt/ }))
    expect(await screen.findByLabelText('Nhắc khi giữ quá')).toHaveValue('9.500.000')
  })

  it('sổ quỹ đang tắt: khoá màn như trang cũ', async () => {
    server.use(
      http.get(wpRestUrl('/cash-fund'), () =>
        HttpResponse.json({ code: 'cash_fund_disabled', message: 'Tính năng quản lý quỹ đang tạm tắt ở phiên bản này.', data: { status: 403 } }, { status: 403 }),
      ),
    )
    page()
    expect(await screen.findByText('Tính năng quản lý quỹ đang tạm tắt')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Sang Chuyển quỹ' })).toBeTruthy()
  })
})
