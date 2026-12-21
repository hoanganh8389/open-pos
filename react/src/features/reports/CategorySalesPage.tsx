import { useMemo, useState } from 'react'
import { useCategorySales } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { DateRange, PageShell, Select } from '@/shared/ui/page'
import { CATEGORY_COLUMNS } from './columns'
import { ReportSplitLayout } from '@/shared/ui/reportLayout'
import { BranchTag, CategorySidebar, RangeHint } from './filters'
import { DataGrid } from '@/shared/table/DataGrid'
import { useGridFilter } from '@/shared/table/grid'
import { exportGrid } from './grid'
import { ReportActions, ReportBody } from './ReportGrid'
import { groupsParam, rangeProblem } from './salesFacts'
import { useReportCtx } from './useReportCtx'
import { useLinkedDateRange } from '@/shared/ui/useLinkedDateRange'

// Bán hàng theo danh mục giống POS cũ (pos-category-sales-report.php + class-tgs-pos-category-sales-service.php): gom theo mã hàng
// các dòng bán và trả (trả trừ số lượng, doanh thu âm) trong khoảng ngày (tối đa 92 ngày), thuộc các danh mục đã chọn (chưa chọn =
// tất cả); Kiểu hiển thị: tất cả / số lượng / doanh thu; lọc từng cột; Xuất Excel. NT-BH-043: máy chủ gom (pos.report.by-category,
// không chia trang — số dòng = số mã hàng); danh mục là cây nhóm hàng của kế toán, chọn nhóm cha lấy cả nhóm con; cột Nhóm hiện đường
// cây "Sữa / Sữa bột". Danh mục ở cột trái (ReportSplitLayout), bảng cột phải.

type Display = 'all' | 'qty' | 'revenue'
const DISPLAY_LABEL: Record<Display, string> = { all: 'Hiển thị tất cả', qty: 'Hiển thị số lượng', revenue: 'Hiển thị doanh thu' }

export default function CategorySalesPage() {
  const today = localBusinessDate()
  const [range, setRange] = useLinkedDateRange({ from: today, to: today })
  const [display, setDisplay] = useState<Display>('all')
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const { branchLabel } = useReportCtx()
  const problem = rangeProblem(range.from, range.to)
  // Kiểu hiển thị chỉ ẩn cột (máy chủ trả số như nhau) nên không gửi `view`, đổi kiểu không gọi lại.
  const src = useCategorySales({ ...range, groups: groupsParam(selected) }, !problem)
  const rows = useMemo(() => src.data?.items ?? [], [src.data])
  const meta = src.data?.meta
  const columns = useMemo(
    () => CATEGORY_COLUMNS.filter((c) => (display === 'qty' ? c.key !== 'revenue' : display === 'revenue' ? c.key !== 'qty' : true)),
    [display],
  )
  const grid = useGridFilter(rows, columns)

  return (
    <PageShell
      title="Bán hàng theo danh mục"
      actions={
        <ReportActions
          fetching={src.isFetching}
          onRefresh={() => void src.refetch()}
          // Không chia trang: các dòng đã có đủ trên máy (đã lọc cột) — xuất thẳng.
          onExport={() => void exportGrid(`bao-cao-ban-hang-theo-danh-muc-${range.from}-${range.to}`, 'Theo danh mục', columns, grid.shown, 'mặt hàng')}
        />
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <RangeHint message={problem} />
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
      <ReportSplitLayout sidebar={<CategorySidebar groups={meta?.groups ?? []} loading={!src.data} selected={selected} onChange={setSelected} />}>
        <ReportBody ready={!!src.data} error={src.error} rangeError={problem} onRetry={() => void src.refetch()}>
          <DataGrid
            columns={columns}
            rows={grid.shown}
            pageRows={rows.length}
            total={meta?.total ?? rows.length}
            sums={meta?.sums}
            filtering={grid.filtering}
            filters={grid.filters}
            onFilter={grid.setFilter}
            sort={grid.sort}
            onSort={grid.onSort}
            countLabel="mặt hàng"
          />
        </ReportBody>
      </ReportSplitLayout>
    </PageShell>
  )
}
