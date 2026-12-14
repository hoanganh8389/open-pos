// [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: form "Sửa khách" trên máy bán (đóng góp)
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { validateEditCustomer, type EditCustomerResult } from '@/api/customerGateway'
import { ApiError } from '@/api/client'
import type { Customer } from '@/api/types'
import { EditCustomerDialog } from './EditCustomerDialog'

const KHACH: Customer = { id: '0912345678', name: 'Chị Lan', phone: '0912345678', address: '12 Lê Lợi', taxCode: '', email: '', orderCount: 3, lastOrderAt: null }
const done = (name: string): EditCustomerResult => ({ customer: { ...KHACH, name }, message: `Đã sửa khách ${name} (0912345678)` })
const fill = (label: RegExp, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } })

describe('validateEditCustomer', () => {
  it('tên bắt buộc; MST / email sai dạng thì báo đúng ô; hợp lệ thì cắt khoảng trắng', () => {
    expect(validateEditCustomer({ name: ' ' })).toMatchObject({ ok: false, field: 'name' })
    expect(validateEditCustomer({ name: 'Lan', taxCode: '123' })).toMatchObject({ ok: false, field: 'taxCode' })
    expect(validateEditCustomer({ name: 'Lan', email: 'lan@' })).toMatchObject({ ok: false, field: 'email' })
    expect(validateEditCustomer({ name: ' Lan ', email: ' lan@x.vn ', taxCode: '0101234567' })).toEqual({ ok: true, value: { name: 'Lan', address: '', taxCode: '0101234567', email: 'lan@x.vn' } })
  })
})

describe('EditCustomerDialog', () => {
  it('điền sẵn thông tin khách; SĐT chỉ hiện, không có ô sửa', () => {
    render(<EditCustomerDialog customer={KHACH} onClose={() => {}} onDone={() => {}} submit={vi.fn()} />)
    expect(screen.getByLabelText(/Tên khách/)).toHaveValue('Chị Lan')
    expect(screen.getByLabelText(/Địa chỉ/)).toHaveValue('12 Lê Lợi')
    expect(screen.queryByLabelText(/Số điện thoại/)).toBeNull()
    expect(screen.getByText('0912345678')).toBeInTheDocument()
  })

  it('lưu → gửi theo mã khách, trả kết quả cho bên gọi', async () => {
    const submit = vi.fn().mockResolvedValue(done('Chị Lan Anh'))
    const onDone = vi.fn()
    render(<EditCustomerDialog customer={KHACH} onClose={() => {}} onDone={onDone} submit={submit} />)
    fill(/Tên khách/, 'Chị Lan Anh')
    fill(/Email/, 'lan@x.vn')
    fireEvent.click(screen.getByRole('button', { name: 'Lưu' }))
    await waitFor(() => expect(onDone).toHaveBeenCalledWith(done('Chị Lan Anh')))
    expect(submit).toHaveBeenCalledWith('0912345678', { name: 'Chị Lan Anh', address: '12 Lê Lợi', taxCode: '', email: 'lan@x.vn' })
  })

  it('website báo tính năng tắt → hiện nguyên câu báo, không đóng hộp', async () => {
    const submit = vi.fn().mockRejectedValue(new ApiError(403, { code: 'feature_off', message: 'Tính năng sửa thông tin khách tại máy bán đang tắt' }))
    const onDone = vi.fn()
    render(<EditCustomerDialog customer={KHACH} onClose={() => {}} onDone={onDone} submit={submit} />)
    fireEvent.click(screen.getByRole('button', { name: 'Lưu' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('đang tắt')
    expect(onDone).not.toHaveBeenCalled()
  })
})
