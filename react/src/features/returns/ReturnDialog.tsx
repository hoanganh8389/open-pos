import { useMemo, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useQueryClient } from '@tanstack/react-query'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd, requiredGiftReturns, uuidv7 } from '@tgs/pos-core'
import { ApiError, request } from '@/api/client'
import { useBootstrap } from '@/api/hooks'
import { useReturnable } from '@/api/hooks/backoffice'
import type { ReturnDraft, ReturnOrder } from '@/api/types'
import { useCart } from '@/features/cart/store'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { NumberCell } from '@/shared/ui/NumberCell'
import { Select } from '@/shared/ui/page'
import { refundFor } from './refund'
import { CONDITION_LABEL, returnErrorMessage, taxInvoiceNotice, type ReturnCondition } from './returnErrors'

// Hoàn hàng từ đơn cũ (POS cũ: prepare_return_order → commit_return_order). Chọn số lượng từng dòng, tiền hoàn tính
// sẵn theo số khách đã trả; hoàn bằng tiền mặt hoặc chuyển khoản.
// #22 (họp kế toán 04/11): quà trả theo hàng chính (tự điền số quà phải trả); quá hạn đổi trả phải có người duyệt + lý
// do; đơn của shop khác chỉ hoàn được khi cùng MST. "Đổi hàng": giữ phiếu hoàn này làm phần đối trừ, mở hoá đơn mới ở
// màn bán; khi thanh toán, phiếu hoàn + đơn mới gửi cùng lúc (POST /pos/exchanges).
// NT-BH-024: mỗi dòng chọn tình trạng (Nguyên vẹn → kho bán; Lỗi – hết hạn → kho hàng trả lại của cửa hàng); quà đổi điểm
// không trả được; đơn đã xuất hoá đơn có MST thì không trả / đổi ở quầy (chuyển kế toán).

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
  const [cond, setCond] = useState<Record<string, ReturnCondition>>({})
  const [method, setMethod] = useState('')
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  // Một lần mở hộp = một phiếu hoàn: bấm lại (mạng chập chờn) gửi cùng id + key, server không tạo hai phiếu.
  const [ids] = useState(() => ({ id: uuidv7(), key: uuidv7() }))
  const [sending, setSending] = useState(false)
  const [approvedBy, setApprovedBy] = useState('')
  const [approvalNote, setApprovalNote] = useState('')
  const navigate = useNavigate()

  const lines = useMemo(() => info.data?.lines ?? [], [info.data])
  // Quà phải trả kèm theo số hàng chính đang chọn (cùng hàm với server).
  const need = useMemo(
    () =>
      requiredGiftReturns(
        lines.filter((l) => !l.loyaltyGift).map((l) => ({ lineId: l.lineId, sku: l.sku, isGift: l.isGift, ...(l.promotionId ? { promotionId: l.promotionId } : {}), soldQty: l.soldQty, returnedQty: l.returnedQty })),
        new Map(Object.entries(qty)),
        (id) => info.data?.promoSkus?.[String(id)] ?? null,
      ),
    [lines, qty, info.data],
  )
  const effQty = (lineId: string) => Math.max(qty[lineId] ?? 0, need.get(lineId) ?? 0)
  const picked = lines.filter((l) => effQty(l.lineId) > 0)
  const total = picked.reduce((t, l) => t + refundFor(l, effQty(l.lineId)), 0)
  // Mặc định hoàn tiền mặt như POS cũ (danh mục kế toán có thể xếp chuyển khoản lên trước).
  const refundMethod = method || methods.find((m) => m.kind === 'cash')?.code || methods[0]?.code || ''
  const taxInvoice = info.data?.taxInvoice ?? null
  const blockers = info.data?.blockers ?? []
  // Câu MST hiện riêng (ngắn, chỉ việc cho thu ngân); vẫn tính là lý do chặn.
  const shownBlockers = taxInvoice ? blockers.filter((b) => b.code !== 'TAX_INVOICE') : blockers
  const blocked = blockers.length > 0 || taxInvoice !== null
  // Server báo null = cửa hàng chưa khai kho hàng trả lại (máy chủ cũ không gửi trường này → không khoá).
  const noBadWarehouse = info.data?.badWarehouse === null
  const late = !!info.data?.late
  const approvalOk = !late || (approvedBy.trim() !== '' && approvalNote.trim() !== '')

  function draftFor(refund: string): ReturnDraft {
    return {
      id: ids.id,
      orderId,
      lines: picked.map((l) => ({ lineId: l.lineId, qty: effQty(l.lineId), condition: cond[l.lineId] ?? 'good' })),
      refundMethod: refund,
      reason: reason.trim(),
      ...(note.trim() ? { note: note.trim() } : {}),
      ...(late ? { approval: { by: approvedBy.trim(), note: approvalNote.trim() } } : {}),
    }
  }

  function exchange() {
    if (blocked) return
    if (!picked.length) return toast.error('Chọn hàng khách trả.')
    if (!reason.trim()) return toast.error('Nhập lý do đổi.')
    if (!approvalOk) return toast.error('Quá hạn đổi trả: nhập người duyệt và lý do.')
    useCart.getState().startExchange({ returnDraft: draftFor('doi_tru'), credit: total, orderCode: info.data?.order.code ?? '' })
    onClose()
    void navigate('/')
    toast.message(`Đổi hàng: chọn hàng mới; tiền hàng trả ${formatVnd(total)}đ được trừ khi thanh toán.`)
  }

  async function submit() {
    if (blocked) return
    if (!picked.length) return toast.error('Chọn số lượng cần hoàn.')
    if (!reason.trim()) return toast.error('Nhập lý do hoàn.')
    if (!approvalOk) return toast.error('Quá hạn đổi trả: nhập người duyệt và lý do.')
    setSending(true)
    try {
      const body = draftFor(refundMethod)
      const { data } = await request<ReturnOrder>('/pos/returns', { method: 'POST', body, idempotencyKey: ids.key })
      toast.success(`Đã hoàn ${data.code}: trả khách ${formatVnd(data.refundTotal)}đ`)
      for (const key of [['orders'], ['returns'], ['stock'], ['shift'], ['dashboard']]) void queryClient.invalidateQueries({ queryKey: key })
      onDone?.(data)
      onClose()
    } catch (e) {
      const nameOf = (sku: string) => lines.find((l) => l.sku === sku)?.name ?? sku
      toast.error(e instanceof ApiError ? (returnErrorMessage(e.code, e.details, nameOf) ?? e.message) : 'Không gửi được phiếu hoàn, thử lại.')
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
          {info.data?.order.branch && info.data.order.branch.code !== boot.data?.branch.code ? ` · đơn bán ở ${info.data.order.branch.name}` : ''}
          {info.data ? ` · hạn đổi trả ${info.data.deadline.split('-').reverse().join('/')}` : ''}
        </DialogDescription>
      </DialogHeader>
      {taxInvoice && (
        <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm font-medium text-destructive">
          {taxInvoiceNotice(taxInvoice.taxCode)}
        </p>
      )}
      {shownBlockers.map((b) => (
        <p key={b.code} role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
          {b.message}
        </p>
      ))}
      {late && (
        <div className="grid gap-2 rounded-md bg-warning/20 p-3 text-sm sm:grid-cols-2">
          <p className="sm:col-span-2">Quá hạn đổi trả: shop không tự hoàn được. Cần bộ phận kinh doanh duyệt — ghi lại người duyệt và lý do.</p>
          <Input aria-label="Người duyệt" placeholder="Người duyệt (bộ phận kinh doanh)" value={approvedBy} onChange={(e) => setApprovedBy(e.target.value)} />
          <Input aria-label="Lý do duyệt" placeholder="Lý do duyệt (vd lỗi nhà sản xuất)" value={approvalNote} onChange={(e) => setApprovalNote(e.target.value)} />
        </div>
      )}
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
            <TableHead className="w-36">Tình trạng</TableHead>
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
                {l.loyaltyGift ? (
                  <span className="block text-right text-xs text-muted-foreground">Không trả được (quà đổi điểm)</span>
                ) : l.returnableQty > 0 ? (
                  <NumberCell
                    aria-label={`Hoàn ${l.sku}`}
                    value={need.has(l.lineId) ? effQty(l.lineId) : qty[l.lineId]}
                    placeholder="0"
                    onCommit={(v) => setQty((q) => ({ ...q, [l.lineId]: Math.min(Math.max(v ?? 0, 0), l.returnableQty) }))}
                  />
                ) : (
                  <span className="block text-right text-muted-foreground">Hết</span>
                )}
              </TableCell>
              <TableCell>
                {!l.loyaltyGift && l.returnableQty > 0 && (
                  <Select
                    aria-label={`Tình trạng ${l.sku}`}
                    className="w-full"
                    value={cond[l.lineId] ?? 'good'}
                    disabled={blocked}
                    onChange={(e) => setCond((c) => ({ ...c, [l.lineId]: e.target.value as ReturnCondition }))}
                  >
                    <option value="good">{CONDITION_LABEL.good}</option>
                    <option value="bad" disabled={noBadWarehouse}>
                      {CONDITION_LABEL.bad}
                      {noBadWarehouse ? ' (shop chưa có kho hàng lỗi)' : ''}
                    </option>
                  </Select>
                )}
              </TableCell>
              <TableCell className="text-right">
                {formatVnd(refundFor(l, effQty(l.lineId)))}
                {need.has(l.lineId) && <div className="text-xs text-warning-foreground">quà trả theo</div>}
              </TableCell>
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
        <Button variant="outline" disabled={sending || !picked.length || blocked} onClick={exchange}>
          Đổi hàng
        </Button>
        <Button disabled={sending || !picked.length || blocked} onClick={() => void submit()}>
          {sending && <Loader2 className="animate-spin" />} Xác nhận hoàn
        </Button>
      </DialogFooter>
    </>
  )
}
