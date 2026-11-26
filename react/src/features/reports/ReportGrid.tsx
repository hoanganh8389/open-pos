import type { ReactNode } from 'react'
import { ChevronLeft, ChevronRight } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import type { ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cellText, fmt, footerValue, isNumeric, type GridColumn } from './grid'

// Bảng lưới chung của các báo cáo bán hàng (POS cũ: pos-smart-grid): STT, hàng lọc dưới tiêu đề, chân bảng tổng.
// NT-BH-043: máy chủ chia trang (500 dòng / trang) — STT nối tiếp qua các trang; chân bảng = tổng của CẢ khoảng lọc (meta.sums);
// đang lọc cột (chỉ lọc trên trang đang xem) thì chân bảng cộng các dòng khớp trên trang và ghi rõ.

export function ReportGrid<T extends { key: string }>({
  columns,
  rows,
  pageRows,
  total,
  sums,
  filtering = false,
  page = 1,
  pageSize = 0,
  onPage,
  fetching,
  filters,
  onFilter,
  countLabel,
  onRowClick,
}: {
  columns: readonly GridColumn<T>[]
  /** Dòng đang hiện (trang đang xem, đã lọc cột). */
  rows: readonly T[]
  /** Số dòng của trang đang xem trước khi lọc cột. */
  pageRows: number
  /** Tổng số dòng của cả khoảng lọc (meta.total). */
  total: number
  /** Tổng của cả khoảng lọc do máy chủ tính (meta.sums). */
  sums?: Readonly<Record<string, unknown>>
  /** Đang gõ ô lọc cột. */
  filtering?: boolean
  page?: number
  /** 0 = không chia trang. */
  pageSize?: number
  onPage?: (page: number) => void
  fetching?: boolean
  filters: ColumnFilters
  onFilter: (key: string, value: string) => void
  countLabel: string
  onRowClick?: (row: T) => void
}) {
  const offset = pageSize ? (page - 1) * pageSize : 0
  const pages = pageSize ? Math.max(1, Math.ceil(total / pageSize)) : 1
  const footSums = filtering ? undefined : sums
  const footLabel = filtering
    ? `${rows.length.toLocaleString('vi-VN')} ${countLabel} khớp lọc cột (trang này)`
    : `${total.toLocaleString('vi-VN')} ${countLabel}`
  return (
    <div className="flex flex-col gap-2">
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
          {rows.length === 0 && <EmptyRow colSpan={columns.length + 1}>{pageRows ? 'Không có dòng khớp bộ lọc cột.' : 'Không có dữ liệu.'}</EmptyRow>}
          {rows.map((r, i) => (
            <TableRow key={r.key} className={cn(onRowClick && 'cursor-pointer')} onClick={onRowClick ? () => onRowClick(r) : undefined}>
              <TableCell className="text-center">{offset + i + 1}</TableCell>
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
              const v = footerValue(c, rows, footSums)
              return (
                <TableCell key={c.key} className={cn('whitespace-nowrap', isNumeric(c) && 'text-right')} data-testid={`tong-${c.key}`}>
                  {v === null ? (i === 0 ? footLabel : '') : fmt(c.kind, v)}
                </TableCell>
              )
            })}
          </TableRow>
        </TableFooter>
      </DataTable>
      {pages > 1 && onPage && (
        <nav aria-label="Phân trang" className="flex items-center justify-end gap-1 text-sm">
          <span className="mr-2 text-muted-foreground">
            Dòng {(offset + 1).toLocaleString('vi-VN')}–{Math.min(offset + pageRows, total).toLocaleString('vi-VN')} / {total.toLocaleString('vi-VN')}
          </span>
          <Button size="icon-xs" variant="outline" aria-label="Trang trước" disabled={fetching || page <= 1} onClick={() => onPage(page - 1)}>
            <ChevronLeft />
          </Button>
          <span className="px-1">
            Trang <strong>{page}</strong> / {pages}
          </span>
          <Button size="icon-xs" variant="outline" aria-label="Trang sau" disabled={fetching || page >= pages} onClick={() => onPage(page + 1)}>
            <ChevronRight />
          </Button>
        </nav>
      )}
    </div>
  )
}

/** Nút Làm mới + Xuất Excel ở đầu màn báo cáo. */
export function ReportActions({ onRefresh, onExport, fetching, exporting }: { onRefresh: () => void; onExport: () => void; fetching?: boolean; exporting?: boolean }) {
  return (
    <>
      <RefreshButton fetching={fetching} onClick={onRefresh} />
      <ExportButton onClick={onExport} busy={exporting} />
    </>
  )
}

/** Trạng thái: khoảng ngày sai (báo, không gọi máy chủ) / đang tải / lỗi; có số liệu thì hiện nội dung. */
export function ReportBody({
  ready,
  error,
  rangeError,
  onRetry,
  children,
}: {
  ready: boolean
  error: unknown
  /** Câu báo khoảng ngày sai (vd quá 92 ngày) — có thì không hiện bảng. */
  rangeError?: string | null
  onRetry?: () => void
  children: ReactNode
}) {
  if (rangeError) {
    return (
      <p role="alert" className="rounded-lg border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm text-destructive">
        {rangeError}
      </p>
    )
  }
  return (
    <PageState ready={ready} error={error} errorTitle="Không tải được số liệu báo cáo" onRetry={onRetry} loadingText="Đang tải số liệu…">
      {children}
    </PageState>
  )
}
