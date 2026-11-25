import { useMemo, useState } from 'react'
import { useSalesReportSource } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, PageShell } from '@/shared/ui/page'
import { BranchTag, KindSelect } from './filters'
import { SALES_COLUMNS } from './columns'
import { exportGrid, useGridFilter } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { lineRows, type ReportKind } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Báo cáo bán hàng giống POS cũ (pos-sales-report.php → partials/pos-bctk-sales-report.php, report_type 'sales'): một dòng một
// mặt hàng của phiếu bán / phiếu trả; lọc ngày + Loại báo cáo (Bán hàng / Trả hàng / Tất cả), chi nhánh = chi nhánh đang mở; lọc
// từng cột, chân bảng cộng SL, Thành tiền, Doanh thu, Thuế, Trước thuế; Xuất Excel; bấm dòng xem chi tiết đơn.
// Số liệu: đơn + phiếu hoàn của module pos kế toán. Bỏ so với POS cũ (module chưa có số liệu): Giá vốn, Nhân viên, Mã NV, Số lô,
// Hạn dùng, nút "Trợ giúp đối soát" HTsoft.

export default function SalesReportPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [kind, setKind] = useState<ReportKind>('sale')
  const [open, setOpen] = useState<string | null>(null)
  const { ctx, branchLabel } = useReportCtx()
  const src = useSalesReportSource(range)
  const all = useMemo(() => lineRows(src.orders ?? [], src.returns ?? [], kind, ctx), [src.orders, src.returns, kind, ctx])
  const grid = useGridFilter(all, SALES_COLUMNS)

  return (
    <PageShell
      title="Báo cáo bán hàng"
      actions={
        <ReportActions
          fetching={src.fetching}
          onRefresh={src.refetch}
          onExport={() => void exportGrid(`bao-cao-ban-hang-${range.from}-${range.to}`, 'Báo cáo bán hàng', SALES_COLUMNS, grid.shown, 'dòng hàng')}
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
          columns={SALES_COLUMNS}
          rows={grid.shown}
          total={all.length}
          filters={grid.filters}
          onFilter={grid.setFilter}
          countLabel="dòng hàng"
          onRowClick={(r) => setOpen(r.orderId)}
        />
      </ReportBody>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
