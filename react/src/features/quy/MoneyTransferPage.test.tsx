import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { resetWpQuyMock } from '@/mocks/handlers/group-b/wpQuy'
import { server } from '@/mocks/node'
import MoneyTransferPage from './MoneyTransferPage'

// Màn "Phiếu chuyển tiền" trên REST giả tgs-pos/v1/cash-transfers (cùng luật kiểm với TGS_POS_Cash_Transfer_Service).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpQuyMock())
afterEach(() => server.resetHandlers())

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MoneyTransferPage />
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
    page()
    await screen.findByText('26002BT7A1F2')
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
    fireEvent.click(save)
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
    expect(await screen.findByText('2.500.000đ')).toBeTruthy()
    expect(screen.getByText('Hiện 3 phiếu.')).toBeTruthy()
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
