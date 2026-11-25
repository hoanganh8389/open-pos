import { useMemo, useState } from 'react'
import { useSalesReportSource } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { Empty, PageShell } from '@/shared/ui/page'
import { DAILY_COLUMNS } from './columns'
import { BranchTag, GroupPicker, MonthYearSelect } from './filters'
import { exportGrid, useGridFilter } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { dailyRows, inGroups, lineRows, monthRange } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Doanh số theo ngày giống POS cũ (pos-daily-sales-report.php + TGS_POS_Category_Sales_Service::daily_report): chọn tháng / năm,
// mỗi ngày của tháng một dòng (tháng đang chạy tới hôm nay) — số lượng (trả trừ), doanh thu (trả âm), tỉ trọng doanh thu ngày
// trên cả tháng; lọc danh mục (mã nhóm hàng, chưa chọn = tất cả); lọc từng cột; Xuất Excel.

export default function DailySalesPage() {
  const today = localBusinessDate()
  const thisYear = Number(today.slice(0, 4))
  const [period, setPeriod] = useState({ month: Number(today.slice(5, 7)), year: thisYear })
  const [selected, setSelected] = useState<Set<string>>(new Set())
  const { ctx, groups, branchLabel } = useReportCtx()
  const range = useMemo(() => monthRange(period.year, period.month, today), [period, today])
  // Tháng chưa tới: không có ngày nào — nguồn vẫn gọi với hôm nay cho hook ổn định, bảng không hiện.
  const src = useSalesReportSource(range ?? { from: today, to: today })
  const all = useMemo(
    () => (range ? dailyRows(lineRows(src.orders ?? [], src.returns ?? [], 'all', ctx).filter(inGroups(selected)), range.from, range.to) : []),
    [src.orders, src.returns, ctx, selected, range],
  )
  const grid = useGridFilter(all, DAILY_COLUMNS)
  const stamp = `${period.year}-${String(period.month).padStart(2, '0')}`

  return (
    <PageShell
      title="Doanh số theo ngày"
      actions={
        <ReportActions
          fetching={src.fetching}
          onRefresh={src.refetch}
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
      <GroupPicker groups={groups} selected={selected} onChange={setSelected} />
      {range ? (
        <ReportBody ready={src.ready} error={src.error} truncated={src.truncated} onRetry={src.refetch}>
          <ReportGrid columns={DAILY_COLUMNS} rows={grid.shown} total={all.length} filters={grid.filters} onFilter={grid.setFilter} countLabel="ngày" />
        </ReportBody>
      ) : (
        <Empty>Tháng chưa tới, chưa có số liệu.</Empty>
      )}
    </PageShell>
  )
}
