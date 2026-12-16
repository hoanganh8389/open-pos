// [2026-12-17 10:10 AM Võ Hoàng] NGHIEM-THU — NT-BH-131: ô Lô — Tự động (lô hạn gần nhất), Chọn lô từ lô còn tồn, Bỏ chọn (đóng góp)
import { fireEvent, render, screen, within } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { LoCell } from './ChonLo'

const lots = [{ lotNo: 'L1', expDate: '2027-01-31', qty: 4 }, { lotNo: 'L2', expDate: '2027-06-30', qty: 6 }]

describe('NT-BH-131 — ô Lô', () => {
  it('chưa chọn: Tự động — lô hạn gần nhất; Chọn lô → danh sách lô còn tồn, chọn L2', async () => {
    const onChange = vi.fn()
    render(<LoCell sku="A" name="Sữa A" lots={lots} value={{ lot_no: '', exp_date: '' }} onChange={onChange} label="Chọn lô dòng 1" />)
    expect(screen.getByTestId('lo-cell').textContent).toBe('Tự động — L1 · HSD 31/01/2027')
    fireEvent.click(screen.getByRole('button', { name: 'Chọn lô dòng 1' }))
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getAllByRole('row').slice(1).map((r) => r.textContent)).toEqual([expect.stringContaining('L1'), expect.stringContaining('L2')])
    fireEvent.click(within(dialog).getAllByRole('button', { name: 'Chọn' })[1]!)
    expect(onChange).toHaveBeenCalledWith({ lot_no: 'L2', exp_date: '2027-06-30' })
  })
  it('đã chọn: hiện lô + HSD, Bỏ → về Tự động; không có lô → nút Chọn lô khoá', () => {
    const onChange = vi.fn()
    const { rerender } = render(<LoCell sku="A" name="Sữa A" lots={lots} value={{ lot_no: 'L2', exp_date: '2027-06-30' }} onChange={onChange} label="Chọn lô dòng 1" />)
    expect(screen.getByTestId('lo-cell').textContent).toBe('L2 · HSD 30/06/2027')
    fireEvent.click(screen.getByRole('button', { name: 'Bỏ chọn lô A' }))
    expect(onChange).toHaveBeenCalledWith({ lot_no: '', exp_date: '' })
    rerender(<LoCell sku="A" name="Sữa A" lots={[]} value={{ lot_no: '', exp_date: '' }} onChange={onChange} label="Chọn lô dòng 1" />)
    expect(screen.getByRole('button', { name: 'Chọn lô dòng 1' })).toBeDisabled()
    expect(screen.getByTestId('lo-cell').textContent).toBe('Tự động')
  })
})
