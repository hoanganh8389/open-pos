import { useMemo, useState } from 'react'
import { useSalesReportSource } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { DateRange, PageShell, Select } from '@/shared/ui/page'
import { CATEGORY_COLUMNS } from './columns'
import { BranchTag, GroupPicker } from './filters'
import { exportGrid, useGridFilter } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { categoryRows, inGroups, lineRows } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Bán hàng theo danh mục giống POS cũ (pos-category-sales-report.php + class-tgs-pos-category-sales-service.php): gom theo mã hàng
// các dòng bán và trả (trả trừ số lượng, doanh thu âm) trong khoảng ngày, thuộc các danh mục đã chọn (chưa chọn = tất cả); Kiểu
// hiển thị: tất cả / số lượng / doanh thu; lọc từng cột; Xuất Excel. Danh mục theo mã nhóm hàng (Product.groupCode) — module pos
// chưa có tên / cây danh mục. Thêm cột Nhóm để biết mặt hàng thuộc nhóm nào.

type Display = 'all' | 'qty' | 'revenue'
const DISPLAY_LABEL: Record<Display, string> = { all: 'Hiển thị tất cả', qty: 'Hiển thị số lượng', revenue: 'Hiển thị doanh thu' }

export default function CategorySalesPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [display, setDisplay] = useState<Display>('all')
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const { ctx, groups, branchLabel } = useReportCtx()
  const src = useSalesReportSource(range)
  const all = useMemo(
    () => categoryRows(lineRows(src.orders ?? [], src.returns ?? [], 'all', ctx).filter(inGroups(selected))),
    [src.orders, src.returns, ctx, selected],
  )
  const columns = useMemo(
    () => CATEGORY_COLUMNS.filter((c) => (display === 'qty' ? c.key !== 'revenue' : display === 'revenue' ? c.key !== 'qty' : true)),
    [display],
  )
  const grid = useGridFilter(all, columns)

  return (
    <PageShell
      title="Bán hàng theo danh mục"
      actions={
        <ReportActions
          fetching={src.fetching}
          onRefresh={src.refetch}
          onExport={() => void exportGrid(`bao-cao-ban-hang-theo-danh-muc-${range.from}-${range.to}`, 'Theo danh mục', columns, grid.shown, 'mặt hàng')}
        />
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <Select aria-label="Kiểu hiển thị" value={display} onChange={(e) => setDisplay(e.target.value as Display)}>
            {(Object.keys(DISPLAY_LABEL) as Display[]).map((k) => (
              <option key={k} value={k}>
                {DISPLAY_LABEL[k]}
              </option>
            ))}
          </Select>
          <BranchTag label={branchLabel} />
        </>
      }
    >
      <GroupPicker groups={groups} selected={selected} onChange={setSelected} />
      <ReportBody ready={src.ready} error={src.error} truncated={src.truncated} onRetry={src.refetch}>
        <ReportGrid columns={columns} rows={grid.shown} total={all.length} filters={grid.filters} onFilter={grid.setFilter} countLabel="mặt hàng" />
      </ReportBody>
    </PageShell>
  )
}
