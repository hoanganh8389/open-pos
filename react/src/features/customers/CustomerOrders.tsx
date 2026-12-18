import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { ArrowRight, Pencil, Undo2 } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useCustomerLoyalty } from '@/api/hooks'
import { useFeatures } from '@/application/useBootstrap'
import { useCustomerOrders } from '@/api/hooks/backoffice'
import type { Customer } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { orderDebtRemaining } from '@/features/orders/orderDebt'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { STATUS_LABEL } from '@/features/orders/status'
import { ReturnDialog } from '@/features/returns/ReturnDialog'
import { useSellNext } from '@/features/sale/useSellNext'
import { EditCustomerDialog } from '@/features/customer/EditCustomerDialog'
import { DataTable, Section, Stat } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { dateTime } from '@/shared/ui/time'

// Thẻ khách + lịch sử đơn (POS cũ pos-customers.php "Lịch sử đơn hàng": Số đơn, Tổng chi, Điểm hiện có; bảng Mã đơn, Ngày tạo,
// Tổng tiền; bấm đơn xem chi tiết; Hoàn hàng / Hoàn tiếp). Thêm "Bán tiếp" như màn Đơn hàng. Màn Khách hàng và Tra cứu khách
// dùng chung. Hạn đổi trả không chặn ở đây: hộp hoàn hàng tự hỏi người duyệt khi quá hạn.

export function CustomerOrders({ customer: picked }: { customer: Customer }) {
  // [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: nút "Sửa" khi BH17 bật "Sửa thông tin khách tại máy bán"; sửa xong hiện ngay (đóng góp)
  const [edited, setEdited] = useState<Customer | null>(null)
  const customer = edited && edited.id === picked.id ? { ...picked, ...edited, phone: picked.phone } : picked
  const { customerEdit, sellOnCredit } = useFeatures()
  const [editing, setEditing] = useState(false)
  const qc = useQueryClient()
  const orders = useCustomerOrders(customer.id)
  const loyalty = useCustomerLoyalty(customer.id)
  const sellNext = useSellNext()
  const [open, setOpen] = useState<string | null>(null)
  const [returning, setReturning] = useState<string | null>(null)
  // [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-119: cột "Còn nợ" (máy chủ tính theo phiếu thu nợ) khi bật bán ghi nợ hoặc khách có đơn ghi nợ (đóng góp)
  const showDebt = sellOnCredit || !!orders.data?.data.some((o) => (o.debt?.amount ?? 0) > 0)
  return (
    <Section
      label={`Khách ${customer.name}`}
      title={`Lịch sử đơn hàng · ${customer.name}`}
      description={
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
          <span className="font-mono text-foreground">{customer.phone}</span>
          {customer.memberLevel && <Badge variant="outline">Hạng {customer.memberLevel}</Badge>}
          {customer.taxCode && <span>MST {customer.taxCode}</span>}
          <span>{customer.address}</span>
        </div>
      }
      actions={
        <>
          {customerEdit && customer.id && (
            <Button size="sm" variant="outline" title="Sửa tên, email, địa chỉ, MST của khách (không đổi SĐT)" onClick={() => setEditing(true)}>
              <Pencil /> Sửa
            </Button>
          )}
          {customer.phone && (
            <Button size="sm" title="Chọn khách này rồi quay lại màn bán hàng" onClick={() => void sellNext(customer)}>
              <ArrowRight /> Bán tiếp
            </Button>
          )}
        </>
      }
      className="gap-3"
    >
      <div className="grid gap-3 sm:grid-cols-3">
        <Stat label="Số đơn" value={orders.data?.meta?.total ?? customer.orderCount} money={false} />
        <Stat label="Tổng chi" value={orders.data?.meta?.sums?.total ?? 0} />
        <Stat label={loyalty.data ? `Điểm hiện có (hạng ${loyalty.data.tierName})` : 'Điểm hiện có'} value={loyalty.data?.available ?? 0} money={false} />
      </div>
      <PageState
        ready={!!orders.data}
        error={orders.error}
        errorTitle="Không tải được lịch sử đơn"
        onRetry={() => void orders.refetch()}
        empty={!orders.data?.data.length}
        emptyText="Chưa có đơn hàng nào."
      >
        <DataTable framed={false}>
          <TableHeader>
            <TableRow>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Ngày tạo</TableHead>
              <TableHead>Hàng</TableHead>
              <TableHead className="text-right">Tổng tiền</TableHead>
              <TableHead className="text-right">Đã hoàn</TableHead>
              {showDebt && <TableHead className="text-right">Còn nợ</TableHead>}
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
                {showDebt && (
                  <TableCell className={orderDebtRemaining(o) > 0 ? 'text-right font-medium text-destructive' : 'text-right'}>
                    {orderDebtRemaining(o) > 0 ? formatVnd(orderDebtRemaining(o)) : ''}
                  </TableCell>
                )}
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
        </DataTable>
      </PageState>
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
      <ReturnDialog orderId={returning} onClose={() => setReturning(null)} />
      {editing && <EditCustomerDialog
        key={customer.id}
        customer={customer}
        onClose={() => setEditing(false)}
        onDone={(r) => {
          setEditing(false)
          setEdited({ ...customer, ...r.customer, orderCount: customer.orderCount, lastOrderAt: customer.lastOrderAt })
          void qc.invalidateQueries({ queryKey: ['customers'] })
          toast.success(r.message)
        }}
      />}
    </Section>
  )
}
