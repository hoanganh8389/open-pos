import { useMemo, useState } from 'react'
import { useSalesReportSource } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, PageShell } from '@/shared/ui/page'
import { SUMMARY_COLUMNS } from './columns'
import { BranchTag, KindSelect } from './filters'
import { exportGrid, useGridFilter } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { summaryRows, type ReportKind } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Tổng hợp bán hàng giống POS cũ (pos-sales-summary.php → partials/pos-bctk-sales-report.php, report_type 'sales_summary'): một
// dòng một phiếu bán / phiếu trả; lọc ngày + Loại báo cáo, chi nhánh đang mở; lọc từng cột, chân bảng cộng Tổng tiền, Doanh thu,
// Đã trả, Còn nợ; Xuất Excel; bấm dòng xem chi tiết đơn. Đã trả / Còn nợ tính từ hình thức thanh toán của đơn (Ghi nợ = chưa trả),
// như màn Đơn hàng. Bỏ so với POS cũ (module chưa có số liệu): Thêm quà thủ công, Nhân viên, Mã NV, Ghi chú phiếu.

export default function SalesSummaryPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [kind, setKind] = useState<ReportKind>('sale')
  const [open, setOpen] = useState<string | null>(null)
  const { ctx, branchLabel } = useReportCtx()
  const src = useSalesReportSource(range)
  const all = useMemo(() => summaryRows(src.orders ?? [], src.returns ?? [], kind, ctx), [src.orders, src.returns, kind, ctx])
  const grid = useGridFilter(all, SUMMARY_COLUMNS)

  return (
    <PageShell
      title="Tổng hợp bán hàng"
      actions={
        <ReportActions
          fetching={src.fetching}
          onRefresh={src.refetch}
          onExport={() => void exportGrid(`tong-hop-ban-hang-${range.from}-${range.to}`, 'Tổng hợp bán hàng', SUMMARY_COLUMNS, grid.shown, 'phiếu')}
        />
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <KindSelect value={kind} onChange={setKind} />
          <BranchTag label={branchLabel} />
        </>
      }
    >
      <ReportBody ready={src.ready} error={src.error} truncated={src.truncated} onRetry={src.refetch}>
        <ReportGrid
          columns={SUMMARY_COLUMNS}
          rows={grid.shown}
          total={all.length}
          filters={grid.filters}
          onFilter={grid.setFilter}
          countLabel="phiếu"
          onRowClick={(r) => setOpen(r.orderId)}
        />
      </ReportBody>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
