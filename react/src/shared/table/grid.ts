import { useMemo, useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { filterByColumns, type ColumnFilters, type FilterColumn } from './columnFilter'

const percent = (n: number) => `${n.toLocaleString('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`

export type GridColumn<T> = {
  key: string
  label: string
  value: (row: T) => string | number
  sortValue?: (row: T) => string | number
  kind?: 'text' | 'number' | 'money' | 'percent'
  /** Cộng ở chân bảng. */
  total?: boolean
  /** Khoá tổng ở meta.sums của máy chủ (mặc định = `key`). */
  sumKey?: string
  /** Ô chân bảng riêng (vd tỉ trọng 100%). */
  footer?: (rows: readonly T[]) => string | number
  mono?: boolean
}

export const isNumeric = (c: { kind?: GridColumn<unknown>['kind'] }) => c.kind === 'number' || c.kind === 'money' || c.kind === 'percent'

export function fmt(kind: GridColumn<unknown>['kind'], v: string | number): string {
  if (typeof v !== 'number') return v
  if (kind === 'money') return formatVnd(Math.round(v))
  if (kind === 'percent') return percent(v)
  return v.toLocaleString('vi-VN', { maximumFractionDigits: 3 })
}

export const cellText = <T,>(c: GridColumn<T>, row: T): string => fmt(c.kind, c.value(row))

/** Cộng một cột; ô chữ (vd "Chưa tính giá vốn tháng …" ở cột Giá vốn) tính là 0. */
const sumOf = <T,>(c: GridColumn<T>, rows: readonly T[]) =>
  rows.reduce((s, r) => {
    const v = c.value(r)
    return s + (typeof v === 'number' ? v : 0)
  }, 0)

/** Ô chân bảng: có `sums` (tổng của cả khoảng lọc do máy chủ tính) thì lấy ở đó, không thì cộng các dòng. */
export function footerValue<T>(c: GridColumn<T>, rows: readonly T[], sums?: Readonly<Record<string, unknown>>): string | number | null {
  if (c.footer) return c.footer(rows)
  if (!c.total) return null
  if (sums) {
    const v = sums[c.sumKey ?? c.key]
    return typeof v === 'number' ? v : null
  }
  return sumOf(c, rows)
}

export type GridSort = { key: string; direction: 'ascending' | 'descending' } | null

type SortColumn<T> = Pick<GridColumn<T>, 'key' | 'value' | 'sortValue'>

export function useGridSort() {
  const [sort, setSort] = useState<GridSort>(null)
  return { sort, onSort: (key: string) => setSort(current => nextSort(current, key)) }
}

const collator = new Intl.Collator('vi', { numeric: true, sensitivity: 'accent' })

/** Work on a copy. Equal values keep their original order in both directions. */
export function sortRows<T>(rows: readonly T[], columns: readonly SortColumn<T>[], sort: GridSort) {
  const column = sort && columns.find(c => c.key === sort.key)
  if (!column || !sort) return rows
  const value = column.sortValue ?? column.value
  const direction = sort.direction === 'ascending' ? 1 : -1
  return [...rows].sort((a, b) => {
    const x = value(a)
    const y = value(b)
    if (typeof x === 'number' && typeof y === 'number') return (x - y) * direction
    if (typeof x !== typeof y) return typeof x === 'number' ? -1 : 1
    return collator.compare(String(x), String(y)) * direction
  })
}

function nextSort(current: GridSort, key: string): GridSort {
  if (current?.key !== key) return { key, direction: 'ascending' }
  return current.direction === 'ascending' ? { key, direction: 'descending' } : null
}

export function gridRows<T>(rows: readonly T[], columns: readonly GridColumn<T>[], filters: ColumnFilters, sort: GridSort) {
  const active = columns.filter(c => filters[c.key]?.trim())
  const cols: FilterColumn<T>[] = active.map(c => ({
    key: c.key, value: c.value, kind: isNumeric(c) ? 'number' : 'text',
  }))
  return sortRows(filterByColumns(rows, cols, filters), columns, sort)
}

/** Lọc theo cột trên các dòng của trang đang xem. */
export function useGridFilter<T>(rows: readonly T[], columns: readonly GridColumn<T>[]) {
  const [filters, setFilters] = useState<ColumnFilters>({})
  const { sort, onSort } = useGridSort()
  const shown = useMemo(
    () => gridRows(rows, columns, filters, sort),
    [rows, filters, columns, sort],
  )
  const filtering = columns.some(c => filters[c.key]?.trim())
  return {
    shown, filters, filtering, sort,
    onSort,
    setFilter: (key: string, value: string) => setFilters((f) => ({ ...f, [key]: value })),
  }
}
