import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { NumberCell } from './NumberCell'
import { parseQty } from './parseQty'

function setup(value: number | undefined, format?: 'qty' | 'money') {
  const onCommit = vi.fn()
  render(<NumberCell aria-label="ô" value={value} format={format} onCommit={onCommit} />)
  const input = screen.getByLabelText('ô') as HTMLInputElement
  input.focus()
  return { input, onCommit }
}

describe('NumberCell', () => {
  it('gõ rồi Enter: lưu đúng một lần', () => {
    const { input, onCommit } = setup(1)
    fireEvent.change(input, { target: { value: '5' } })
    expect(fireEvent.keyDown(input, { key: 'Enter' })).toBe(false)
    expect(onCommit).toHaveBeenCalledTimes(1)
    expect(onCommit).toHaveBeenCalledWith(5)
  })

  it('Esc: bỏ số đang gõ, không lưu', () => {
    const { input, onCommit } = setup(1)
    fireEvent.change(input, { target: { value: '9' } })
    fireEvent.keyDown(input, { key: 'Escape' })
    expect(onCommit).not.toHaveBeenCalled()
    expect(input.value).toBe('1')
  })

  it('tiền hiển thị có dấu chấm, gõ kiểu nào cũng đọc được', () => {
    const { input, onCommit } = setup(5000, 'money')
    expect(input.value).toBe('5.000')
    fireEvent.change(input, { target: { value: '12,500' } })
    fireEvent.blur(input)
    expect(onCommit).toHaveBeenCalledWith(12500)
  })

  it('xoá trắng ô = bỏ giá trị; không đổi thì không lưu', () => {
    const { input, onCommit } = setup(10)
    fireEvent.change(input, { target: { value: '' } })
    fireEvent.blur(input)
    expect(onCommit).toHaveBeenCalledWith(undefined)
    onCommit.mockClear()
    input.focus()
    fireEvent.change(input, { target: { value: '10' } })
    fireEvent.blur(input)
    expect(onCommit).not.toHaveBeenCalled()
  })

  // [2026-12-23 11:00 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 8: gõ "0,3" không còn thành 3 (đóng góp)
  it('ô số lượng không cho lẻ: gõ "0,3" giữ số cũ, không lưu thành 3', () => {
    const { input, onCommit } = setup(1)
    fireEvent.change(input, { target: { value: '0,3' } })
    fireEvent.blur(input)
    expect(onCommit).not.toHaveBeenCalled()
    expect(input.value).toBe('1')
  })

  it('parseQty: phẩy / chấm là phần lẻ, lẻ quá số chữ số cho phép → null', () => {
    expect(parseQty('0,3', 3)).toBe(0.3)
    expect(parseQty('1.25', 3)).toBe(1.25)
    expect(parseQty('2,0')).toBe(2)
    expect(parseQty('0,3')).toBeNull()
    expect(parseQty('0,1234', 3)).toBeNull()
    expect(parseQty('1.000.000')).toBeNull()
    expect(parseQty('abc')).toBeNull()
  })
})
