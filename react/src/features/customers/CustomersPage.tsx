import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { useCustomerList } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { filterByColumns, type ColumnFilters, type FilterColumn } from '@/shared/table/columnFilter'
import { ColumnFilterInput } from '@/shared/table/ColumnFilterInput'
import { GridSortHeader } from '@/shared/table/GridSortHeader'
import { sortRows, useGridSort } from '@/shared/table/grid'
import { ExportButton, RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { dateTime } from '@/shared/ui/time'
import { CustomerOrders } from './CustomerOrders'

// Màn Khách hàng giống POS cũ (pos-customers.php): bảng khách có ô lọc từng cột, Xuất Excel; bấm khách xem lịch sử đơn
// (Hoàn hàng từng đơn, Bán tiếp). Ô tìm gửi server (SĐT / tên không dấu); không gõ gì = khách mua gần nhất.
// Khác POS cũ: chưa có "Tổng chi", "Ngày mua lần đầu", "Khách mới tháng này" — module pos của kế toán chưa trả các số này
// trong danh sách khách (Tổng chi xem ở thẻ khách khi bấm vào).

const CUSTOMER_FILTER_COLUMNS: FilterColumn<Customer>[] = [
  { key: 'name', value: (c) => c.name },
  { key: 'phone', value: (c) => c.phone },
  { key: 'level', value: (c) => c.memberLevel ?? '' },
  { key: 'orders', value: (c) => c.orderCount, kind: 'number' },
  { key: 'last', value: (c) => (c.lastOrderAt ? dateTime(c.lastOrderAt) : '') },
  { key: 'email', value: (c) => c.email },
  { key: 'address', value: (c) => c.address },
]

const CUSTOMER_SORT_COLUMNS = CUSTOMER_FILTER_COLUMNS.map(column =>
  column.key === 'last' ? { ...column, value: (customer: Customer) => customer.lastOrderAt ? Date.parse(customer.lastOrderAt) : '' } : column,
)

export default function CustomersPage() {
  const [q, setQ] = useState('')
  const [cols, setCols] = useState<ColumnFilters>({})
  const [picked, setPicked] = useState<string | null>(null)
  const list = useCustomerList(q)
  const { sort, onSort } = useGridSort()
  const rows = useMemo(() => sortRows(
    filterByColumns(list.data ?? [], CUSTOMER_FILTER_COLUMNS, cols), CUSTOMER_SORT_COLUMNS, sort,
  ), [list.data, cols, sort])
  const customer = list.data?.find((c) => c.id === picked)
  const setCol = (key: string) => (value: string) => setCols((c) => ({ ...c, [key]: value }))

  async function exportExcel() {
    if (!rows.length) return toast.info('Không có khách nào để xuất.')
    const sheet = [
      ['STT', 'Khách hàng', 'SĐT', 'Hạng', 'Số đơn', 'Mua gần nhất', 'Email', 'Địa chỉ'],
      ...rows.map((c, i) => [i + 1, c.name, c.phone, c.memberLevel ?? '', c.orderCount, c.lastOrderAt ? dateTime(c.lastOrderAt) : '', c.email, c.address]),
    ]
    try {
      await downloadXlsx(`khach-hang-${fileStamp()}.xlsx`, 'Khách hàng', sheet, [6, 26, 13, 10, 8, 17, 26, 40])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Khách hàng"
      actions={
        <>
          <RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />
          <ExportButton onClick={() => void exportExcel()} />
        </>
      }
      filters={<Input aria-label="Tìm khách" className="w-72" placeholder="SĐT hoặc tên (không dấu)" value={q} onChange={(e) => setQ(e.target.value)} />}
    >
      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle="Không tải được danh sách khách"
        onRetry={() => void list.refetch()}
        loadingText="Đang tải danh sách khách…"
        empty={!list.data?.length}
        emptyText="Không thấy khách phù hợp."
      >
        <DataTable className="max-h-[45vh]">
          <TableHeader>
            <TableRow>
              <GridSortHeader column="name" sort={sort} onSort={onSort}>Khách hàng</GridSortHeader>
              <GridSortHeader column="phone" sort={sort} onSort={onSort}>SĐT</GridSortHeader>
              <GridSortHeader column="level" sort={sort} onSort={onSort}>Hạng</GridSortHeader>
              <GridSortHeader column="orders" sort={sort} onSort={onSort} className="text-right">Số đơn</GridSortHeader>
              <GridSortHeader column="last" sort={sort} onSort={onSort}>Mua gần nhất</GridSortHeader>
              <GridSortHeader column="email" sort={sort} onSort={onSort}>Email</GridSortHeader>
              <GridSortHeader column="address" sort={sort} onSort={onSort}>Địa chỉ</GridSortHeader>
            </TableRow>
            <TableRow className="hover:bg-transparent">
              <TableHead>
                <ColumnFilterInput label="Lọc tên" value={cols.name} onChange={setCol('name')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc SĐT" value={cols.phone} onChange={setCol('phone')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc hạng" value={cols.level} onChange={setCol('level')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc số đơn" value={cols.orders} onChange={setCol('orders')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc ngày mua" placeholder="dd/mm/yyyy" value={cols.last} onChange={setCol('last')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc email" value={cols.email} onChange={setCol('email')} />
              </TableHead>
              <TableHead>
                <ColumnFilterInput label="Lọc địa chỉ" value={cols.address} onChange={setCol('address')} />
              </TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={7}>Không có khách khớp bộ lọc cột.</EmptyRow>}
            {rows.map((c) => (
              <TableRow key={c.id} className="cursor-pointer" data-state={c.id === picked ? 'selected' : undefined} onClick={() => setPicked(c.id)}>
                <TableCell>{c.name}</TableCell>
                <TableCell className="font-mono">{c.phone}</TableCell>
                <TableCell>{c.memberLevel ?? ''}</TableCell>
                <TableCell className="text-right">{c.orderCount}</TableCell>
                <TableCell>{c.lastOrderAt ? dateTime(c.lastOrderAt) : ''}</TableCell>
                <TableCell>{c.email}</TableCell>
                <TableCell className="max-w-72 truncate" title={c.address}>
                  {c.address}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      </PageState>
      {customer && <CustomerOrders customer={customer} />}
    </PageShell>
  )
}
