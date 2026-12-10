// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: hộp tiền mặt — thiếu tiền được ghi nợ phần còn lại (công tắc bật), khách lẻ phải nhập tên + SĐT (đóng góp)
import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { CashDialog } from './CashDialog'

const base = { open: true, onOpenChange: () => {}, total: 500000 }

describe('CashDialog — ghi nợ phần còn thiếu (NT-BH-108)', () => {
  it('công tắc tắt: thiếu tiền thì không có nút ghi nợ, không xác nhận được', () => {
    render(<CashDialog {...base} onConfirm={vi.fn()} />)
    fireEvent.change(screen.getByLabelText('Khách đưa'), { target: { value: '115.000' } })
    expect(screen.queryByText(/Ghi nợ phần còn thiếu/)).toBeNull()
    expect(screen.getByRole('button', { name: /Xác nhận|^Ghi nợ \(Enter\)/ })).toBeDisabled()
  })

  it('khách đã gắn: bấm ghi nợ → xác nhận gửi tiền đưa + phần nợ', () => {
    const onConfirm = vi.fn()
    render(<CashDialog {...base} debtAllowed customer={{ name: 'Chị Lan', phone: '0909000001' }} onConfirm={onConfirm} />)
    fireEvent.change(screen.getByLabelText('Khách đưa'), { target: { value: '115.000' } })
    fireEvent.click(screen.getByRole('button', { name: /Ghi nợ phần còn thiếu 385\.000/ }))
    fireEvent.click(screen.getByRole('button', { name: /^Ghi nợ \(Enter\)/ }))
    expect(onConfirm).toHaveBeenCalledWith(115000, { amount: 385000 })
  })

  it('khách lẻ: phải nhập tên + SĐT hợp lệ mới xác nhận; gửi kèm khách mới', () => {
    const onConfirm = vi.fn()
    render(<CashDialog {...base} debtAllowed onConfirm={onConfirm} />)
    fireEvent.change(screen.getByLabelText('Khách đưa'), { target: { value: '0' } })
    fireEvent.click(screen.getByRole('button', { name: /Ghi nợ phần còn thiếu/ }))
    const ok = () => screen.getByRole('button', { name: /Xác nhận|^Ghi nợ \(Enter\)/ })
    expect(ok()).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Tên khách'), { target: { value: 'Anh Minh' } })
    fireEvent.change(screen.getByLabelText('Số điện thoại'), { target: { value: '0912' } })
    expect(ok()).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Số điện thoại'), { target: { value: '0912345678' } })
    fireEvent.click(ok())
    expect(onConfirm).toHaveBeenCalledWith(0, { amount: 500000, customer: { name: 'Anh Minh', phone: '0912345678' } })
  })
})
