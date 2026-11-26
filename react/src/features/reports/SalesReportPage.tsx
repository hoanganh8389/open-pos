import { useMemo, useState } from 'react'
import { fetchReportAll, REPORT_PATHS, useSalesLines } from '@/api/hooks/reports'
import type { SalesLineRow } from '@/api/types'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, PageShell } from '@/shared/ui/page'
import { BranchTag, KindSelect, RangeHint, SearchBox } from './filters'
import { salesColumns } from './columns'
import { useGridFilter, useReportExport } from './grid'
import { ReportActions, ReportBody, ReportGrid } from './ReportGrid'
import { rangeProblem, type ReportKind } from './salesFacts'
import { useReportCtx } from './useReportCtx'

// Báo cáo bán hàng giống POS cũ (pos-sales-report.php → partials/pos-bctk-sales-report.php, report_type 'sales'): một dòng một
// mặt hàng của phiếu bán / phiếu trả; lọc ngày (tối đa 92 ngày) + Loại báo cáo + ô tìm (phiếu, mã / tên hàng, khách), chi nhánh đang
// mở; lọc từng cột trên trang đang xem; chân bảng = tổng cả khoảng lọc; Xuất Excel tải đủ các trang; bấm dòng xem chi tiết đơn.
// NT-BH-043: số gom ở máy chủ (pos.report.sales-lines, 500 dòng / trang). Có Nhân viên / Mã NV (thu ngân lập phiếu), Số lô, Hạn
// dùng, nhóm theo cây; Giá vốn chỉ hiện khi máy chủ trả (người xem có pos:report). Còn thiếu so với POS cũ: Mã KH (máy chủ chưa trả),
// nút "Trợ giúp đối soát" HTsoft.

export default function SalesReportPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [kind, setKind] = useState<ReportKind>('sale')
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState<string | null>(null)
  const { branchLabel } = useReportCtx()
  const problem = rangeProblem(range.from, range.to)
  const filter = { ...range, kind, q, page }
  const src = useSalesLines(filter, !problem)
  const rows = useMemo(() => src.data?.items ?? [], [src.data])
  const meta = src.data?.meta
  const columns = useMemo(() => salesColumns(!!meta?.cost), [meta?.cost])
  const grid = useGridFilter(rows, columns)
  const exporter = useReportExport()
  const missingCost = Number(meta?.sums?.costMissingLines ?? 0)

  return (
    <PageShell
      title="Báo cáo bán hàng"
      note={meta?.cost && missingCost > 0 ? `${missingCost.toLocaleString('vi-VN')} dòng chưa có giá vốn (tháng chưa tính giá vốn hoặc mã chưa có đơn giá) — tổng Giá vốn chỉ cộng dòng đã có.` : undefined}
      actions={
        <ReportActions
          fetching={src.isFetching}
          exporting={exporter.busy}
          onRefresh={() => void src.refetch()}
          onExport={() =>
            void exporter.run({
              load: () => fetchReportAll<SalesLineRow>(REPORT_PATHS.lines, { ...range, kind, q }),
              fileBase: `bao-cao-ban-hang-${range.from}-${range.to}`,
              sheetName: 'Báo cáo bán hàng',
              columns,
              filters: grid.filters,
              countLabel: 'dòng hàng',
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
            placeholder="Phiếu, mã / tên hàng, khách..."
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
        <ReportGrid
          columns={columns}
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
          countLabel="dòng hàng"
          onRowClick={(r) => setOpen(r.orderId)}
        />
      </ReportBody>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
