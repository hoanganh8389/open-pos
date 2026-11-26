import { useMemo, useState } from 'react'
import { useDailySales, useItemGroups } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { Empty, PageShell } from '@/shared/ui/page'
import { DAILY_COLUMNS } from './columns'
import { BranchTag, GroupPicker, MonthYearSelect } from './filters'
import { exportGrid, useGridFilter } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { groupsParam, monthRange } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Doanh số theo ngày giống POS cũ (pos-daily-sales-report.php + TGS_POS_Category_Sales_Service::daily_report): chọn tháng / năm,
// mỗi ngày của tháng một dòng (tháng đang chạy tới hôm nay) — số lượng (trả trừ), doanh thu (trả âm), tỉ trọng doanh thu ngày trên
// cả tháng; lọc danh mục (cây nhóm hàng, chọn cha lấy cả con; chưa chọn = tất cả); lọc từng cột; Xuất Excel. NT-BH-043: máy chủ gom
// cả tháng (pos.report.daily) — tháng đông đơn không còn bị cắt ở 5.000 đơn. Theo tháng nên không có trần 92 ngày.

export default function DailySalesPage() {
  const today = localBusinessDate()
  const thisYear = Number(today.slice(0, 4))
  const [period, setPeriod] = useState({ month: Number(today.slice(5, 7)), year: thisYear })
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const { branchLabel } = useReportCtx()
  // Tháng chưa tới: không có ngày nào, không gọi máy chủ.
  const future = !monthRange(period.year, period.month, today)
  const src = useDailySales({ ...period, groups: groupsParam(selected) }, !future)
  const groups = useItemGroups(today)
  const rows = useMemo(() => src.data?.items ?? [], [src.data])
  const meta = src.data?.meta
  const grid = useGridFilter(rows, DAILY_COLUMNS)
  const stamp = `${period.year}-${String(period.month).padStart(2, '0')}`

  return (
    <PageShell
      title="Doanh số theo ngày"
      actions={
        <ReportActions
          fetching={src.isFetching}
          onRefresh={() => void src.refetch()}
          onExport={() => void exportGrid(`bao-cao-doanh-so-theo-ngay-${stamp}`, 'Doanh số theo ngày', DAILY_COLUMNS, grid.shown, 'ngày')}
        />
      }
      filters={
        <>
          <MonthYearSelect month={period.month} year={period.year} thisYear={thisYear} onChange={(month, year) => setPeriod({ month, year })} />
          <BranchTag label={branchLabel} />
        </>
      }
    >
      <GroupPicker groups={groups.data ?? []} loading={groups.isLoading} selected={selected} onChange={setSelected} />
      {future ? (
        <Empty>Tháng chưa tới, chưa có số liệu.</Empty>
      ) : (
        <ReportBody ready={!!src.data} error={src.error} onRetry={() => void src.refetch()}>
          <ReportGrid
            columns={DAILY_COLUMNS}
            rows={grid.shown}
            pageRows={rows.length}
            total={rows.length}
            sums={meta?.sums}
            filtering={grid.filtering}
            filters={grid.filters}
            onFilter={grid.setFilter}
            countLabel="ngày"
          />
        </ReportBody>
      )}
    </PageShell>
  )
}
