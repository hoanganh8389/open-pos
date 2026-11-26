import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { downloadXlsx, fileStamp, type SheetCell } from '@/shared/excel'
import { filterByColumns, type ColumnFilters, type FilterColumn } from '@/shared/table/columnFilter'
import { REPORT_EXPORT_MAX } from '@/api/hooks/reports'
import { percent } from './salesFacts'

// Bảng lưới chung của các báo cáo bán hàng (POS cũ: bảng pos-smart-grid — STT, lọc từng cột ở hàng dưới tiêu đề, chân bảng cộng,
// Xuất Excel): khai báo cột, định dạng số, lọc, bảng Excel. NT-BH-043: số do máy chủ gom và chia trang; lọc cột lọc trên trang đang
// xem; chân bảng lấy tổng của cả khoảng lọc ở meta.sums (đang lọc cột thì cộng các dòng khớp trên trang).

export type GridColumn<T> = {
  key: string
  label: string
  value: (row: T) => string | number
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

/** Lọc theo cột trên các dòng của trang đang xem. */
export function useGridFilter<T>(rows: readonly T[], columns: readonly GridColumn<T>[]) {
  const [filters, setFilters] = useState<ColumnFilters>({})
  const filterCols = useMemo<FilterColumn<T>[]>(
    () => columns.map((c) => ({ key: c.key, value: c.value, kind: isNumeric(c) ? 'number' : 'text' })),
    [columns],
  )
  const shown = useMemo(() => filterByColumns(rows, filterCols, filters), [rows, filterCols, filters])
  const filtering = Object.values(filters).some((v) => v.trim() !== '')
  return { shown, filters, filtering, setFilter: (key: string, value: string) => setFilters((f) => ({ ...f, [key]: value })) }
}

/** Bảng Excel: STT + các cột, dòng tổng cuối (cộng mọi dòng đã tải — Xuất Excel tải đủ các trang của khoảng lọc). */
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


/**
 * Xuất Excel của báo cáo chia trang: tải lại MỌI trang của khoảng lọc từ máy chủ (tới 20.000 dòng — quá thì báo thu hẹp khoảng ngày,
 * không xuất thiếu), áp bộ lọc cột đang gõ, rồi ghi tệp. `busy` khoá nút trong lúc tải.
 */
export function useReportExport() {
  const [busy, setBusy] = useState(false)
  const run = async <T,>(opts: {
    load: () => Promise<{ items: T[]; total: number; tooMany: boolean }>
    fileBase: string
    sheetName: string
    columns: readonly GridColumn<T>[]
    filters: ColumnFilters
    countLabel: string
  }) => {
    setBusy(true)
    try {
      const r = await opts.load()
      if (r.tooMany) {
        toast.error(`Khoảng lọc có ${r.total.toLocaleString('vi-VN')} dòng, Xuất Excel tối đa ${REPORT_EXPORT_MAX.toLocaleString('vi-VN')} dòng. Thu hẹp khoảng ngày rồi xuất lại.`)
        return
      }
      const cols: FilterColumn<T>[] = opts.columns.map((c) => ({ key: c.key, value: c.value, kind: isNumeric(c) ? 'number' : 'text' }))
      await exportGrid(opts.fileBase, opts.sheetName, opts.columns, filterByColumns(r.items, cols, opts.filters), opts.countLabel)
    } catch {
      toast.error('Không tải được số liệu để xuất Excel. Thử lại.')
    } finally {
      setBusy(false)
    }
  }
  return { busy, run }
}
