import { useState } from 'react'
import { useCustomerList } from '@/api/hooks/backoffice'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Empty, PageShell } from '@/shared/ui/page'
import { shortTime } from '@/shared/ui/time'
import { CustomerOrders } from './CustomerOrders'

// Màn Khách hàng (POS cũ pos-customers.php): tìm theo SĐT / tên (không dấu); không gõ gì = khách mua gần nhất.
// Bấm khách xem điểm + đơn đã mua.

export default function CustomersPage() {
  const [q, setQ] = useState('')
  const [picked, setPicked] = useState<string | null>(null)
  const list = useCustomerList(q)
  const customer = list.data?.find((c) => c.id === picked)
  return (
    <PageShell
      title="Khách hàng"
      actions={<Input aria-label="Tìm khách" className="w-72" placeholder="SĐT hoặc tên (không dấu)" value={q} onChange={(e) => setQ(e.target.value)} />}
    >
      {list.data && !list.data.length ? (
        <Empty>Không thấy khách phù hợp.</Empty>
      ) : (
        <div className="max-h-[45vh] overflow-auto rounded-lg border bg-card">
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead>Tên</TableHead>
                <TableHead>SĐT</TableHead>
                <TableHead>Hạng</TableHead>
                <TableHead className="text-right">Số đơn</TableHead>
                <TableHead>Mua gần nhất</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {list.data?.map((c) => (
                <TableRow key={c.id} className="cursor-pointer" data-state={c.id === picked ? 'selected' : undefined} onClick={() => setPicked(c.id)}>
                  <TableCell>{c.name}</TableCell>
                  <TableCell className="font-mono">{c.phone}</TableCell>
                  <TableCell>{c.memberLevel ?? ''}</TableCell>
                  <TableCell className="text-right">{c.orderCount}</TableCell>
                  <TableCell>{c.lastOrderAt ? shortTime(c.lastOrderAt) : ''}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </div>
      )}
      {customer && <CustomerOrders customer={customer} />}
    </PageShell>
  )
}
