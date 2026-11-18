import { useState } from 'react'
import { ArrowRight, Undo2 } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { useCustomerLoyalty } from '@/api/hooks'
import { useCustomerOrders } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { STATUS_LABEL } from '@/features/orders/status'
import { ReturnDialog } from '@/features/returns/ReturnDialog'
import { useSellNext } from '@/features/sale/useSellNext'
import { Empty, Stat } from '@/shared/ui/page'
import { dateTime } from '@/shared/ui/time'

// Thẻ khách + lịch sử đơn (POS cũ pos-customers.php "Lịch sử đơn hàng": Số đơn, Tổng chi, Điểm hiện có; bảng Mã đơn, Ngày tạo,
// Tổng tiền; bấm đơn xem chi tiết; Hoàn hàng / Hoàn tiếp). Thêm "Bán tiếp" như màn Đơn hàng. Màn Khách hàng và Tra cứu khách
// dùng chung. Hạn đổi trả không chặn ở đây: hộp hoàn hàng tự hỏi người duyệt khi quá hạn.

export function CustomerOrders({ customer }: { customer: Customer }) {
  const orders = useCustomerOrders(customer.id)
  const loyalty = useCustomerLoyalty(customer.id)
  const sellNext = useSellNext()
  const [open, setOpen] = useState<string | null>(null)
  const [returning, setReturning] = useState<string | null>(null)
  return (
    <section aria-label={`Khách ${customer.name}`} className="space-y-3 rounded-lg border bg-card p-3">
      <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
        <h2 className="text-base font-semibold">Lịch sử đơn hàng · {customer.name}</h2>
        <span className="font-mono">{customer.phone}</span>
        {customer.memberLevel && <Badge variant="outline">Hạng {customer.memberLevel}</Badge>}
        {customer.taxCode && <span className="text-sm text-muted-foreground">MST {customer.taxCode}</span>}
        <span className="text-sm text-muted-foreground">{customer.address}</span>
        {customer.phone && (
          <Button size="sm" className="ml-auto" title="Chọn khách này rồi quay lại màn bán hàng" onClick={() => void sellNext(customer)}>
            <ArrowRight /> Bán tiếp
          </Button>
        )}
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        <Stat label="Số đơn" value={orders.data?.meta?.total ?? customer.orderCount} money={false} />
        <Stat label="Tổng chi" value={orders.data?.meta?.sums?.total ?? 0} />
        <Stat label={loyalty.data ? `Điểm hiện có (hạng ${loyalty.data.tierName})` : 'Điểm hiện có'} value={loyalty.data?.available ?? 0} money={false} />
      </div>
      {orders.data && !orders.data.data.length ? (
        <Empty>Chưa có đơn hàng nào.</Empty>
      ) : (
        <Table className="text-dense">
          <TableHeader>
            <TableRow>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Ngày tạo</TableHead>
              <TableHead>Hàng</TableHead>
              <TableHead className="text-right">Tổng tiền</TableHead>
              <TableHead className="text-right">Đã hoàn</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead />
            </TableRow>
          </TableHeader>
          <TableBody>
            {orders.data?.data.map((o) => (
              <TableRow key={o.id} className="cursor-pointer" title="Bấm để xem chi tiết phiếu" onClick={() => setOpen(o.id)}>
                <TableCell className="font-mono">
                  {o.code}
                  {o.zBill && <span className="ml-1 text-xs text-muted-foreground">+Z</span>}
                </TableCell>
                <TableCell>{dateTime(o.createdAt)}</TableCell>
                <TableCell className="max-w-96 truncate">{o.lines.map((l) => l.name).join(', ')}</TableCell>
                <TableCell className="text-right">{formatVnd(o.total)}</TableCell>
                <TableCell className="text-right">{o.returnedAmount ? formatVnd(o.returnedAmount) : ''}</TableCell>
                <TableCell>{STATUS_LABEL[o.status]}</TableCell>
                <TableCell className="text-right">
                  <Button
                    size="xs"
                    variant="outline"
                    disabled={o.status !== 'completed'}
                    aria-label={`Hoàn hàng đơn ${o.code}`}
                    onClick={(e) => {
                      e.stopPropagation()
                      setReturning(o.id)
                    }}
                  >
                    <Undo2 /> {o.returnedAmount ? 'Hoàn tiếp' : 'Hoàn hàng'}
                  </Button>
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      )}
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
      <ReturnDialog orderId={returning} onClose={() => setReturning(null)} />
    </section>
  )
}
