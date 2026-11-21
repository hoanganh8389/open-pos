// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — form "Thêm khách" trên máy bán (đóng góp)
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { initialNewCustomer, type AddCustomerResult } from '@/api/customerGateway'
import { ApiError } from '@/api/client'
import { AddCustomerDialog } from './AddCustomerDialog'

const done = (over: Partial<AddCustomerResult> = {}): AddCustomerResult => ({
  customer: { id: '0912345678', name: 'Chị Lan', phone: '0912345678', address: '', taxCode: '', email: '', orderCount: 0, lastOrderAt: null },
  existed: false, source: 'new', localSaved: true, message: 'Đã thêm khách Chị Lan (0912345678)', ...over,
})

function fill(label: RegExp, value: string) {
  fireEvent.change(screen.getByLabelText(label), { target: { value } })
}

describe('AddCustomerDialog', () => {
  it('chữ đang gõ ở ô tìm: là SĐT thì điền ô SĐT, không thì điền ô tên', () => {
    expect(initialNewCustomer('0912 345 678')).toMatchObject({ phone: '0912 345 678', name: '' })
    expect(initialNewCustomer('Lan')).toMatchObject({ name: 'Lan', phone: '' })
    expect(initialNewCustomer()).toMatchObject({ name: '', phone: '' })
  })

  it('thiếu tên / SĐT sai → báo lỗi, không gửi', async () => {
    const submit = vi.fn()
    render(<AddCustomerDialog open onClose={() => {}} onDone={() => {}} submit={submit} />)
    fireEvent.click(screen.getByRole('button', { name: 'Lưu khách' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Nhập tên khách')
    fill(/Tên khách/, 'Chị Lan')
    fill(/Số điện thoại/, '12345')
    fireEvent.click(screen.getByRole('button', { name: 'Lưu khách' }))
    await waitFor(() => expect(screen.getByRole('alert')).toHaveTextContent('SĐT phải có 10 số'))
    expect(screen.getByLabelText(/Số điện thoại/)).toHaveAttribute('aria-invalid', 'true')
    expect(submit).not.toHaveBeenCalled()
  })

  it('đủ thông tin → gửi đã chuẩn hoá (SĐT +84 → 0…), trả khách cho ô tìm chọn', async () => {
    const submit = vi.fn().mockResolvedValue(done({ existed: true, source: 'ketoan', message: 'Khách đã có: …' }))
    const onDone = vi.fn()
    render(<AddCustomerDialog open initial="+84912345678" onClose={() => {}} onDone={onDone} submit={submit} />)
    expect(screen.getByLabelText(/Số điện thoại/)).toHaveValue('+84912345678')
    fill(/Tên khách/, ' Chị Lan ')
    fill(/Địa chỉ/, '12 Lê Lợi')
    fill(/Mã số thuế/, '0101234567')
    fireEvent.click(screen.getByRole('button', { name: 'Lưu khách' }))
    await waitFor(() => expect(onDone).toHaveBeenCalledTimes(1))
    expect(submit).toHaveBeenCalledWith({ name: 'Chị Lan', phone: '0912345678', address: '12 Lê Lợi', taxCode: '0101234567' })
    expect(onDone.mock.calls[0]![0]).toMatchObject({ existed: true, customer: { id: '0912345678' } })
  })

  it('WP báo lỗi → hiện câu báo, đánh dấu ô lỗi, giữ form để sửa', async () => {
    const submit = vi.fn().mockRejectedValue(new ApiError(422, { code: 'invalid', message: 'Mã số thuế sai', details: { field: 'taxCode' } }))
    const onDone = vi.fn()
    render(<AddCustomerDialog open initial="0912345678" onClose={() => {}} onDone={onDone} submit={submit} />)
    fill(/Tên khách/, 'Chị Lan')
    fireEvent.click(screen.getByRole('button', { name: 'Lưu khách' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Mã số thuế sai')
    expect(screen.getByLabelText(/Mã số thuế/)).toHaveAttribute('aria-invalid', 'true')
    expect(screen.getByLabelText(/Tên khách/)).toHaveValue('Chị Lan')
    expect(onDone).not.toHaveBeenCalled()
  })
})
