import { foldVietnamese } from '@tgs/pos-core'

// Ô lọc từng cột ở hàng dưới tiêu đề bảng (POS cũ: input.column-filter, applyColumnFilters ở pos-orders.php): lọc trên các
// dòng đã tải, mọi ô cùng khớp. Chữ: bỏ dấu, không phân biệt hoa thường, chứa là khớp. Số (tổng tiền, số món): chỉ so chữ số
// ("150.000" khớp "150000"). Ô chọn (hình thức thanh toán): khớp đúng giá trị.

export type FilterColumn<T> = {
  key: string
  value: (row: T) => string | number
  kind?: 'text' | 'number' | 'exact'
}

export type ColumnFilters = Record<string, string>

const digits = (v: string | number) => String(v).replace(/\D+/g, '')

export function matchColumn<T>(row: T, col: FilterColumn<T>, needle: string): boolean {
  const raw = needle.trim()
  if (!raw) return true
  const v = col.value(row)
  if (col.kind === 'exact') return String(v) === raw
  if (col.kind === 'number') {
    const n = digits(raw)
    return n !== '' && digits(v).includes(n)
  }
  return foldVietnamese(String(v)).includes(foldVietnamese(raw))
}

export function filterByColumns<T>(rows: readonly T[], cols: readonly FilterColumn<T>[], filters: ColumnFilters): T[] {
  const active = cols.filter((c) => (filters[c.key] ?? '').trim() !== '')
  if (!active.length) return [...rows]
  return rows.filter((r) => active.every((c) => matchColumn(r, c, filters[c.key]!)))
}

/** Giá trị khác nhau của một cột (cho ô chọn), xếp theo tiếng Việt. */
export function distinctValues<T>(rows: readonly T[], value: (row: T) => string): string[] {
  return [...new Set(rows.map(value).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'vi'))
}
