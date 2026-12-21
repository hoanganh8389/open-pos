import { useMemo, useState } from 'react'
import { fetchReportAll, REPORT_PATHS, useSalesSummary } from '@/api/hooks/reports'
import type { SalesSummaryRow } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, PageShell } from '@/shared/ui/page'
import { SUMMARY_COLUMNS } from './columns'
import { BranchTag, KindSelect, RangeHint, SearchBox } from './filters'
import { DataGrid } from '@/shared/table/DataGrid'
import { useGridFilter } from '@/shared/table/grid'
import { useReportExport } from './grid'
import { ReportActions, ReportBody } from './ReportGrid'
import { rangeProblem, type ReportKind } from './salesFacts'
import { useReportCtx } from './useReportCtx'
import { useLinkedDateRange } from '@/shared/ui/useLinkedDateRange'

// Tổng hợp bán hàng giống POS cũ (pos-sales-summary.php → partials/pos-bctk-sales-report.php, report_type 'sales_summary'): một
// dòng một phiếu bán / phiếu trả; lọc ngày (tối đa 92 ngày) + Loại báo cáo + ô tìm (phiếu, khách), chi nhánh đang mở; lọc từng cột
// trên trang đang xem; chân bảng = tổng cả khoảng lọc (Tổng tiền, Doanh thu, Đã trả, Còn nợ); Xuất Excel tải đủ các trang; bấm dòng
// xem chi tiết đơn. NT-BH-043: số gom ở máy chủ (pos.report.sales-summary) — có Thêm quà thủ công, Nhân viên, Mã NV, Ghi chú phiếu.
// Còn thiếu so với POS cũ: Mã KH (máy chủ chưa trả).

export default function SalesSummaryPage() {
  const today = localBusinessDate()
  const [range, setRange] = useLinkedDateRange({ from: today, to: today })
  const [kind, setKind] = useState<ReportKind>('sale')
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState<string | null>(null)
  const { branchLabel } = useReportCtx()
  const problem = rangeProblem(range.from, range.to)
  const src = useSalesSummary({ ...range, kind, q, page }, !problem)
  const rows = useMemo(() => src.data?.items ?? [], [src.data])
  const meta = src.data?.meta
  const grid = useGridFilter(rows, SUMMARY_COLUMNS)
  const exporter = useReportExport()

  return (
    <PageShell
      title="Tổng hợp bán hàng"
      actions={
        <ReportActions
          fetching={src.isFetching}
          exporting={exporter.busy}
          onRefresh={() => void src.refetch()}
          onExport={() =>
            void exporter.run({
              load: () => fetchReportAll<SalesSummaryRow>(REPORT_PATHS.summary, { ...range, kind, q }),
              fileBase: `tong-hop-ban-hang-${range.from}-${range.to}`,
              sheetName: 'Tổng hợp bán hàng',
              columns: SUMMARY_COLUMNS,
              filters: grid.filters,
              sort: grid.sort,
              countLabel: 'phiếu',
            })
          }
        />
      }
      filters={
        <>
          <DateRange
            from={range.from}
            to={range.to}
            onChange={(from, to) => {
              setRange({ from, to })
              setPage(1)
            }}
          />
          <RangeHint message={problem} />
          <KindSelect
            value={kind}
            onChange={(k) => {
              setKind(k)
              setPage(1)
            }}
          />
          <SearchBox
            placeholder="Số phiếu, tên / SĐT khách..."
            onSearch={(text) => {
              setQ(text)
              setPage(1)
            }}
          />
          <BranchTag label={branchLabel} />
        </>
      }
    >
      <ReportBody ready={!!src.data} error={src.error} rangeError={problem} onRetry={() => void src.refetch()}>
        <DataGrid
          columns={SUMMARY_COLUMNS}
          rows={grid.shown}
          pageRows={rows.length}
          total={meta?.total ?? rows.length}
          sums={meta?.sums}
          filtering={grid.filtering}
          page={page}
          pageSize={meta?.pageSize ?? 0}
          onPage={setPage}
          fetching={src.isFetching}
          filters={grid.filters}
          onFilter={grid.setFilter}
          sort={grid.sort}
          onSort={grid.onSort}
          countLabel="phiếu"
          onRowClick={(r) => setOpen(r.orderId)}
        />
      </ReportBody>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
