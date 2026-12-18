import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError, api } from '@/api/client'
import type { Order } from '@/api/types'
import { useBootstrap } from '@/application/useBootstrap'
import { useAllReturns } from '@/api/hooks/backoffice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { distinctValues, filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { ColumnFilterInput, ColumnFilterSelect } from '@/shared/table/ColumnFilterInput'
import { GridSortHeader } from '@/shared/table/GridSortHeader'
import { sortRows, useGridSort } from '@/shared/table/grid'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, DateRange, EmptyRow, PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { ReturnDetailDialog } from './ReturnDetailDialog'
import { ReturnDialog } from './ReturnDialog'
import { RETURN_FILTER_COLUMNS, returnRow, returnSheetRows, returnSums, type ReturnRow } from './returnRows'
import { OFFLINE_RETURN, returnErrorMessage } from './returnErrors'

// Lịch sử hoàn hàng giống POS cũ (pos-return-history.php): lọc ngày lấy hết phiếu trong khoảng, rồi lọc từng cột ở hàng dưới
// tiêu đề ngay trên máy; chân bảng cộng các dòng đang lọc; Xuất Excel đúng các dòng đang lọc; bấm dòng xem chi tiết phiếu.
// Hoàn / đổi mới: gõ mã đơn (đơn của shop khác cùng MST chi nhánh cũng được, #22 / NT-BH-030 — server tìm ở các shop cùng MST)
// hoặc mở đơn ở màn Đơn hàng → "Hoàn hàng".

const RETURN_SORT_COLUMNS = RETURN_FILTER_COLUMNS.map(column =>
  column.key === 'created' ? { ...column, value: (row: ReturnRow) => Date.parse(row.ret.createdAt) } : column,
)

export default function ReturnsPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [cols, setCols] = useState<ColumnFilters>({})
  const [detail, setDetail] = useState<ReturnRow | null>(null)
  const [openOrder, setOpenOrder] = useState<string | null>(null)
  const [code, setCode] = useState('')
  const [returning, setReturning] = useState<string | null>(null)
  const { sort, onSort } = useGridSort()
  const lookup = useSubmitGuard()
  const exporting = useSubmitGuard()
  const boot = useBootstrap()
  const list = useAllReturns(range)
  const methods = useMemo(() => boot.data?.paymentMethods ?? [], [boot.data])

  const all = useMemo(() => (list.data?.items ?? []).map((r) => returnRow(r, methods)), [list.data, methods])
  const rows = useMemo(() => sortRows(filterByColumns(all, RETURN_FILTER_COLUMNS, cols), RETURN_SORT_COLUMNS, sort), [all, cols, sort])
  const refundMethods = useMemo(() => distinctValues(all, (r) => r.refundMethod), [all])
  const sums = returnSums(rows)
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  async function findOrder() {
    if (!code.trim()) return
    try {
      const o = await api.get<Order>('/pos/orders/lookup', { code: code.trim() })
      setReturning(o.id)
    } catch (e) {
      toast.error(e instanceof ApiError ? (returnErrorMessage(e.code, e.details) ?? e.message) : 'Không tìm được đơn')
    }
  }

  async function exportExcel() {
    if (!rows.length) return void toast.info('Không có phiếu hoàn nào để xuất.')
    try {
      await downloadXlsx(
        `hoan-hang-${range.from}-${range.to}-${fileStamp()}.xlsx`,
        'Hoàn hàng',
        returnSheetRows(rows),
        [6, 16, 16, 22, 13, 13, 8, 17, 28, 14, 40],
      )
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Lịch sử hoàn hàng"
      actions={
        <>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          <ExportButton busy={exporting.busy} onClick={() => void exporting.run(exportExcel)} />
        </>
      }
      filters={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <form
            className="ml-auto flex gap-1"
            onSubmit={(e) => {
              e.preventDefault()
              void lookup.run(findOrder)
            }}
          >
            <Input aria-label="Mã đơn cần hoàn" disabled={lookup.busy} className="w-44" placeholder="Mã đơn (shop cùng MST)" value={code} onChange={(e) => setCode(e.target.value)} />
            <Button type="submit" variant="outline" disabled={lookup.busy}>
              Hoàn / đổi
            </Button>
          </form>
        </>
      }
    >
      {list.data?.truncated && (
        <p className="text-sm text-destructive">
          Khoảng ngày có {list.data.meta?.total} phiếu, mới tải {list.data.items.length}. Thu hẹp khoảng ngày để lọc đủ.
        </p>
      )}
      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle={list.error instanceof ApiError && list.error.code === 'NETWORK_ERROR' ? OFFLINE_RETURN : 'Không tải được lịch sử hoàn hàng'}
        onRetry={() => void list.refetch()}
        loadingText="Đang tải phiếu hoàn…"
        empty={all.length === 0}
        emptyText='Chưa có phiếu hoàn hàng nào. Muốn hoàn: mở đơn ở màn Đơn hàng rồi bấm "Hoàn hàng".'
      >
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-center">STT</TableHead>
              <GridSortHeader column="code" sort={sort} onSort={onSort}>Mã hoàn</GridSortHeader>
              <GridSortHeader column="orderCode" sort={sort} onSort={onSort}>Đơn gốc</GridSortHeader>
              <GridSortHeader column="customer" sort={sort} onSort={onSort}>Khách hàng</GridSortHeader>
              <GridSortHeader column="phone" sort={sort} onSort={onSort}>SĐT</GridSortHeader>
              <GridSortHeader column="total" sort={sort} onSort={onSort} className="text-right">Tổng tiền</GridSortHeader>
              <GridSortHeader column="items" sort={sort} onSort={onSort} className="text-right">Số món</GridSortHeader>
              <GridSortHeader column="created" sort={sort} onSort={onSort}>Ngày tạo</GridSortHeader>
              <GridSortHeader column="reason" sort={sort} onSort={onSort}>Lý do</GridSortHeader>
              <GridSortHeader column="method" sort={sort} onSort={onSort}>Hoàn bằng</GridSortHeader>
            </TableRow>
            <TableRow className="hover:bg-transparent">
              <TableHead />
              <TableHead>
                <ColumnFilterInput label="Lọc mã hoàn" placeholder="Lọc mã" value={cols.code} onChange={setCol('code')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc đơn gốc" value={cols.orderCode} onChange={setCol('orderCode')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc khách hàng" value={cols.customer} onChange={setCol('customer')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc SĐT" value={cols.phone} onChange={setCol('phone')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc tổng tiền" value={cols.total} onChange={setCol('total')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc số món" value={cols.items} onChange={setCol('items')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc ngày tạo" placeholder="dd/mm/yyyy" value={cols.created} onChange={setCol('created')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc lý do" value={cols.reason} onChange={setCol('reason')} />
              </TableHead>
              <TableHead>
                <ColumnFilterSelect label="Lọc hoàn bằng" value={cols.method} options={refundMethods} onChange={setCol('method')} />
              </TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={10}>Không có phiếu khớp bộ lọc cột.</EmptyRow>}
            {rows.map((r, i) => (
              <TableRow key={r.id} className="cursor-pointer" title="Bấm để xem chi tiết phiếu hoàn" onClick={() => setDetail(r)}>
                <TableCell className="text-center">{i + 1}</TableCell>
                <TableCell className="font-mono">{r.code}</TableCell>
                <TableCell className="font-mono">{r.orderCode || '-'}</TableCell>
                <TableCell>{r.customerName}</TableCell>
                <TableCell className="font-mono">{r.phone || '-'}</TableCell>
                <TableCell className="text-right font-medium">{formatVnd(r.total)}</TableCell>
                <TableCell className="text-right" title={r.goods}>
                  {r.items.toLocaleString('vi-VN')}
                </TableCell>
                <TableCell>{r.created}</TableCell>
                <TableCell className="max-w-64 whitespace-normal">
                  <span className="line-clamp-2" title={r.reason}>
                    {r.reason || '-'}
                  </span>
                  {r.ret.flags.promoReview && (
                    <Badge variant="secondary" className="ml-1" title="Đơn có khuyến mãi, hoàn một phần: chờ luật kế toán (G1)">
                      Chờ KT xem KM
                    </Badge>
                  )}
                  {r.ret.flags.loyaltyReview && (
                    <Badge variant="secondary" className="ml-1" title="Chưa trừ điểm đã tích (Q5-KT câu 3)">
                      Điểm chưa trừ
                    </Badge>
                  )}
                </TableCell>
                <TableCell>{r.refundMethod}</TableCell>
              </TableRow>
            ))}
          </TableBody>
          <TableFooter>
            <TableRow>
              <TableCell className="text-center">{rows.length.toLocaleString('vi-VN')}</TableCell>
              <TableCell colSpan={4}>phiếu đang lọc</TableCell>
              <TableCell className="text-right">{formatVnd(sums.total)}</TableCell>
              <TableCell className="text-right">{sums.items.toLocaleString('vi-VN')}</TableCell>
              <TableCell colSpan={3} />
            </TableRow>
          </TableFooter>
        </DataTable>
      </PageState>
      <ReturnDetailDialog
        row={detail}
        onClose={() => setDetail(null)}
        onOpenOrder={(id) => {
          setDetail(null)
          setOpenOrder(id)
        }}
      />
      <OrderDetailDialog orderId={openOrder} onClose={() => setOpenOrder(null)} />
      <ReturnDialog orderId={returning} onClose={() => setReturning(null)} />
    </PageShell>
  )
}
