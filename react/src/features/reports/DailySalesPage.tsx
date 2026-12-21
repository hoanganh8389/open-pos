import { useMemo, useState } from 'react'
import { useDailySalesRange, useItemGroups } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { DateRange, PageShell } from '@/shared/ui/page'
import { DAILY_COLUMNS } from './columns'
import { ReportSplitLayout } from '@/shared/ui/reportLayout'
import { BranchTag, CategorySidebar, QuickRangeButtons, RangeHint } from './filters'
import { DataGrid } from '@/shared/table/DataGrid'
import { useGridFilter } from '@/shared/table/grid'
import { exportGrid } from './grid'
import { ReportActions, ReportBody } from './ReportGrid'
import { groupsParam, quickRange, rangeProblem } from './salesFacts'
import { useReportCtx } from './useReportCtx'
import { useLinkedDateRange } from '@/shared/ui/useLinkedDateRange'

// Doanh số theo ngày (pos-daily-sales-report.php + TGS_POS_Category_Sales_Service::daily_report): lọc khoảng Từ ngày – Đến ngày
// (mặc định đầu tháng này → hôm nay, tối đa 92 ngày) + nút nhanh Hôm nay / 7 ngày / Tháng này / Tháng trước; mỗi ngày trong khoảng
// một dòng (tới hôm nay) — số lượng (trả trừ), doanh thu (trả âm), tỉ trọng doanh thu ngày trên cả khoảng; danh mục ở cột trái (cây
// nhóm hàng, chọn cha lấy cả con; chưa chọn = tất cả); lọc từng cột; Xuất Excel. NT-BH-043: máy chủ gom theo tháng
// (pos.report.daily) — màn gọi từng tháng mà khoảng đi qua rồi ghép (api/hooks/reports.ts useDailySalesRange).

export default function DailySalesPage() {
  const today = localBusinessDate()
  const [range, setRange] = useLinkedDateRange(quickRange('thisMonth', today))
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const { branchLabel } = useReportCtx()
  const problem = rangeProblem(range.from, range.to)
  const src = useDailySalesRange({ ...range, groups: groupsParam(selected) }, !problem)
  const groups = useItemGroups(today)
  const rows = useMemo(() => src.data?.items ?? [], [src.data])
  const meta = src.data?.meta
  const grid = useGridFilter(rows, DAILY_COLUMNS)
  const setDates = (from: string, to: string) => setRange({ from, to })

  return (
    <PageShell
      title="Doanh số theo ngày"
      actions={
        <ReportActions
          fetching={src.isFetching}
          onRefresh={() => void src.refetch()}
          onExport={() => void exportGrid(`bao-cao-doanh-so-theo-ngay-${range.from}-${range.to}`, 'Doanh số theo ngày', DAILY_COLUMNS, grid.shown, 'ngày')}
        />
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} onChange={setDates} />
          <QuickRangeButtons from={range.from} to={range.to} today={today} onChange={setDates} />
          <RangeHint message={problem} />
          <BranchTag label={branchLabel} />
        </>
      }
    >
      <ReportSplitLayout sidebar={<CategorySidebar groups={groups.data ?? []} loading={groups.isLoading} selected={selected} onChange={setSelected} />}>
        <ReportBody ready={!!src.data} error={src.error} rangeError={problem} onRetry={() => void src.refetch()}>
          <DataGrid
            columns={DAILY_COLUMNS}
            rows={grid.shown}
            pageRows={rows.length}
            total={rows.length}
            sums={meta?.sums}
            filtering={grid.filtering}
            filters={grid.filters}
            onFilter={grid.setFilter}
            sort={grid.sort}
            onSort={grid.onSort}
            countLabel="ngày"
          />
        </ReportBody>
      </ReportSplitLayout>
    </PageShell>
  )
}
