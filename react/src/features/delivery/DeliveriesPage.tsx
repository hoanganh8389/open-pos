// [2026-11-30 09:55 AM Võ Hoàng] NGHIEM-THU — NT-BH-073: màn "Đơn giao" của shop trên máy bán — danh sách, đổi trạng thái, trả hàng khi Không thành (đóng góp)
import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { formatVnd, uuidv7 } from '@tgs/pos-core'
import { ApiError, request, api } from '@/api/client'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ReturnDialog } from '@/features/returns/ReturnDialog'
import { RefreshButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, PageShell, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { cn } from '@/lib/utils'
import { DELIVERY_NEXT, DELIVERY_STATUS_LABEL, paidText, stepBlock, type DeliveryFilter, type DeliveryRow, type DeliveryStatus } from './delivery'

// Đơn giao (khách trả trước, đơn đã ghi bán). Mặc định: đơn chưa xong (Chờ lấy hàng + Đang giao) mọi ngày. Nhân viên bấm bước kế tiếp:
// Đang giao (hãng, mã vận đơn) → Đã giao, hoặc Không thành (lý do) → nút "Trả hàng" mở hộp Hoàn hàng (không tính hạn trả).
// Số ngày ở trạng thái hiện tại tô đỏ khi quá N ngày (Cài đặt bán hàng BH17 của kế toán).

const FILTERS: { value: DeliveryFilter; label: string }[] = [
  { value: 'open', label: 'Chưa giao xong' },
  { value: 'stale', label: 'Treo quá hạn' },
  { value: 'waiting', label: 'Chờ lấy hàng' },
  { value: 'shipping', label: 'Đang giao' },
  { value: 'delivered', label: 'Đã giao' },
  { value: 'failed', label: 'Không thành' },
  { value: 'any', label: 'Tất cả' },
]
const STATUS_TONE: Record<DeliveryStatus, string> = {
  waiting: 'bg-amber-100 text-amber-800', shipping: 'bg-sky-100 text-sky-800', delivered: 'bg-emerald-100 text-emerald-800', failed: 'bg-red-100 text-red-800',
}
const dmy = (d: string) => d.split('-').reverse().join('/')

type Meta = { staleDays?: number; sums?: { deliveries: number; fee: number; stale: number } }

export default function DeliveriesPage() {
  const qc = useQueryClient()
  const [filter, setFilter] = useState<DeliveryFilter>('open')
  const [q, setQ] = useState('')
  const [acting, setActing] = useState<{ row: DeliveryRow; to: DeliveryStatus | null } | null>(null)
  const [returning, setReturning] = useState<string | null>(null)
  const list = useQuery({
    queryKey: ['deliveries', filter, q],
    queryFn: async ({ signal }) => {
      const r = await request<DeliveryRow[]>('/pos/deliveries', { query: { status: filter, ...(q.trim() ? { q: q.trim() } : {}), pageSize: 200 }, signal })
      return { rows: r.data, meta: (r.meta ?? {}) as Meta }
    },
  })
  const rows = list.data?.rows ?? []
  const meta = list.data?.meta
  return (
    <PageShell
      title="Đơn giao"
      note={`Đơn bán có giao hàng (khách đã trả trước). Bấm bước kế tiếp khi hãng lấy / giao xong. Treo = quá ${meta?.staleDays ?? 5} ngày chưa đổi trạng thái.`}
      actions={<RefreshButton fetching={list.isFetching} onClick={() => void list.refetch()} />}
      filters={
        <>
          <Select aria-label="Trạng thái giao" value={filter} onChange={(e) => setFilter(e.target.value as DeliveryFilter)}>
            {FILTERS.map((f) => (
              <option key={f.value} value={f.value}>{f.label}</option>
            ))}
          </Select>
          <Input aria-label="Tìm" className="w-64" placeholder="Mã đơn, SĐT, người nhận, mã vận đơn" value={q} onChange={(e) => setQ(e.target.value)} />
          {!!meta?.sums?.stale && (
            <button type="button" className="ml-auto rounded bg-red-100 px-2 py-1 text-sm text-red-800" onClick={() => setFilter('stale')} title="Đơn Chờ lấy / Đang giao quá N ngày — bấm để lọc">
              {meta.sums.stale} đơn treo quá {meta.staleDays} ngày
            </button>
          )}
        </>
      }
    >
      <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được đơn giao" onRetry={() => void list.refetch()} loadingText="Đang tải đơn giao…" empty={false}>
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead>Mã đơn</TableHead>
              <TableHead>Ngày bán</TableHead>
              <TableHead>Người nhận</TableHead>
              <TableHead>Địa chỉ</TableHead>
              <TableHead className="text-right" title="Phí ship thu khách (đã gồm trong tổng đơn)">Phí ship</TableHead>
              <TableHead className="text-right">Tổng đơn</TableHead>
              <TableHead title="Đơn QR chưa nhận tiền thì chưa giao được">Thu tiền</TableHead>
              <TableHead>Hãng · mã vận đơn</TableHead>
              <TableHead>Trạng thái</TableHead>
              <TableHead className="text-right" title="Số ngày ở trạng thái hiện tại — đỏ khi quá N ngày (BH17)">Số ngày</TableHead>
              <TableHead className="text-center">Thao tác</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.length === 0 && <EmptyRow colSpan={11}>Không có đơn giao nào.</EmptyRow>}
            {rows.map((r) => (
              <TableRow key={r.orderId} data-testid={`delivery-${r.orderCode}`}>
                <TableCell className="font-medium">{r.orderCode}</TableCell>
                <TableCell>{dmy(r.businessDate)}</TableCell>
                <TableCell title={r.note ? `Ghi chú: ${r.note}` : undefined}>{r.receiver}<div className="text-xs text-muted-foreground">{r.phone}</div></TableCell>
                <TableCell className="max-w-64 whitespace-normal">{r.address}</TableCell>
                <TableCell className="text-right">{formatVnd(r.fee)}</TableCell>
                <TableCell className="text-right">{formatVnd(r.total)}</TableCell>
                <TableCell className={cn(r.orderStatus !== 'completed' && 'text-destructive')}>{paidText(r.orderStatus)}</TableCell>
                <TableCell>{[r.carrier, r.trackingNo].filter(Boolean).join(' · ') || '—'}</TableCell>
                <TableCell title={r.failReason ? `Lý do: ${r.failReason}` : undefined}>
                  <span className={cn('rounded px-1.5 py-0.5 text-xs', STATUS_TONE[r.status])}>{DELIVERY_STATUS_LABEL[r.status]}</span>
                </TableCell>
                <TableCell className={cn('text-right', r.stale && 'font-semibold text-destructive')}>{r.days}</TableCell>
                <TableCell className="whitespace-nowrap text-center">
                  {DELIVERY_NEXT[r.status].map((to) => (
                    <Button key={to} size="sm" variant={to === 'failed' ? 'outline' : 'default'} className="mr-1" onClick={() => setActing({ row: r, to })}>
                      {DELIVERY_STATUS_LABEL[to]}
                    </Button>
                  ))}
                  {(r.status === 'waiting' || r.status === 'shipping') && (
                    <Button size="sm" variant="ghost" onClick={() => setActing({ row: r, to: null })} title="Sửa hãng / mã vận đơn">Sửa</Button>
                  )}
                  {r.status === 'failed' && (
                    <Button size="sm" variant="outline" onClick={() => setReturning(r.orderId)} title="Lập phiếu trả + hoàn tiền (không tính hạn trả)">Trả hàng</Button>
                  )}
                </TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      </PageState>
      {acting && (
        <StepDialog
          row={acting.row}
          to={acting.to}
          onClose={() => setActing(null)}
          onDone={(row) => {
            setActing(null)
            void qc.invalidateQueries({ queryKey: ['deliveries'] })
            if (row.status === 'failed') toast.info(`Đơn ${row.orderCode} giao không thành — bấm "Trả hàng" để lập phiếu trả và hoàn tiền (không tính hạn trả).`)
            else toast.success(`Đơn ${row.orderCode}: ${DELIVERY_STATUS_LABEL[row.status]}`)
          }}
        />
      )}
      <ReturnDialog orderId={returning} onClose={() => { setReturning(null); void qc.invalidateQueries({ queryKey: ['deliveries'] }) }} />
    </PageShell>
  )
}

function StepDialog({ row, to, onClose, onDone }: { row: DeliveryRow; to: DeliveryStatus | null; onClose: () => void; onDone: (row: DeliveryRow) => void }) {
  const [carrier, setCarrier] = useState(row.carrier)
  const [trackingNo, setTrackingNo] = useState(row.trackingNo)
  const [note, setNote] = useState('')
  const [busy, setBusy] = useState(false)
  const [key] = useState(() => uuidv7())
  const block = to ? stepBlock(row, to, { carrier, note }) : null
  async function submit() {
    if (block) return
    setBusy(true)
    try {
      const r = await api.post<DeliveryRow>(`/pos/deliveries/${row.orderId}`, {
        ...(to ? { status: to } : {}), carrier: carrier.trim().toUpperCase(), trackingNo: trackingNo.trim(), ...(note.trim() ? { note: note.trim() } : {}),
      }, { idempotencyKey: key })
      onDone(r.data)
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không cập nhật được đơn giao.')
    } finally {
      setBusy(false)
    }
  }
  const title = to ? `${row.orderCode}: ${DELIVERY_STATUS_LABEL[row.status]} → ${DELIVERY_STATUS_LABEL[to]}` : `${row.orderCode}: sửa hãng / mã vận đơn`
  return (
    <Dialog open onOpenChange={(o) => { if (!o) onClose() }}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{title}</DialogTitle>
          <DialogDescription>{row.receiver} · {row.phone} · {row.address}</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3">
          {to !== 'delivered' && to !== 'failed' && (
            <div className="grid grid-cols-2 gap-3">
              <div className="grid gap-1">
                <Label htmlFor="step-carrier">Hãng vận chuyển</Label>
                <Input id="step-carrier" autoFocus value={carrier} onChange={(e) => setCarrier(e.target.value)} placeholder="GHN, GHTK, VTP, SHOP…" />
              </div>
              <div className="grid gap-1">
                <Label htmlFor="step-tracking">Mã vận đơn</Label>
                <Input id="step-tracking" value={trackingNo} onChange={(e) => setTrackingNo(e.target.value)} />
              </div>
            </div>
          )}
          <div className="grid gap-1">
            <Label htmlFor="step-note">{to === 'failed' ? 'Lý do giao không thành' : 'Ghi chú (tuỳ chọn)'}</Label>
            <Input id="step-note" autoFocus={to === 'failed' || to === 'delivered'} value={note} onChange={(e) => setNote(e.target.value)}
              placeholder={to === 'failed' ? 'Khách không nhận, nhận một phần, sai địa chỉ…' : ''} />
          </div>
          {to === 'failed' && <p className="text-sm text-muted-foreground">Sau đó bấm "Trả hàng" để trả các dòng khách không nhận và hoàn tiền — không tính hạn trả.</p>}
          {block && <p className="text-sm text-destructive" role="alert">{block}</p>}
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose}>Đóng</Button>
          <Button disabled={busy || !!block} onClick={() => void submit()}>{to ? DELIVERY_STATUS_LABEL[to] : 'Lưu'}</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
