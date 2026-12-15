import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { NumberCell } from './NumberCell'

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
})
