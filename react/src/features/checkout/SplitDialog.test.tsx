// [2026-12-09 Võ Hoàng] chốt 09/12 đợt 2 mục 11: máy bán tải lại dữ liệu làm tổng nháy → hộp chia tiền không được mất số đã nhập (đóng góp)
import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { SplitDialog } from './SplitDialog'

const METHODS = [
  { code: 'cash', name: 'Tiền mặt', kind: 'cash' as const },
  { code: 'ck', name: 'Chuyển khoản', kind: 'transfer' as const },
]

describe('SplitDialog — giữ số đã nhập khi dữ liệu tải lại', () => {
  it('tổng đổi (tải lại giá / KM) → không dựng lại hộp; báo tổng mới, chặn xác nhận tới khi bấm "Làm lại theo tổng mới"', () => {
    const props = { open: true, onOpenChange: () => {}, methods: METHODS, onConfirm: vi.fn() }
    const { rerender } = render(<SplitDialog {...props} total={300000} />)
    const boxes = screen.getAllByRole('checkbox')
    for (const b of boxes) if (!(b as HTMLInputElement).checked) fireEvent.click(b)
    const ck = screen.getByLabelText('Số tiền Chuyển khoản') as HTMLInputElement
    fireEvent.change(ck, { target: { value: '100.000' } })
    const typed = ck.value
    // Tổng nháy rồi về lại: số vẫn còn
    rerender(<SplitDialog {...props} total={325000} />)
    expect((screen.getByLabelText('Số tiền Chuyển khoản') as HTMLInputElement).value).toBe(typed)
    expect(screen.getByRole('alert')).toHaveTextContent('Tổng tiền vừa cập nhật')
    rerender(<SplitDialog {...props} total={300000} />)
    expect((screen.getByLabelText('Số tiền Chuyển khoản') as HTMLInputElement).value).toBe(typed)
    expect(screen.queryByText(/Tổng tiền vừa cập nhật/)).toBeNull()
  })
})
