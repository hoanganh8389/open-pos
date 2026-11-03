import { useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { useOrderList, type OrderFilters } from '@/api/hooks/backoffice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { DateRange, Empty, PageShell, Select } from '@/shared/ui/page'
import { shortTime } from '@/shared/ui/time'
import { OrderDetailDialog } from './OrderDetailDialog'
import { STATUS_LABEL } from './status'

// Màn Đơn hàng (POS cũ pos-orders.php): lọc theo ngày / mã / SĐT / trạng thái / nguồn bán, bấm dòng xem chi tiết.

export default function OrdersPage() {
  const today = localBusinessDate()
  const [f, setF] = useState<OrderFilters>({ from: today, to: today, page: 1 })
  const [open, setOpen] = useState<string | null>(null)
  const boot = useBootstrap()
  const list = useOrderList(f)
  const sources = boot.data?.saleSources ?? []
  const set = (patch: Partial<OrderFilters>) => setF((x) => ({ ...x, ...patch, page: patch.page ?? 1 }))
  const meta = list.data?.meta
  const pages = meta ? Math.max(1, Math.ceil(meta.total / meta.pageSize)) : 1

  return (
    <PageShell
      title="Đơn hàng"
      actions={
        <>
          <DateRange from={f.from ?? ''} to={f.to ?? ''} onChange={(from, to) => set({ from, to })} />
          <Input aria-label="Tìm đơn" className="w-56" placeholder="Mã đơn, SĐT, tên khách" value={f.q ?? ''} onChange={(e) => set({ q: e.target.value })} />
          <Select aria-label="Trạng thái" value={f.status ?? ''} onChange={(e) => set({ status: e.target.value })}>
            <option value="">Mọi trạng thái</option>
            {Object.entries(STATUS_LABEL).map(([k, v]) => (
              <option key={k} value={k}>
                {v}
              </option>
            ))}
          </Select>
          <Select aria-label="Nguồn bán" value={f.saleSource ?? ''} onChange={(e) => set({ saleSource: e.target.value })}>
            <option value="">Mọi nguồn bán</option>
            {sources.map((s) => (
              <option key={s.code} value={s.code}>
                {s.name}
              </option>
            ))}
          </Select>
        </>
      }
    >
      {meta && (
        <div className="flex flex-wrap gap-4 text-sm">
          <span>{meta.total} đơn</span>
          <span>
            Doanh thu: <strong>{formatVnd(meta.sums?.total ?? 0)}</strong>
          </span>
          <span>Khuyến mãi: {formatVnd(meta.sums?.promoDiscount ?? 0)}</span>
          <span>Đã hoàn: {formatVnd(meta.sums?.returnedAmount ?? 0)}</span>
        </div>
      )}
      {list.data && list.data.data.length === 0 ? (
        <Empty>Không có đơn nào trong khoảng lọc.</Empty>
      ) : (
        <div className="overflow-auto rounded-lg border bg-card">
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead>Mã đơn</TableHead>
                <TableHead>Giờ</TableHead>
                <TableHead>Khách</TableHead>
                <TableHead>Nguồn</TableHead>
                <TableHead className="text-right">Khuyến mãi</TableHead>
                <TableHead className="text-right">Tổng</TableHead>
                <TableHead className="text-right">Đã hoàn</TableHead>
                <TableHead>Trạng thái</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.data?.data.map((o) => (
                <TableRow key={o.id} className="cursor-pointer" onClick={() => setOpen(o.id)}>
                  <TableCell className="font-mono">
                    {o.code}
                    {o.zBill && <span className="ml-1 text-xs text-muted-foreground">+Z</span>}
                  </TableCell>
                  <TableCell>{shortTime(o.createdAt)}</TableCell>
                  <TableCell>{o.customer.id ? `${o.customer.name} · ${o.customer.phone}` : 'Khách lẻ'}</TableCell>
                  <TableCell>{sources.find((s) => s.code === o.saleSource)?.name ?? sources[0]?.name}</TableCell>
                  <TableCell className="text-right">{formatVnd(o.lines.reduce((t, l) => t + l.promoDiscount, 0))}</TableCell>
                  <TableCell className="text-right font-medium">{formatVnd(o.total)}</TableCell>
                  <TableCell className="text-right">{o.returnedAmount ? formatVnd(o.returnedAmount) : ''}</TableCell>
                  <TableCell>
                    <Badge variant={o.status === 'completed' ? 'outline' : 'secondary'}>{STATUS_LABEL[o.status]}</Badge>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      {pages > 1 && (
        <div className="flex items-center justify-end gap-2 text-sm">
          <Button size="sm" variant="outline" disabled={(f.page ?? 1) <= 1} onClick={() => set({ page: (f.page ?? 1) - 1 })}>
            Trước
          </Button>
          Trang {f.page} / {pages}
          <Button size="sm" variant="outline" disabled={(f.page ?? 1) >= pages} onClick={() => set({ page: (f.page ?? 1) + 1 })}>
            Sau
          </Button>
        </div>
      )}
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
