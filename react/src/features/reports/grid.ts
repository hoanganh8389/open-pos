import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { toast } from 'sonner'
import { downloadXlsx, fileStamp, type SheetCell } from '@/shared/excel'
import type { ColumnFilters } from '@/shared/table/columnFilter'
import { REPORT_EXPORT_MAX } from '@/api/hooks/reports'
import { cellText, fmt, footerValue, gridRows, type GridColumn, type GridSort } from '@/shared/table/grid'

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
  const { busy, run: guard } = useSubmitGuard()
  const run = <T,>(opts: {
    load: () => Promise<{ items: T[]; total: number; tooMany: boolean }>
    fileBase: string
    sheetName: string
    columns: readonly GridColumn<T>[]
    filters: ColumnFilters
    sort: GridSort
    countLabel: string
  }) => guard(async () => {
    try {
      const r = await opts.load()
      if (r.tooMany) {
        toast.error(`Khoảng lọc có ${r.total.toLocaleString('vi-VN')} dòng, Xuất Excel tối đa ${REPORT_EXPORT_MAX.toLocaleString('vi-VN')} dòng. Thu hẹp khoảng ngày rồi xuất lại.`)
        return
      }
      await exportGrid(opts.fileBase, opts.sheetName, opts.columns, gridRows(r.items, opts.columns, opts.filters, opts.sort), opts.countLabel)
    } catch {
      toast.error('Không tải được số liệu để xuất Excel. Thử lại.')
    }
  })
  return { busy, run }
}
