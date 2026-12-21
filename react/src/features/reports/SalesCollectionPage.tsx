import { useMemo, useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { fetchReportAll, REPORT_PATHS, useCollections } from '@/api/hooks/reports'
import type { CollectionRow } from '@/api/types'
import { Button } from '@/components/ui/button'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, PageShell } from '@/shared/ui/page'
import { COLLECTION_COLUMNS } from './columns'
import { BranchTag, RangeHint } from './filters'
import { DataGrid } from '@/shared/table/DataGrid'
import { useGridFilter } from '@/shared/table/grid'
import { useReportExport } from './grid'
import { ReportActions, ReportBody } from './ReportGrid'
import { rangeProblem } from './salesFacts'
import { useReportCtx } from './useReportCtx'
import { useLinkedDateRange } from '@/shared/ui/useLinkedDateRange'

// Báo cáo thu tiền bán hàng giống POS cũ (pos-sales-collection-report.php): một dòng một khoản thu tiền như bút toán thu tiền của sổ
// (bỏ phần đối trừ của đổi hàng và phần ghi nợ); lọc ngày (tối đa 92 ngày), lọc hình thức (bấm ô tổng theo hình thức); lọc từng cột
// trên trang đang xem; chân bảng = tổng cả khoảng lọc; Xuất Excel tải đủ các trang; bấm dòng xem đơn. Lý do thu: tiền mặt TBHTM, còn
// lại TTBHK. NT-BH-043: số gom ở máy chủ (pos.report.collections) — có Số phiếu thu tiền (mã tham chiếu thanh toán, không có thì số
// đơn — như sổ), Ngân hàng (tài khoản ngân hàng khai ở hình thức), User tạo PTT (thu ngân lập đơn). Bỏ "Mã HTsoft" (Q4).

type MethodSum = { method: string; name: string; amount: number }

export default function SalesCollectionPage() {
  const today = localBusinessDate()
  const [range, setRange] = useLinkedDateRange({ from: today, to: today })
  const [method, setMethod] = useState('')
  const [page, setPage] = useState(1)
  const [open, setOpen] = useState<string | null>(null)
  const { branchLabel } = useReportCtx()
  const problem = rangeProblem(range.from, range.to)
  const src = useCollections({ ...range, method, page }, !problem)
  // Tổng theo mọi hình thức của khoảng ngày (trang 1 không lọc hình thức — trùng khoá với bảng khi chưa lọc nên không gọi thêm).
  const allMethods = useCollections({ ...range, page: 1 }, !problem)
  const byMethod = (allMethods.data?.meta.sums?.byMethod ?? []) as MethodSum[]
  const rows = useMemo(() => src.data?.items ?? [], [src.data])
  const meta = src.data?.meta
  const grid = useGridFilter(rows, COLLECTION_COLUMNS)
  const exporter = useReportExport()
  const pick = (m: string) => {
    setMethod(m)
    setPage(1)
  }

  return (
    <PageShell
      title="Báo cáo thu tiền bán hàng"
      actions={
        <ReportActions
          fetching={src.isFetching}
          exporting={exporter.busy}
          onRefresh={() => {
            void src.refetch()
            void allMethods.refetch()
          }}
          onExport={() =>
            void exporter.run({
              load: () => fetchReportAll<CollectionRow>(REPORT_PATHS.collections, { ...range, method }),
              fileBase: `bao-cao-thu-tien-ban-hang-${range.from}-${range.to}`,
              sheetName: 'Thu tiền bán hàng',
              columns: COLLECTION_COLUMNS,
              filters: grid.filters,
              sort: grid.sort,
              countLabel: 'lần thu',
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
              pick('')
            }}
          />
          <RangeHint message={problem} />
          <BranchTag label={branchLabel} />
        </>
      }
    >
      {!problem && byMethod.length > 0 && (
        <div role="group" aria-label="Tổng theo hình thức" className="flex flex-wrap items-center gap-1 text-sm">
          <Button size="xs" variant={method ? 'outline' : 'default'} aria-pressed={!method} onClick={() => pick('')}>
            Mọi hình thức
          </Button>
          {byMethod.map((m) => (
            <Button key={m.method} size="xs" variant={method === m.method ? 'default' : 'outline'} aria-pressed={method === m.method} onClick={() => pick(m.method)}>
              {m.name}: {formatVnd(m.amount)}
            </Button>
          ))}
        </div>
      )}
      <ReportBody ready={!!src.data} error={src.error} rangeError={problem} onRetry={() => void src.refetch()}>
        <DataGrid
          columns={COLLECTION_COLUMNS}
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
          countLabel="lần thu"
          onRowClick={(r) => setOpen(r.orderId)}
        />
      </ReportBody>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
