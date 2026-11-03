import { useState } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { useReturnList } from '@/api/hooks/backoffice'
import { Badge } from '@/components/ui/badge'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { OrderDetailDialog } from '@/features/orders/OrderDetailDialog'
import { DateRange, Empty, PageShell } from '@/shared/ui/page'
import { shortTime } from '@/shared/ui/time'

// Lịch sử hoàn hàng (POS cũ pos-return-history.php). Hoàn mới: mở đơn ở màn Đơn hàng → "Hoàn hàng".

export default function ReturnsPage() {
  const today = localBusinessDate()
  const [range, setRange] = useState({ from: today, to: today })
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<string | null>(null)
  const boot = useBootstrap()
  const list = useReturnList({ ...range, q })
  const methodName = (code: string) => boot.data?.paymentMethods.find((m) => m.code === code)?.name ?? code

  return (
    <PageShell
      title="Lịch sử hoàn hàng"
      actions={
        <>
          <DateRange from={range.from} to={range.to} onChange={(from, to) => setRange({ from, to })} />
          <Input aria-label="Tìm phiếu hoàn" className="w-56" placeholder="Mã phiếu hoàn, mã đơn, SĐT" value={q} onChange={(e) => setQ(e.target.value)} />
        </>
      }
    >
      {list.data?.meta && (
        <div className="text-sm">
          {list.data.meta.total} phiếu · Đã trả khách <strong>{formatVnd(list.data.meta.sums?.refundTotal ?? 0)}</strong>
        </div>
      )}
      {list.data && !list.data.data.length ? (
        <Empty>Chưa có phiếu hoàn nào. Muốn hoàn: mở đơn ở màn Đơn hàng rồi bấm "Hoàn hàng".</Empty>
      ) : (
        <div className="overflow-auto rounded-lg border bg-card">
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead>Phiếu hoàn</TableHead>
                <TableHead>Giờ</TableHead>
                <TableHead>Đơn gốc</TableHead>
                <TableHead>Khách</TableHead>
                <TableHead>Hàng hoàn</TableHead>
                <TableHead>Lý do</TableHead>
                <TableHead>Hoàn bằng</TableHead>
                <TableHead className="text-right">Tiền hoàn</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.data?.data.map((r) => (
                <TableRow key={r.id} className="cursor-pointer" onClick={() => setOpen(r.orderId)}>
                  <TableCell className="font-mono">{r.code}</TableCell>
                  <TableCell>{shortTime(r.createdAt)}</TableCell>
                  <TableCell className="font-mono">{r.orderCode}</TableCell>
                  <TableCell>{r.customer.id ? `${r.customer.name} · ${r.customer.phone}` : 'Khách lẻ'}</TableCell>
                  <TableCell className="whitespace-normal">
                    {r.lines.map((l) => `${l.qty} ${l.unitName} ${l.name}`).join('; ')}
                    {r.flags.promoReview && (
                      <Badge variant="secondary" className="ml-1" title="Đơn có khuyến mãi, hoàn một phần: chờ luật kế toán (G1)">
                        Chờ KT xem KM
                      </Badge>
                    )}
                    {r.flags.loyaltyReview && (
                      <Badge variant="secondary" className="ml-1" title="Chưa trừ điểm đã tích (Q5-KT câu 3)">
                        Điểm chưa trừ
                      </Badge>
                    )}
                  </TableCell>
                  <TableCell>{r.reason}</TableCell>
                  <TableCell>{methodName(r.refundMethod)}</TableCell>
                  <TableCell className="text-right font-medium">{formatVnd(r.refundTotal)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      <OrderDetailDialog orderId={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}
