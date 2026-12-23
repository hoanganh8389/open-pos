import { fireEvent, render, screen, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { PAYMENT_METHODS } from '@/mocks/db'
import { SplitDialog } from './SplitDialog'

// Hình thức có câu hỏi lại (chuyển khoản về tài khoản công ty tổng): hỏi trước khi tick, Huỷ thì không chọn.
// Trước đây e2e split.spec.ts kiểm qua màn bán; từ 6c4c9c6e (main) màn bán ẩn "Chuyển khoản" khi chi nhánh có QR nên
// hành vi hỏi lại của hộp được giữ bằng ca này (thu nợ / hoàn tiền vẫn dùng hình thức có confirm).
describe('SplitDialog — hình thức cần hỏi lại', () => {
  const methods = PAYMENT_METHODS.filter((m) => m.code === 'cash' || m.code === 'transfer')

  it('hỏi trước khi tick; Huỷ thì không chọn, Đúng thì chọn', () => {
    render(<SplitDialog open onOpenChange={vi.fn()} total={100_000} methods={methods} onConfirm={vi.fn()} />)
    const transfer = screen.getByRole('checkbox', { name: 'Chuyển khoản' })
    fireEvent.click(transfer)
    const ask = screen.getByRole('alertdialog', { name: 'Chọn "Chuyển khoản"?' })
    expect(ask).toHaveTextContent('TÀI KHOẢN CÔNG TY TỔNG')
    fireEvent.click(within(ask).getByRole('button', { name: 'Huỷ' }))
    expect(transfer).not.toBeChecked()
    fireEvent.click(transfer)
    fireEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Đúng, chọn hình thức này' }))
    expect(transfer).toBeChecked()
  })
})
