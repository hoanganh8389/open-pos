import type { ReactNode } from 'react'
import { FileSpreadsheet, RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import type { ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { Empty } from '@/shared/ui/page'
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
    <div className="overflow-auto rounded-lg border bg-card">
      <Table className="text-dense">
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
          {rows.length === 0 && (
            <TableRow>
              <TableCell colSpan={columns.length + 1} className="py-6 text-center text-muted-foreground">
                {total ? 'Không có dòng khớp bộ lọc cột.' : 'Không có dữ liệu.'}
              </TableCell>
            </TableRow>
          )}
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
      </Table>
    </div>
  )
}

/** Nút Làm mới + Xuất Excel ở đầu màn báo cáo. */
export function ReportActions({ onRefresh, onExport, fetching }: { onRefresh: () => void; onExport: () => void; fetching?: boolean }) {
  return (
    <>
      <Button size="sm" variant="outline" onClick={onRefresh} disabled={fetching}>
        <RefreshCw className={cn(fetching && 'animate-spin')} /> Làm mới
      </Button>
      <Button size="sm" variant="outline" onClick={onExport}>
        <FileSpreadsheet /> Xuất Excel
      </Button>
    </>
  )
}

/** Trạng thái tải: đang tải / lỗi / chưa tải hết; có số liệu thì hiện nội dung. */
export function ReportBody({ ready, error, truncated, children }: { ready: boolean; error: unknown; truncated: boolean; children: ReactNode }) {
  if (error && !ready) return <Empty>{error instanceof Error && error.message ? error.message : 'Không tải được số liệu.'}</Empty>
  if (!ready) return <Empty>Đang tải…</Empty>
  return (
    <>
      {truncated && <p className="text-sm text-destructive">Khoảng ngày có quá nhiều đơn, chưa tải hết. Thu hẹp khoảng ngày để số liệu đủ.</p>}
      {children}
    </>
  )
}
