import { useMemo, useState } from 'react'
import { ArrowRight } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { useAllOrders, type OrderFilters } from '@/api/hooks/backoffice'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { useSellNext } from '@/features/sale/useSellNext'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { distinctValues, filterByColumns, type ColumnFilters } from '@/shared/table/columnFilter'
import { GridSortHeader } from '@/shared/table/GridSortHeader'
import { sortRows, useGridSort } from '@/shared/table/grid'
import { ColumnFilterInput, ColumnFilterSelect } from '@/shared/table/ColumnFilterInput'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, DateRange, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'
import { OrderDetailDialog } from './OrderDetailDialog'
import { ORDER_FILTER_COLUMNS, orderRow, orderSheetRows, orderSums, sumsLabel, type OrderRow } from './orderRows'
import { KETOAN_SOURCE, KETOAN_SOURCE_NAME } from '@/api/ketoanOrders'
import { STATUS_LABEL } from './status'

// Màn Đơn hàng giống POS cũ (pos-orders.php): lọc ngày (+ trạng thái, nguồn bán) lấy hết đơn trong khoảng, rồi lọc theo
// từng cột ở hàng dưới tiêu đề ngay trên máy; chân bảng cộng các dòng đang lọc; Xuất Excel đúng các dòng đang lọc; bấm dòng
// xem chi tiết; cột "Bán tiếp" (đơn có SĐT) gắn khách vào hoá đơn đang mở rồi về tab Bán hàng.
// [2026-12-07 05:30 PM Võ Hoàng] Thêm phiếu BH10 Bán lẻ kế toán lập của shop (nguồn "Kế toán"): chỉ xem, không cộng chân bảng (đóng góp)

function debtText(debt: number) {
  const d = Math.round(debt)
  return d < 0 ? `+${formatVnd(-d)}` : formatVnd(d)
}
const debtClass = (debt: number) => (debt > 0 ? 'text-destructive font-medium' : debt < 0 ? 'text-success' : 'text-muted-foreground')

const sortColumns = [
  { key: 'code', value: (r: OrderRow) => r.code },
  { key: 'customer', value: (r: OrderRow) => r.customerName },
  { key: 'phone', value: (r: OrderRow) => r.phone },
  { key: 'payment', value: (r: OrderRow) => r.payment },
  { key: 'total', value: (r: OrderRow) => r.total },
  { key: 'paid', value: (r: OrderRow) => r.paid },
  { key: 'debt', value: (r: OrderRow) => r.debt },
  { key: 'items', value: (r: OrderRow) => r.items },
  { key: 'created', value: (r: OrderRow) => Date.parse(r.order.createdAt) },
  { key: 'staff', value: (r: OrderRow) => r.staff },
  { key: 'source', value: (r: OrderRow) => r.source },
]

export default function OrdersPage() {
  const today = localBusinessDate()
  const [f, setF] = useState<Omit<OrderFilters, 'page' | 'q'>>({ from: today, to: today })
  const [cols, setCols] = useState<ColumnFilters>({})
  const [open, setOpen] = useState<string | null>(null)
  const boot = useBootstrap()
  const list = useAllOrders(f)
  const sellNext = useSellNext()
  const sources = useMemo(() => boot.data?.saleSources ?? [], [boot.data])
  const methods = useMemo(() => boot.data?.paymentMethods ?? [], [boot.data])

  const { sort, onSort } = useGridSort()
  const all = useMemo(() => (list.data?.orders ?? []).map((o) => orderRow(o, { methods, sources })), [list.data, methods, sources])
  const rows = useMemo(() => sortRows(filterByColumns(all, ORDER_FILTER_COLUMNS, cols), sortColumns, sort), [all, cols, sort])
  const payments = useMemo(() => distinctValues(all, (r) => r.payment), [all])
  const sums = orderSums(rows)
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  async function exportExcel() {
    if (!rows.length) return toast.info('Không có đơn nào để xuất.')
    try {
      await downloadXlsx(`don-hang-${f.from}-${f.to}-${fileStamp()}.xlsx`, 'Đơn hàng', orderSheetRows(rows), [6, 16, 22, 13, 22, 13, 13, 11, 8, 17, 16])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Đơn hàng"
      actions={
        <>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          <ExportButton onClick={() => void exportExcel()} />
        </>
      }
      filters={
        <>
          <DateRange from={f.from ?? ''} to={f.to ?? ''} onChange={(from, to) => setF((x) => ({ ...x, from, to }))} />
          <Select aria-label="Trạng thái" value={f.status ?? ''} onChange={(e) => setF((x) => ({ ...x, status: e.target.value }))}>
            <option value="">Mọi trạng thái</option>
            {Object.entries(STATUS_LABEL).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </Select>
          <Select aria-label="Nguồn bán" value={f.saleSource ?? ''} onChange={(e) => setF((x) => ({ ...x, saleSource: e.target.value }))}>
            <option value="">Mọi nguồn bán</option>
            {sources.map((s) => (
              <option key={s.code} value={s.code}>
                {s.name}
              </option>
            ))}
            <option value={KETOAN_SOURCE}>{KETOAN_SOURCE_NAME}</option>
          </Select>
        </>
      }
    >
      {list.data?.truncated && (
        <p className="text-sm text-destructive">
          Khoảng ngày có {list.data.meta?.total} đơn, mới tải {list.data.orders.length}. Thu hẹp khoảng ngày để lọc đủ.
        </p>
      )}
      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle="Không tải được danh sách đơn"
        onRetry={() => void list.refetch()}
        loadingText="Đang tải danh sách đơn…"
        empty={all.length === 0}
        emptyText="Không có đơn nào trong khoảng lọc."
      >
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-center">STT</TableHead>
              <GridSortHeader column="code" sort={sort} onSort={onSort}>Mã đơn</GridSortHeader>
              <GridSortHeader column="customer" sort={sort} onSort={onSort}>Khách hàng</GridSortHeader>
              <GridSortHeader column="phone" sort={sort} onSort={onSort}>SĐT</GridSortHeader>
              <GridSortHeader column="payment" sort={sort} onSort={onSort}>Thanh toán</GridSortHeader>
              <GridSortHeader column="total" sort={sort} onSort={onSort} className="text-right">Tổng tiền</GridSortHeader>
              <GridSortHeader column="paid" sort={sort} onSort={onSort} className="text-right">Đã thu</GridSortHeader>
              <GridSortHeader column="debt" sort={sort} onSort={onSort} className="text-right">Nợ</GridSortHeader>
              <GridSortHeader column="items" sort={sort} onSort={onSort} className="text-right">Số món</GridSortHeader>
              <GridSortHeader column="created" sort={sort} onSort={onSort}>Ngày tạo</GridSortHeader>
              <GridSortHeader column="staff" sort={sort} onSort={onSort}>Nhân viên</GridSortHeader>
              <GridSortHeader column="source" sort={sort} onSort={onSort}>Nguồn bán</GridSortHeader>
              <TableHead className="sticky right-0 bg-card text-center">Bán tiếp</TableHead>
            </TableRow>
            <TableRow className="hover:bg-transparent">
              <TableHead />
              <TableHead>
                <ColumnFilterInput label="Lọc mã đơn" value={cols.code} onChange={setCol('code')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc khách hàng" value={cols.customer} onChange={setCol('customer')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc SĐT" value={cols.phone} onChange={setCol('phone')} />
              </TableHead>
              <TableHead>
                <ColumnFilterSelect label="Lọc thanh toán" value={cols.payment} options={payments} onChange={setCol('payment')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc tổng tiền" value={cols.total} onChange={setCol('total')} />
              </TableHead>
              <TableHead />
              <TableHead />
              <TableHead>
                <ColumnFilterInput label="Lọc số món" value={cols.items} onChange={setCol('items')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc ngày tạo" placeholder="dd/mm/yyyy" value={cols.created} onChange={setCol('created')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc nhân viên" value={cols.staff} onChange={setCol('staff')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc nguồn bán" value={cols.source} onChange={setCol('source')} />
              </TableHead>
              <TableHead className="sticky right-0 bg-card" />
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={13}>Không có đơn khớp bộ lọc cột.</EmptyRow>}
            {rows.map((r, i) => (
              <OrderTableRow
                key={r.id}
                row={r}
                index={i}
                onOpen={() => setOpen(r.id)}
                onSellNext={() => void sellNext({ id: r.order.customer.id, name: r.customerName, phone: r.phone })}
              />
            ))}
          </TableBody>
          <TableFooter>
            <TableRow>
              <TableCell />
              <TableCell colSpan={4} title={sums.ketoan ? 'Phiếu kế toán lập không cộng vào tổng: không phải tiền quầy thu' : undefined}>
                {sumsLabel(sums)}
              </TableCell>
              <TableCell className="text-right">{formatVnd(sums.total)}</TableCell>
              <TableCell className="text-right">{formatVnd(sums.paid)}</TableCell>
              <TableCell className={cn('text-right', debtClass(sums.debt))}>{debtText(sums.debt)}</TableCell>
              <TableCell className="text-right">{sums.items.toLocaleString('vi-VN')}</TableCell>
              <TableCell colSpan={4} />
            </TableRow>
          </TableFooter>
        </DataTable>
      </PageState>
      <OrderDetailDialog orderId={open} preset={all.find((r) => r.id === open && r.ketoan)?.order} onClose={() => setOpen(null)} />
    </PageShell>
  )
}

function OrderTableRow({ row: r, index, onOpen, onSellNext }: { row: OrderRow; index: number; onOpen: () => void; onSellNext: () => void }) {
  const status = r.order.status
  return (
    <TableRow className={cn('cursor-pointer', r.ketoan && 'text-muted-foreground')} onClick={onOpen} title={r.ketoan ? 'Phiếu bán kế toán lập — chỉ xem, không cộng vào tổng' : undefined}>
      <TableCell className="text-center">{index + 1}</TableCell>
      <TableCell className="font-mono">
        {r.code}
        {r.hasZ && <span className="ml-1 text-xs text-muted-foreground">+Z</span>}
        {status !== 'completed' && <span className="ml-1 text-xs text-muted-foreground">({STATUS_LABEL[status]})</span>}
      </TableCell>
      <TableCell>{r.customerName}</TableCell>
      <TableCell className="font-mono">{r.phone || '-'}</TableCell>
      <TableCell>{r.payment}</TableCell>
      <TableCell className="text-right">{formatVnd(r.total)}</TableCell>
      <TableCell className="text-right font-medium text-success">{formatVnd(r.paid)}</TableCell>
      <TableCell className={cn('text-right', debtClass(r.debt))}>{debtText(r.debt)}</TableCell>
      <TableCell className="text-right">{r.items}</TableCell>
      <TableCell>{r.created}</TableCell>
      <TableCell>{r.staff || '-'}</TableCell>
      <TableCell>{r.source}</TableCell>
      <TableCell className="sticky right-0 bg-card text-center">
        {r.phone ? (
          <Button
            size="xs"
            variant="ghost"
            className="text-primary"
            title="Chọn khách này rồi quay lại màn bán hàng"
            aria-label={`Bán tiếp cho ${r.customerName}`}
            onClick={(e) => {
              e.stopPropagation()
              onSellNext()
            }}
          >
            <ArrowRight /> Bán tiếp
          </Button>
        ) : (
          <span className="text-muted-foreground" title="Đơn khách lẻ, không có số để nạp">
            -
          </span>
        )}
      </TableCell>
    </TableRow>
  )
}
