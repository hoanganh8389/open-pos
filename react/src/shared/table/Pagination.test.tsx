import { fireEvent, render, screen } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import { Pagination } from './Pagination'

it('hides single-page navigation and enforces boundaries', () => {
  const onPage = vi.fn()
  const { rerender } = render(<Pagination page={1} pages={1} onPage={onPage} />)
  expect(screen.queryByRole('navigation')).not.toBeInTheDocument()
  rerender(<Pagination page={1} pages={3} onPage={onPage} />)
  expect(screen.getByRole('button', { name: 'Trang trước' })).toBeDisabled()
  fireEvent.click(screen.getByRole('button', { name: 'Trang sau' }))
  expect(onPage).toHaveBeenCalledExactlyOnceWith(2)
  rerender(<Pagination page={3} pages={3} onPage={onPage} />)
  expect(screen.getByRole('button', { name: 'Trang sau' })).toBeDisabled()
})

it('retains the selected page and blocks numbered navigation while fetching', () => {
  const onPage = vi.fn()
  const numberedPages = [1, 'gap', 3, 4] as const
  const { rerender } = render(<Pagination page={3} pages={4} numberedPages={numberedPages} disabled onPage={onPage} />)
  expect(screen.getByRole('button', { name: '3' })).toHaveAttribute('aria-current', 'page')
  for (const button of screen.getAllByRole('button')) {
    expect(button).toBeDisabled()
    fireEvent.click(button)
  }
  expect(onPage).not.toHaveBeenCalled()
  rerender(<Pagination page={3} pages={4} numberedPages={numberedPages} onPage={onPage} />)
  fireEvent.click(screen.getByRole('button', { name: '3' }))
  expect(onPage).not.toHaveBeenCalled()
  fireEvent.click(screen.getByRole('button', { name: 'Trang đầu' }))
  fireEvent.click(screen.getByRole('button', { name: 'Trang cuối' }))
  expect(onPage.mock.calls).toEqual([[1], [4]])
})
