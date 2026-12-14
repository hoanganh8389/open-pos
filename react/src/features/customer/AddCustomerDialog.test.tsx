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

  // [2026-12-09 Võ Hoàng] chốt 09/12 mục 2: SĐT đã có khách → hiện thông tin, sửa theo công tắc BH17 (đóng góp)
  const LAN = { id: '0912345678', name: 'Chị Lan', phone: '0912345678', address: '12 Lê Lợi', taxCode: '', email: 'lan@x.vn', orderCount: 3, lastOrderAt: null }

  it('gõ đủ SĐT đã có khách → điền sẵn thông tin; công tắc tắt thì chỉ xem, bấm "Chọn khách này" không gửi gì', async () => {
    const submit = vi.fn()
    const submitEdit = vi.fn()
    const onDone = vi.fn()
    const lookup = vi.fn().mockResolvedValue(LAN)
    render(<AddCustomerDialog open onClose={() => {}} onDone={onDone} submit={submit} submitEdit={submitEdit} lookup={lookup} />)
    fill(/Số điện thoại/, '0912 345 678')
    await waitFor(() => expect(screen.getByLabelText(/Tên khách/)).toHaveValue('Chị Lan'))
    expect(lookup).toHaveBeenCalledWith('0912345678')
    expect(screen.getByLabelText(/Địa chỉ/)).toHaveValue('12 Lê Lợi')
    expect(screen.getByLabelText(/Email/)).toHaveValue('lan@x.vn')
    expect(screen.getByLabelText(/Tên khách/)).toHaveAttribute('readonly')
    fireEvent.click(screen.getByRole('button', { name: 'Chọn khách này' }))
    await waitFor(() => expect(onDone).toHaveBeenCalledTimes(1))
    expect(onDone.mock.calls[0]![0]).toMatchObject({ existed: true, customer: { id: '0912345678' } })
    expect(submit).not.toHaveBeenCalled()
    expect(submitEdit).not.toHaveBeenCalled()
  })

  it('công tắc bật → sửa ngay trong hộp, "Lưu và chọn" gửi sửa theo mã khách', async () => {
    const submitEdit = vi.fn().mockResolvedValue({ customer: { ...LAN, name: 'Chị Lan Anh' }, message: 'Đã sửa khách Chị Lan Anh (0912345678)' })
    const onDone = vi.fn()
    render(<AddCustomerDialog open initial="0912345678" existing={LAN} canEdit onClose={() => {}} onDone={onDone} submitEdit={submitEdit} />)
    expect(screen.getByLabelText(/Tên khách/)).not.toHaveAttribute('readonly')
    fill(/Tên khách/, 'Chị Lan Anh')
    fireEvent.click(screen.getByRole('button', { name: 'Lưu và chọn' }))
    await waitFor(() => expect(onDone).toHaveBeenCalledTimes(1))
    expect(submitEdit).toHaveBeenCalledWith('0912345678', { name: 'Chị Lan Anh', address: '12 Lê Lợi', taxCode: '', email: 'lan@x.vn' })
    expect(onDone.mock.calls[0]![0]).toMatchObject({ existed: true, customer: { name: 'Chị Lan Anh' } })
  })

  it('đổi SĐT sang số khác → bỏ khách cũ, về thêm khách mới (ô trống)', async () => {
    const lookup = vi.fn().mockResolvedValue(null)
    render(<AddCustomerDialog open initial="0912345678" existing={LAN} onClose={() => {}} onDone={() => {}} lookup={lookup} />)
    expect(screen.getByRole('button', { name: 'Chọn khách này' })).toBeInTheDocument()
    fill(/Số điện thoại/, '0987654321')
    expect(screen.getByLabelText(/Tên khách/)).toHaveValue('')
    expect(screen.queryByLabelText(/Email/)).toBeNull()
    expect(screen.getByRole('button', { name: 'Lưu khách' })).toBeInTheDocument()
  })
})
