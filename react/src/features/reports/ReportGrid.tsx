import type { ReactNode } from 'react'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import type { ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cellText, fmt, footerValue, isNumeric, type GridColumn } from './grid'

// Bảng lưới chung của các báo cáo bán hàng (POS cũ: pos-smart-grid): STT, hàng lọc dưới tiêu đề, chân bảng cộng các dòng đang lọc.

export function ReportGrid<T extends { key: string }>({
  columns,
  rows,
  total,
  filters,
  onFilter,
  countLabel,
  onRowClick,
}: {
  columns: readonly GridColumn<T>[]
  /** Dòng đang hiện (đã lọc cột). */
  rows: readonly T[]
  /** Số dòng trước khi lọc cột. */
  total: number
  filters: ColumnFilters
  onFilter: (key: string, value: string) => void
  countLabel: string
  onRowClick?: (row: T) => void
}) {
  return (
    <DataTable>
      <TableHeader>
        <TableRow>
          <TableHead className="w-12 text-center">STT</TableHead>
          {columns.map((c) => (
            <TableHead key={c.key} className={cn('whitespace-nowrap', isNumeric(c) && 'text-right')}>
              {c.label}
            </TableHead>
          ))}
        </TableRow>
        <TableRow className="hover:bg-transparent">
          <TableHead />
          {columns.map((c) => (
            <TableHead key={c.key}>
              <ColumnFilterInput label={`Lọc ${c.label.toLowerCase()}`} value={filters[c.key]} onChange={(v) => onFilter(c.key, v)} />
            </TableHead>
          ))}
        </TableRow>
      </TableHeader>
      <TableBody>
        {rows.length === 0 && <EmptyRow colSpan={columns.length + 1}>{total ? 'Không có dòng khớp bộ lọc cột.' : 'Không có dữ liệu.'}</EmptyRow>}
        {rows.map((r, i) => (
          <TableRow key={r.key} className={cn(onRowClick && 'cursor-pointer')} onClick={onRowClick ? () => onRowClick(r) : undefined}>
            <TableCell className="text-center">{i + 1}</TableCell>
            {columns.map((c) => {
              const text = cellText(c, r)
              const v = c.value(r)
              return (
                <TableCell
                  key={c.key}
                  className={cn('whitespace-nowrap', isNumeric(c) && 'text-right', c.mono && 'font-mono', typeof v === 'number' && v < 0 && 'text-destructive')}
                >
                  {text}
                </TableCell>
              )
            })}
          </TableRow>
        ))}
      </TableBody>
      <TableFooter>
        <TableRow>
          <TableCell />
          {columns.map((c, i) => {
            const v = footerValue(c, rows)
            return (
              <TableCell key={c.key} className={cn('whitespace-nowrap', isNumeric(c) && 'text-right')} data-testid={`tong-${c.key}`}>
                {v === null ? (i === 0 ? `${rows.length.toLocaleString('vi-VN')} ${countLabel}` : '') : fmt(c.kind, v)}
              </TableCell>
            )
          })}
        </TableRow>
      </TableFooter>
    </DataTable>
  )
}

/** Nút Làm mới + Xuất Excel ở đầu màn báo cáo. */
export function ReportActions({ onRefresh, onExport, fetching }: { onRefresh: () => void; onExport: () => void; fetching?: boolean }) {
  return (
    <>
      <RefreshButton fetching={fetching} onClick={onRefresh} />
      <ExportButton onClick={onExport} />
    </>
  )
}

/** Trạng thái tải: đang tải / lỗi / chưa tải hết; có số liệu thì hiện nội dung. */
export function ReportBody({
  ready,
  error,
  truncated,
  onRetry,
  children,
}: {
  ready: boolean
  error: unknown
  truncated: boolean
  onRetry?: () => void
  children: ReactNode
}) {
  return (
    <PageState ready={ready} error={error} errorTitle="Không tải được số liệu báo cáo" onRetry={onRetry} loadingText="Đang tải số liệu…">
      {truncated && <p className="text-sm text-destructive">Khoảng ngày có quá nhiều đơn, chưa tải hết. Thu hẹp khoảng ngày để số liệu đủ.</p>}
      {children}
    </PageState>
  )
}
