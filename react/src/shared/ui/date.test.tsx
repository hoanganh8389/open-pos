// [2026-12-17 Võ Hoàng] Ô ngày dùng chung: dd/mm/yyyy, gõ tự chèn "/", kỳ nhanh như kế toán, lịch chọn khoảng / một ngày (đóng góp)
import { describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { DateInput, DateRange } from './date'
import { DATE_PRESETS, dmyOf, maskDmy, parseDmy, presetOf } from './dateUtils'

const T = '2026-12-17' // thứ Năm

describe('hàm ngày', () => {
  it('đổi qua lại YYYY-MM-DD ↔ dd/mm/yyyy, ngày không có thật → null', () => {
    expect(dmyOf('2026-12-07')).toBe('07/12/2026')
    expect(parseDmy('07/12/2026')).toBe('2026-12-07')
    expect(parseDmy('31/02/2026')).toBeNull()
    expect(parseDmy('7/12/2026')).toBeNull()
  })
  it('gõ số tự chèn "/"', () => {
    expect(maskDmy('1712')).toBe('17/12')
    expect(maskDmy('17122026')).toBe('17/12/2026')
    expect(maskDmy('171220261')).toBe('17/12/2026')
  })
  it('kỳ nhanh như kế toán, tính theo ngày làm việc', () => {
    const r = Object.fromEntries(DATE_PRESETS.map((p) => [p.key, p.range(T)]))
    expect(r['yesterday']).toEqual(['2026-12-16', '2026-12-16'])
    expect(r['this-week']).toEqual(['2026-12-14', T])
    expect(r['this-month']).toEqual(['2026-12-01', T])
    expect(r['last-month']).toEqual(['2026-11-01', '2026-11-30'])
    expect(r['full-quarter']).toEqual(['2026-10-01', '2026-12-31'])
    expect(r['last-quarter']).toEqual(['2026-07-01', '2026-09-30'])
    expect(r['last-year']).toEqual(['2025-01-01', '2025-12-31'])
    expect(presetOf('2026-12-01', T, T)?.label).toBe('Đầu tháng đến nay')
  })
})

describe('DateRange', () => {
  it('hiện dd/mm/yyyy; gõ đủ ngày là nhận', () => {
    const onChange = vi.fn()
    render(<DateRange from="2026-12-01" to={T} today={T} onChange={onChange} />)
    expect(screen.getByLabelText('Từ ngày')).toHaveValue('01/12/2026')
    fireEvent.change(screen.getByLabelText('Từ ngày'), { target: { value: '05122026' } })
    expect(onChange).toHaveBeenLastCalledWith('2026-12-05', T)
  })
  it('mở hộp: chọn kỳ nhanh; lịch bấm ngày đầu rồi ngày cuối', () => {
    const onChange = vi.fn()
    render(<DateRange from={T} to={T} today={T} onChange={onChange} />)
    fireEvent.click(screen.getByRole('button', { name: 'Chọn kỳ' }))
    fireEvent.click(screen.getByRole('button', { name: 'Tháng trước' }))
    expect(onChange).toHaveBeenLastCalledWith('2026-11-01', '2026-11-30')
    fireEvent.click(screen.getByRole('button', { name: 'Mở lịch chọn kỳ' }))
    fireEvent.click(screen.getByRole('button', { name: '10/12/2026' }))
    fireEvent.click(screen.getByRole('button', { name: '03/12/2026' }))
    expect(onChange).toHaveBeenLastCalledWith('2026-12-03', '2026-12-10')
  })
  it('"Mọi ngày" chỉ có khi cho phép bỏ trống', () => {
    const onChange = vi.fn()
    const { rerender } = render(<DateRange from={T} to={T} today={T} onChange={onChange} />)
    fireEvent.click(screen.getByRole('button', { name: 'Chọn kỳ' }))
    expect(screen.queryByRole('button', { name: 'Mọi ngày' })).toBeNull()
    rerender(<DateRange allowEmpty from={T} to={T} today={T} onChange={onChange} />)
    fireEvent.click(screen.getByRole('button', { name: 'Mọi ngày' }))
    expect(onChange).toHaveBeenLastCalledWith('', '')
  })
})

describe('DateInput', () => {
  it('gõ / chọn lịch / Hôm nay; ngày sau `max` không bấm được', () => {
    const onChange = vi.fn()
    render(<DateInput label="Ngày ghi sổ" value="2026-12-01" max={T} today={T} onChange={onChange} />)
    expect(screen.getByLabelText('Ngày ghi sổ')).toHaveValue('01/12/2026')
    fireEvent.click(screen.getByRole('button', { name: 'Mở lịch Ngày ghi sổ' }))
    expect(screen.getByRole('button', { name: '18/12/2026' })).toBeDisabled()
    fireEvent.click(screen.getByRole('button', { name: '09/12/2026' }))
    expect(onChange).toHaveBeenLastCalledWith('2026-12-09')
    fireEvent.click(screen.getByRole('button', { name: 'Mở lịch Ngày ghi sổ' }))
    fireEvent.click(screen.getByRole('button', { name: 'Hôm nay' }))
    expect(onChange).toHaveBeenLastCalledWith(T)
  })
  it('rời ô khi ngày gõ sai → trả lại ngày cũ', () => {
    render(<DateInput label="Ngày" value="2026-12-01" onChange={() => undefined} />)
    const box = screen.getByLabelText('Ngày')
    fireEvent.change(box, { target: { value: '31/02/2026' } })
    fireEvent.blur(box)
    expect(box).toHaveValue('01/12/2026')
  })
})
