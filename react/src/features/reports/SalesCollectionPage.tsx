import { useMemo, useState } from 'react'
import { useSalesReportSource } from '@/api/hooks/reports'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, PageShell } from '@/shared/ui/page'
import { COLLECTION_COLUMNS } from './columns'
import { BranchTag } from './filters'
import { exportGrid, useGridFilter } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { collectionRows } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Báo cáo thu tiền bán hàng giống POS cũ (pos-sales-collection-report.php): một dòng một lần thu tiền của đơn bán (mỗi hình thức
// thanh toán đã thu một dòng; bán ghi nợ chưa thu thì không có dòng); lọc ngày; lọc từng cột; Xuất Excel; bấm dòng xem đơn.
// Lý do thu như POS cũ: tiền mặt TBHTM, hình thức khác TTBHK. Bỏ so với POS cũ (phiếu thu do kế toán lập, module pos chưa trả):
// Số phiếu thu tiền, Mã HTsoft, Ngân hàng, User tạo PTT.

export default function SalesCollectionPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [open, setOpen] = useState<string | null>(null)
  const { ctx, branchCode, branchLabel } = useReportCtx()
  const src = useSalesReportSource(range)
  const all = useMemo(() => collectionRows(src.orders ?? [], { ...ctx, branchCode }), [src.orders, ctx, branchCode])
  const grid = useGridFilter(all, COLLECTION_COLUMNS)

  return (
    <PageShell
      title="Báo cáo thu tiền bán hàng"
      actions={
        <ReportActions
          fetching={src.fetching}
          onRefresh={src.refetch}
          onExport={() =>
            void exportGrid(`bao-cao-thu-tien-ban-hang-${range.from}-${range.to}`, 'Thu tiền bán hàng', COLLECTION_COLUMNS, grid.shown, 'lần thu')
          }
        />
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <BranchTag label={branchLabel} />
        </>
      }
    >
      <ReportBody ready={src.ready} error={src.error} truncated={src.truncated} onRetry={src.refetch}>
        <ReportGrid
          columns={COLLECTION_COLUMNS}
          rows={grid.shown}
          total={all.length}
          filters={grid.filters}
          onFilter={grid.setFilter}
          countLabel="lần thu"
          onRowClick={(r) => setOpen(r.orderId)}
        />
      </ReportBody>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
