// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-119: hộp "Thu nợ đơn này" (đóng góp)
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { Order } from '@/api/types'
import { CollectOrderDebtDialog } from './CollectOrderDebtDialog'
import { debtCustomerId, orderDebtRemaining } from './orderDebt'

const mutate = vi.fn()
vi.mock('@/application/useBootstrap', () => ({
  useBootstrap: () => ({
    data: {
      paymentMethods: [
        { code: 'TM', name: 'Tiền mặt', kind: 'cash' },
        { code: 'CK', name: 'Chuyển khoản', kind: 'transfer' },
        { code: 'THE', name: 'Thẻ', kind: 'card' },
        { code: 'CN', name: 'Công nợ', kind: 'credit' },
      ],
    },
  }),
}))
vi.mock('@/api/hooks/debt', () => ({ useCollectOrderDebt: () => ({ mutateAsync: mutate }) }))
vi.mock('@/api/session', () => ({ useSession: (sel: (s: { branchCode: string }) => unknown) => sel({ branchCode: 'CN01' }) }))

const DON = {
  id: 'o-b',
  code: 'HD0002',
  customer: { id: 'KH01', name: 'Chị Lan', phone: '0912345119' },
  debt: { amount: 230000, collected: 100000, remaining: 130000 },
} as unknown as Order

beforeEach(() => { mutate.mockReset() })

describe('orderDebtRemaining / debtCustomerId', () => {
  it('còn nợ theo máy chủ; đơn cũ chưa có remaining lấy số ghi nợ; không ghi nợ = 0', () => {
    expect(orderDebtRemaining(DON)).toBe(130000)
    expect(orderDebtRemaining({ debt: { amount: 50000 } } as Order)).toBe(50000)
    expect(orderDebtRemaining({} as Order)).toBe(0)
    expect(debtCustomerId(DON)).toBe('KH01')
    expect(debtCustomerId({ customer: { id: '', phone: '0912' } } as Order)).toBe('0912')
  })
})

describe('CollectOrderDebtDialog', () => {
  it('số tiền mặc định = số đơn còn nợ; chỉ tiền mặt / chuyển khoản / thẻ, không chọn sẵn', () => {
    render(<CollectOrderDebtDialog order={DON} onClose={() => {}} />)
    expect(screen.getByRole('button', { name: /Thu 130\.000/ })).toBeEnabled()
    const radios = screen.getAllByRole('radio')
    expect(radios.map((r) => r.textContent)).toEqual(['Tiền mặt', 'Chuyển khoản', 'Thẻ'])
    expect(radios.every((r) => r.getAttribute('aria-checked') === 'false')).toBe(true)
  })

  it('chưa chọn hình thức → báo đỏ, không gửi', () => {
    render(<CollectOrderDebtDialog order={DON} onClose={() => {}} />)
    fireEvent.click(screen.getByRole('button', { name: /Thu 130\.000/ }))
    expect(screen.getByRole('alert')).toHaveTextContent('Chọn hình thức thanh toán')
    expect(mutate).not.toHaveBeenCalled()
  })

  it('thu quá số đơn còn nợ → chặn nút', () => {
    render(<CollectOrderDebtDialog order={DON} onClose={() => {}} />)
    fireEvent.change(screen.getByLabelText('Số tiền thu'), { target: { value: '200000' } })
    expect(screen.getByText(/Không thu quá số đơn còn nợ/)).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Thu 200\.000/ })).toBeDisabled()
  })

  it('chọn chuyển khoản, thu một phần → gửi kèm mã đơn, mã khách, chi nhánh', async () => {
    mutate.mockResolvedValue({ amount: 50000 })
    render(<CollectOrderDebtDialog order={DON} onClose={() => {}} />)
    fireEvent.change(screen.getByLabelText('Số tiền thu'), { target: { value: '50000' } })
    fireEvent.click(screen.getByRole('radio', { name: 'Chuyển khoản' }))
    fireEvent.click(screen.getByRole('button', { name: /Thu 50\.000/ }))
    expect(mutate).toHaveBeenCalledTimes(1)
    expect(mutate.mock.calls[0]![0]).toMatchObject({ customerId: 'KH01', orderId: 'o-b', branchCode: 'CN01', name: 'Chị Lan', amount: 50000, method: 'CK' })
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Đang ghi…' })).toBeNull())
  })

  it('blocks simultaneous submits and prevents closing while collection is pending', async () => {
    let complete!: (result: { amount: number }) => void
    mutate.mockImplementation(() => new Promise(resolve => { complete = resolve }))
    const close = vi.fn()
    render(<CollectOrderDebtDialog order={DON} onClose={close} />)
    fireEvent.click(screen.getByRole('radio', { name: 'Tiền mặt' }))
    const form = screen.getByRole('button', { name: /Thu 130\.000/ }).closest('form')!
    act(() => {
      fireEvent.submit(form)
      fireEvent.submit(form)
    })
    expect(mutate).toHaveBeenCalledTimes(1)
    expect(screen.getByRole('button', { name: 'Huỷ (Esc)' })).toBeDisabled()
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' })
    expect(close).not.toHaveBeenCalled()
    await act(async () => complete({ amount: 130000 }))
    expect(close).toHaveBeenCalledTimes(1)
  })

  it('lets the cashier retry a failed collection with the same collection ID', async () => {
    mutate.mockRejectedValueOnce(new Error('Offline')).mockResolvedValueOnce({ amount: 130000 })
    const close = vi.fn()
    render(<CollectOrderDebtDialog order={DON} onClose={close} />)
    fireEvent.click(screen.getByRole('radio', { name: 'Tiền mặt' }))
    const submit = () => screen.getByRole('button', { name: /Thu 130\.000/ })
    fireEvent.click(submit())
    await waitFor(() => expect(submit()).toBeEnabled())
    expect(close).not.toHaveBeenCalled()
    fireEvent.click(submit())
    await waitFor(() => expect(close).toHaveBeenCalledTimes(1))
    expect(mutate).toHaveBeenCalledTimes(2)
    expect(mutate.mock.calls[1]![0].collectionId).toBe(mutate.mock.calls[0]![0].collectionId)
  })
})
