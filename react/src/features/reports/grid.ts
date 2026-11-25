import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { downloadXlsx, fileStamp, type SheetCell } from '@/shared/excel'
import { filterByColumns, type ColumnFilters, type FilterColumn } from '@/shared/table/columnFilter'
import { percent } from './salesFacts'

// Bảng lưới chung của các báo cáo bán hàng (POS cũ: bảng pos-smart-grid — STT, lọc từng cột ở hàng dưới tiêu đề, chân bảng cộng
// các dòng đang lọc, Xuất Excel đúng các dòng đang lọc): khai báo cột, định dạng số, lọc, bảng Excel.

export type GridColumn<T> = {
  key: string
  label: string
  value: (row: T) => string | number
  kind?: 'text' | 'number' | 'money' | 'percent'
  /** Cộng ở chân bảng. */
  total?: boolean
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

const sumOf = <T,>(c: GridColumn<T>, rows: readonly T[]) => rows.reduce((s, r) => s + Number(c.value(r) || 0), 0)

export function footerValue<T>(c: GridColumn<T>, rows: readonly T[]): string | number | null {
  if (c.footer) return c.footer(rows)
  return c.total ? sumOf(c, rows) : null
}

/** Lọc theo cột trên các dòng đã gom. */
export function useGridFilter<T>(rows: readonly T[], columns: readonly GridColumn<T>[]) {
  const [filters, setFilters] = useState<ColumnFilters>({})
  const filterCols = useMemo<FilterColumn<T>[]>(
    () => columns.map((c) => ({ key: c.key, value: c.value, kind: isNumeric(c) ? 'number' : 'text' })),
    [columns],
  )
  const shown = useMemo(() => filterByColumns(rows, filterCols, filters), [rows, filterCols, filters])
  return { shown, filters, setFilter: (key: string, value: string) => setFilters((f) => ({ ...f, [key]: value })) }
}

/** Bảng Excel: STT + các cột, dòng tổng cuối. */
export function gridSheet<T>(columns: readonly GridColumn<T>[], rows: readonly T[], countLabel: string): SheetCell[][] {
  const foot: SheetCell[] = ['', ...columns.map((c, i) => footerValue(c, rows) ?? (i === 0 ? `Tổng ${rows.length} ${countLabel}` : ''))]
  return [
    ['STT', ...columns.map((c) => c.label)],
    ...rows.map((r, i) => [i + 1, ...columns.map((c) => (c.kind === 'percent' ? cellText(c, r) : c.value(r)))]),
    foot.map((v, i) => (i > 0 && columns[i - 1]?.kind === 'percent' ? fmt('percent', v) : v)),
  ]
}

export async function exportGrid<T>(fileBase: string, sheetName: string, columns: readonly GridColumn<T>[], rows: readonly T[], countLabel: string) {
  if (!rows.length) return void toast.info('Không có dòng nào để xuất.')
  try {
    await downloadXlsx(`${fileBase}-${fileStamp()}.xlsx`, sheetName, gridSheet(columns, rows, countLabel))
  } catch {
    toast.error('Không xuất được Excel.')
  }
}

