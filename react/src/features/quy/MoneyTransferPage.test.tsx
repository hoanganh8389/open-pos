import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { http, HttpResponse } from 'msw'
import { useCashFund } from '@/api/hooks/wpQuy'
import { wpRestUrl } from '@/api/wpRest'
import { resetWpQuyMock } from '@/mocks/handlers/group-b/wpQuy'
import { server } from '@/mocks/node'
import MoneyTransferPage from './MoneyTransferPage'

// Màn "Phiếu chuyển tiền" trên REST giả tgs-pos/v1/cash-transfers (cùng luật kiểm với TGS_POS_Cash_Transfer_Service).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpQuyMock())
afterEach(() => {
  server.resetHandlers()
  server.events.removeAllListeners()
})

function FundObserver() {
  useCashFund({ from: '', to: '' })
  return null
}

const page = (observeFund = false) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MoneyTransferPage />
      {observeFund && <FundObserver />}
    </QueryClientProvider>,
  )

describe('màn phiếu chuyển tiền', () => {
  it('danh sách: trạng thái, nút Sửa chỉ ở phiếu còn sửa được, bấm dòng xem chi tiết', async () => {
    page()
    expect(await screen.findByText('26002BT7A1F2')).toBeTruthy()
    expect(screen.getByText('Hiện 2 phiếu.')).toBeTruthy()
    expect(screen.getAllByRole('button', { name: /Sửa/ })).toHaveLength(1)
    fireEvent.click(screen.getByText('26002BT55C0D1'))
    const dlg = await screen.findByRole('dialog')
    expect(within(dlg).getByText('Chi tiết phiếu chuyển tiền')).toBeTruthy()
    expect(within(dlg).getByText('Kế toán A')).toBeTruthy()
    expect(within(dlg).getAllByText('Kế toán đã xác nhận').length).toBeGreaterThan(0)
  })

  it('tạo phiếu: kiểm chi nhánh trên máy, lỗi máy chủ hiện nguyên câu, lưu được thì phiếu mới vào danh sách', async () => {
    let fundReads = 0
    let saves = 0
    server.events.on('request:start', ({ request }) => {
      const path = new URL(request.url).pathname
      if (request.method === 'GET' && path.endsWith('/cash-fund')) fundReads++
      if (request.method === 'POST' && path.endsWith('/cash-transfers')) saves++
    })
    page(true)
    await screen.findByText('26002BT7A1F2')
    await waitFor(() => expect(fundReads).toBe(1))
    fireEvent.click(screen.getByRole('button', { name: /Tạo phiếu mới/ }))
    const dlg = await screen.findByRole('dialog')
    const from = await within(dlg).findByLabelText('Chi nhánh gửi *')
    expect((from as HTMLInputElement).value).toBe('26002')
    expect((within(dlg).getByLabelText('Diễn giải') as HTMLInputElement).value).toMatch(/^26002 Thế Giới Sữa nộp tiền doanh số ngày/)
    const save = within(dlg).getByRole('button', { name: /Lưu phiếu/ })

    fireEvent.click(save)
    expect((await within(dlg).findByRole('alert')).textContent).toBe('Chọn chi nhánh nhận trong danh sách.')
    fireEvent.change(within(dlg).getByLabelText('Chi nhánh nhận *'), { target: { value: 'the gioi sua' } })
    fireEvent.click(save)
    expect((await within(dlg).findByRole('alert')).textContent).toBe('Chi nhánh gửi và nhận trùng nhau.')

    fireEvent.change(within(dlg).getByLabelText('Chi nhánh nhận *'), { target: { value: 'VP — Văn phòng công ty' } })
    fireEvent.click(save)
    expect((await within(dlg).findByRole('alert')).textContent).toBe('Nhập số tiền hợp lệ.')

    fireEvent.change(within(dlg).getByLabelText('Số tiền (VND) *'), { target: { value: '2500000' } })
    expect((within(dlg).getByLabelText('Số tiền (VND) *') as HTMLInputElement).value).toBe('2.500.000')
    fireEvent.change(within(dlg).getByLabelText('Ngân hàng nhận (nộp)'), { target: { value: 'ICB01' } })
    const description = within(dlg).getByLabelText('Diễn giải')
    fireEvent.change(description, { target: { value: 'Nộp doanh số ca sáng' } })
    let rejectSave!: () => void
    const pending = new Promise<void>(resolve => { rejectSave = resolve })
    server.use(http.post(wpRestUrl('/cash-transfers'), async () => {
      await pending
      return HttpResponse.json({ code: 'save_failed', message: 'Kế toán từ chối phiếu.' }, { status: 422 })
    }, { once: true }))
    const form = save.closest('form')!
    act(() => {
      fireEvent.submit(form)
      fireEvent.submit(form)
    })
    expect(save).toBeDisabled()
    fireEvent.click(within(dlg).getByRole('button', { name: 'Close' }))
    expect(dlg).toBeInTheDocument()
    await waitFor(() => expect(saves).toBe(1))
    rejectSave()
    expect(await within(dlg).findByText('Kế toán từ chối phiếu.')).toBeInTheDocument()
    expect(within(dlg).getByLabelText('Số tiền (VND) *')).toHaveValue('2.500.000')
    expect(within(dlg).getByLabelText('Chi nhánh nhận *')).toHaveValue('VP — Văn phòng công ty')
    expect(description).toHaveValue('Nộp doanh số ca sáng')
    expect(fundReads).toBe(1)

    fireEvent.click(save)
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(await screen.findByText('2.500.000đ')).toBeTruthy()
    expect(screen.getByText('Hiện 3 phiếu.')).toBeTruthy()
    await waitFor(() => expect(fundReads).toBe(2))
    expect(saves).toBe(2)
  })

  it('sửa phiếu: form điền sẵn phiếu cũ, nút "Cập nhật phiếu"', async () => {
    page()
    await screen.findByText('26002BT7A1F2')
    fireEvent.click(screen.getByRole('button', { name: /Sửa/ }))
    const dlg = await screen.findByRole('dialog')
    expect(within(dlg).getByText('Sửa phiếu chuyển tiền')).toBeTruthy()
    const amount = (await within(dlg).findByLabelText('Số tiền (VND) *')) as HTMLInputElement
    expect(amount.value).toBe('3.500.000')
    fireEvent.change(amount, { target: { value: '3600000' } })
    fireEvent.click(within(dlg).getByRole('button', { name: /Cập nhật phiếu/ }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(await screen.findByText('3.600.000đ')).toBeTruthy()
  })
})
