import { useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { useCustomerLoyalty } from '@/api/hooks'
import { useCustomerOrders } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { STATUS_LABEL } from '@/features/orders/status'
import { Empty } from '@/shared/ui/page'
import { shortTime } from '@/shared/ui/time'

// Thẻ khách + điểm + các đơn đã mua (màn Khách hàng và Tra cứu khách dùng chung).

export function CustomerOrders({ customer }: { customer: Customer }) {
  const orders = useCustomerOrders(customer.id)
  const loyalty = useCustomerLoyalty(customer.id)
  const [open, setOpen] = useState<string | null>(null)
  return (
    <section aria-label={`Khách ${customer.name}`} className="space-y-3 rounded-lg border bg-card p-3">
      <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
        <h2 className="text-base font-semibold">{customer.name}</h2>
        <span className="font-mono">{customer.phone}</span>
        {customer.memberLevel && <Badge variant="outline">Hạng {customer.memberLevel}</Badge>}
        {loyalty.data && (
          <span className="text-sm">
            Điểm: {formatVnd(loyalty.data.available)} · hạng {loyalty.data.tierName}
          </span>
        )}
        {customer.taxCode && <span className="text-sm text-muted-foreground">MST {customer.taxCode}</span>}
        <span className="text-sm text-muted-foreground">{customer.address}</span>
        <span className="ml-auto text-sm">
          {orders.data?.meta?.total ?? customer.orderCount} đơn · {formatVnd(orders.data?.meta?.sums?.total ?? 0)}
        </span>
      </div>
      {orders.data && !orders.data.data.length ? (
        <Empty>Khách chưa có đơn ở chi nhánh này.</Empty>
      ) : (
        <Table className="text-dense">
          <TableHeader>
            <TableRow>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Giờ</TableHead>
              <TableHead>Hàng</TableHead>
              <TableHead className="text-right">Tổng</TableHead>
              <TableHead>Trạng thái</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {orders.data?.data.map((o) => (
              <TableRow key={o.id} className="cursor-pointer" onClick={() => setOpen(o.id)}>
                <TableCell className="font-mono">{o.code}</TableCell>
                <TableCell>{shortTime(o.createdAt)}</TableCell>
                <TableCell className="max-w-96 truncate">{o.lines.map((l) => l.name).join(', ')}</TableCell>
                <TableCell className="text-right">{formatVnd(o.total)}</TableCell>
                <TableCell>{STATUS_LABEL[o.status]}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </section>
  )
}
