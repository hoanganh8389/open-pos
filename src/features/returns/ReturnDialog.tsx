import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd, uuidv7 } from '@tgs/pos-core'
import { ApiError, request } from '@/api/client'
import { useBootstrap } from '@/api/hooks'
import { useReturnable } from '@/api/hooks/backoffice'
import type { ReturnOrder } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { NumberCell } from '@/shared/ui/NumberCell'
import { Select } from '@/shared/ui/page'
import { refundFor } from './refund'

// Hoàn hàng từ đơn cũ (POS cũ: prepare_return_order → commit_return_order). Chọn số lượng từng dòng, tiền hoàn tính
// sẵn theo số khách đã trả; hoàn bằng tiền mặt hoặc chuyển khoản. Đổi hàng (hoàn + bán mới cùng lúc) chưa làm:
// chờ phòng kế toán chốt luật tính lại khuyến mãi (câu G1, G2).

type Props = { orderId: string | null; onClose: () => void; onDone?: (r: ReturnOrder) => void }

export function ReturnDialog({ orderId, onClose, onDone }: Props) {
  return (
    <Dialog open={orderId !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-3xl">{orderId && <ReturnForm key={orderId} orderId={orderId} onClose={onClose} onDone={onDone} />}</DialogContent>
    </Dialog>
  )
}

function ReturnForm({ orderId, onClose, onDone }: { orderId: string; onClose: () => void; onDone?: (r: ReturnOrder) => void }) {
  const info = useReturnable(orderId)
  const boot = useBootstrap()
  const queryClient = useQueryClient()
  const methods = (boot.data?.paymentMethods ?? []).filter((m) => m.kind === 'cash' || m.kind === 'transfer')
  const [qty, setQty] = useState<Record<string, number>>({})
  const [method, setMethod] = useState('')
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  // Một lần mở hộp = một phiếu hoàn: bấm lại (mạng chập chờn) gửi cùng id + key, server không tạo hai phiếu.
  const [ids] = useState(() => ({ id: uuidv7(), key: uuidv7() }))
  const [sending, setSending] = useState(false)

  const lines = info.data?.lines ?? []
  const picked = lines.filter((l) => (qty[l.lineId] ?? 0) > 0)
  const total = picked.reduce((t, l) => t + refundFor(l, qty[l.lineId]!), 0)
  const refundMethod = method || methods[0]?.code || ''

  async function submit() {
    if (!picked.length) return toast.error('Chọn số lượng cần hoàn.')
    if (!reason.trim()) return toast.error('Nhập lý do hoàn.')
    setSending(true)
    try {
      const body = { id: ids.id, orderId, lines: picked.map((l) => ({ lineId: l.lineId, qty: qty[l.lineId]! })), refundMethod, reason: reason.trim(), ...(note.trim() ? { note: note.trim() } : {}) }
      const { data } = await request<ReturnOrder>('/pos/returns', { method: 'POST', body, idempotencyKey: ids.key })
      toast.success(`Đã hoàn ${data.code}: trả khách ${formatVnd(data.refundTotal)}đ`)
      for (const key of [['orders'], ['returns'], ['stock'], ['shift'], ['dashboard']]) void queryClient.invalidateQueries({ queryKey: key })
      onDone?.(data)
      onClose()
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : 'Không gửi được phiếu hoàn, thử lại.')
    } finally {
      setSending(false)
    }
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>Hoàn hàng đơn {info.data?.order.code}</DialogTitle>
        <DialogDescription>
          {info.data ? `${info.data.order.customer.id ? info.data.order.customer.name : 'Khách lẻ'} · đã trả ${formatVnd(info.data.order.total)}đ` : 'Đang tải…'}
        </DialogDescription>
      </DialogHeader>
      {info.data?.warnings.map((w) => (
        <p key={w} role="note" className="rounded-md bg-warning/20 px-3 py-2 text-sm">
          {w}
        </p>
      ))}
      <Table className="text-dense">
        <TableHeader>
          <TableRow>
            <TableHead>Hàng</TableHead>
            <TableHead className="text-right">Đã bán</TableHead>
            <TableHead className="text-right">Đã hoàn</TableHead>
            <TableHead className="w-24 text-right">Hoàn lần này</TableHead>
            <TableHead className="text-right">Tiền hoàn</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {lines.map((l) => (
            <TableRow key={l.lineId}>
              <TableCell className="whitespace-normal">
                {l.isGift && (
                  <Badge variant="secondary" className="mr-1">
                    Quà
                  </Badge>
                )}
                {l.name}
                <div className="text-xs text-muted-foreground">
                  {l.sku} · {l.unitName}
                </div>
              </TableCell>
              <TableCell className="text-right">{l.soldQty}</TableCell>
              <TableCell className="text-right">{l.returnedQty}</TableCell>
              <TableCell>
                {l.returnableQty > 0 ? (
                  <NumberCell
                    aria-label={`Hoàn ${l.sku}`}
                    value={qty[l.lineId]}
                    placeholder="0"
                    onCommit={(v) => setQty((q) => ({ ...q, [l.lineId]: Math.min(Math.max(v ?? 0, 0), l.returnableQty) }))}
                  />
                ) : (
                  <span className="block text-right text-muted-foreground">Hết</span>
                )}
              </TableCell>
              <TableCell className="text-right">{formatVnd(refundFor(l, qty[l.lineId] ?? 0))}</TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
      <div className="grid gap-2 sm:grid-cols-3">
        <label className="text-sm">
          Hoàn bằng
          <Select aria-label="Hoàn bằng" className="mt-1 w-full" value={refundMethod} onChange={(e) => setMethod(e.target.value)}>
            {methods.map((m) => (
              <option key={m.code} value={m.code}>
                {m.name}
              </option>
            ))}
          </Select>
        </label>
        <label className="text-sm">
          Lý do
          <Input aria-label="Lý do hoàn" className="mt-1" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Hàng lỗi, khách đổi ý…" />
        </label>
        <label className="text-sm">
          Ghi chú
          <Input aria-label="Ghi chú hoàn" className="mt-1" value={note} onChange={(e) => setNote(e.target.value)} />
        </label>
      </div>
      <DialogFooter className="items-center">
        <span className="mr-auto text-base font-semibold">Trả khách: {formatVnd(total)}đ</span>
        <Button variant="outline" onClick={onClose}>
          Đóng
        </Button>
        <Button disabled={sending || !picked.length} onClick={() => void submit()}>
          {sending && <Loader2 className="animate-spin" />} Xác nhận hoàn
        </Button>
      </DialogFooter>
    </>
  )
}
