import { fireEvent, render, screen } from '@testing-library/react'
import { expect, it, vi } from 'vitest'
import { DataGrid } from './DataGrid'
import { gridRows, sortRows, useGridFilter, type GridColumn } from './grid'

const rows = [
  { key: 'a', name: 'Sữa 10', qty: 10, date: '2026-01-31' },
  { key: 'b', name: 'Bơ', qty: 2, date: '2026-02-02' },
  { key: 'c', name: 'Sữa 2', qty: 2, date: '2026-02-01' },
]
const columns: GridColumn<typeof rows[number]>[] = [
  { key: 'name', label: 'Tên', value: r => r.name },
  { key: 'qty', label: 'SL', value: r => r.qty, kind: 'number', total: true },
  { key: 'date', label: 'Ngày', value: r => r.date.split('-').reverse().join('/'), sortValue: r => r.date },
]
function Example({ open }: { open?: (r: typeof rows[number]) => void }) {
  const grid = useGridFilter(rows, columns)
  return <DataGrid columns={columns} rows={grid.shown} pageRows={3} total={9} pageSize={3}
    sums={{ qty: 50 }} countLabel="mặt hàng" filters={grid.filters} onFilter={grid.setFilter}
    filtering={grid.filtering} sort={grid.sort} onSort={grid.onSort} onRowClick={open} />
}
const labels = () => Array.from(document.querySelectorAll('tbody tr'), r => r.children[1]?.textContent)

it('cycles stable numeric order, exposes direction and opens the sorted record', () => {
  const open = vi.fn()
  render(<Example open={open} />)
  const button = screen.getByRole('button', { name: 'SL' })
  fireEvent.click(button)
  expect(labels()).toEqual(['Bơ', 'Sữa 2', 'Sữa 10'])
  expect(button.closest('th')).toHaveAttribute('aria-sort', 'ascending')
  expect(screen.getByRole('status')).toHaveTextContent('trang đang xem')
  fireEvent.click(screen.getByText('Bơ'))
  expect(open).toHaveBeenCalledWith(rows[1])
  fireEvent.click(button)
  expect(button.closest('th')).toHaveAttribute('aria-sort', 'descending')
  expect(labels()).toEqual(['Sữa 10', 'Bơ', 'Sữa 2'])
  fireEvent.click(button)
  expect(button.closest('th')).not.toHaveAttribute('aria-sort')
  expect(labels()).toEqual(['Sữa 10', 'Bơ', 'Sữa 2'])
})

it('uses server totals until a column filter is active, including empty results', () => {
  render(<Example />)
  fireEvent.click(screen.getByRole('button', { name: 'Tên' }))
  const total = screen.getByTestId('tong-qty')
  expect(total).toHaveTextContent(/^50$/)
  const input = screen.getByLabelText('Lọc tên')
  fireEvent.change(input, { target: { value: 'sua' } })
  expect(labels()).toEqual(['Sữa 2', 'Sữa 10'])
  expect(total).toHaveTextContent(/^12$/)
  fireEvent.change(input, { target: { value: 'xyz' } })
  expect(screen.getByText('Không có dòng khớp bộ lọc cột.')).toBeInTheDocument()
  expect(total).toHaveTextContent(/^0$/)
  fireEvent.change(input, { target: { value: '' } })
  expect(total).toHaveTextContent(/^50$/)
})

it('sorts by source date across months and leaves the source array intact', () => {
  const result = sortRows(rows, columns, { key: 'date', direction: 'ascending' })
  expect(result.map(r => r.key)).toEqual(['a', 'c', 'b'])
  expect(rows.map(r => r.key)).toEqual(['a', 'b', 'c'])
})

it('orders matching rows from every loaded export page and ignores hidden filters', () => {
  const items = [...rows, { key: 'd', name: 'Sữa 5', qty: 5, date: '2026-02-03' }]
  const result = gridRows(items, columns, { name: 'sua', removed: 'x' }, { key: 'qty', direction: 'descending' })
  expect(result.map(r => r.key)).toEqual(['a', 'd', 'c'])
})
