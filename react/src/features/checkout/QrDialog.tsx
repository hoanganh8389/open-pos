import { useEffect, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { Loader2, QrCode } from 'lucide-react'
import { formatVnd, uuidv7 } from '@tgs/pos-core'
import { api, ApiError } from '@/api/client'
import { qrGateway, type QrSession } from '@/api/qrGateway'
import type { Order } from '@/api/types'
import { Button } from '@/components/ui/button'
import { secondsLeft, skewMessage, skewWarn, useClockSkew } from '@/core/clockSkew'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'

// Hộp QR chuyển khoản (C2; docs 10 Q2 = B, QRa–c duyệt 05/11).
// - Mã QR do cổng WP tạo theo tài khoản của shop; hộp hỏi trạng thái 3 giây một lần, WP tự kiểm ngân hàng và tự báo
//   module pos. Máy bán không tự báo đã trả.
// - "Đã thanh toán": thu ngân tự xem tài khoản merchant rồi bấm, có ô ghi chú; WP lưu ai bấm, lúc nào, đã chờ bao lâu.
//   Mã đã hết hạn vẫn bấm được trong ngày bán nếu còn đủ hàng (module pos kiểm).
// - "Tạo mã mới": module pos gia hạn giữ tồn, rồi cổng WP sinh mã mới theo hạn đó.
// - Đóng hộp: đơn vẫn chờ; mở lại ở màn Đơn hàng.

type Props = {
  order: Order | null
  onPaid: (order: Order) => void
  onCancelled: (order: Order) => void
  onClose: () => void
}

const POLL_MS = 3000

export function QrDialog({ order, onPaid, onCancelled, onClose }: Props) {
  return (
    <Dialog open={order !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-xl" onInteractOutside={(e) => e.preventDefault()}>
        {order && <QrPanel key={order.id} order={order} onPaid={onPaid} onCancelled={onCancelled} onClose={onClose} />}
      </DialogContent>
    </Dialog>
  )
}

function useNow(ms = 1000) {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), ms)
    return () => clearInterval(t)
  }, [ms])
  return now
}

function errorText(e: unknown) {
  return e instanceof ApiError ? e.message : 'Có lỗi, thử lại'
}

function QrPanel({ order: initial, onPaid, onCancelled, onClose }: Omit<Props, 'order'> & { order: Order }) {
  const qc = useQueryClient()
  const [order, setOrder] = useState(initial)
  const [opened, setOpened] = useState<QrSession | null>(null)
  const [openError, setOpenError] = useState<string | null>(null)
  const [busy, setBusy] = useState<null | 'confirm' | 'renew' | 'cancel'>(null)
  const [confirming, setConfirming] = useState(false)
  const [note, setNote] = useState('')
  const [askCancel, setAskCancel] = useState(false)
  const [imgFailed, setImgFailed] = useState(false)
  const now = useNow()
  const qr = order.qr!

  // Mở hộp: lấy (hoặc tạo) mã QR ở cổng WP theo hạn giữ tồn hiện tại của đơn.
  useEffect(() => {
    let alive = true
    qrGateway
      .open({ orderId: order.id, code: order.code, amount: qr.amount, expiresAt: qr.expiresAt })
      .then((s) => alive && setOpened(s))
      .catch((e) => alive && setOpenError(errorText(e)))
    return () => {
      alive = false
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps -- chỉ mở một lần cho mỗi đơn; tạo mã mới tự đặt lại
  }, [order.id])

  const status = useQuery({
    queryKey: ['qr', order.id, opened?.paymentId],
    queryFn: () => qrGateway.status(order.id),
    enabled: !!opened,
    refetchInterval: (q) => (q.state.data?.status === 'paid' || q.state.data?.status === 'cancelled' ? false : POLL_MS),
    retry: false,
  })
  const session = status.data?.paymentId === opened?.paymentId ? (status.data ?? opened) : opened

  // NT-BH-009: website chưa tự gọi module được (khoá app chỉ xin quyền Core) → máy bán chuyển tiếp xác nhận, ghi nguồn.
  async function confirmKetoan(source: 'bank' | 'manual', note?: string) {
    const { data: fresh } = await api.post<Order>(
      `/pos/orders/${order.id}/qr/confirm`,
      { source, amount: qr.amount, ...(session?.paymentId ? { paymentRef: session.paymentId } : {}), ...(note ? { note } : {}) },
      { idempotencyKey: `qr-confirm-${order.id}` },
    )
    void qc.invalidateQueries({ queryKey: ['orders'] })
    void qc.invalidateQueries({ queryKey: ['stock'] })
    return fresh
  }

  async function finishPaid(source: 'bank' | 'manual', note?: string) {
    onPaid(await confirmKetoan(source, note))
  }

  useEffect(() => {
    if (session?.status === 'paid') void finishPaid('bank').catch((e) => toast.error(errorText(e)))
    // eslint-disable-next-line react-hooks/exhaustive-deps -- chạy khi trạng thái đổi sang đã trả
  }, [session?.status, session?.notify])

  // [2026-11-28 Võ Hoàng] Bấm "Xác nhận đã nhận tiền": kế toán xác nhận TRƯỚC (ghi người bấm, giờ, ghi chú; kế toán từ chối —
  // vd quá ngày bán — thì dừng, cổng QR không bị đánh dấu đã trả). Xong mới ghi đã trả ở cổng QR website (relayed: không báo
  // lại kế toán). Trước đây gọi cổng trước, cổng báo "Chưa cấu hình TGS_POS_API_URL" nên không bao giờ tới kế toán.
  async function confirmPaid() {
    setBusy('confirm')
    try {
      const fresh = await confirmKetoan('manual', note)
      await qrGateway.confirm(order.id, note, true).catch((e) =>
        toast.warning(`Đơn đã hoàn tất ở kế toán, nhưng cổng QR website chưa ghi đã trả: ${errorText(e)}`),
      )
      onPaid(fresh)
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      setBusy(null)
    }
  }

  async function renew() {
    setBusy('renew')
    try {
      const r = await api.post<Order>(`/pos/orders/${order.id}/qr/renew`, {}, { idempotencyKey: uuidv7() })
      const s = await qrGateway.regenerate(order.id, r.data.qr!.expiresAt)
      setOrder(r.data)
      setOpened(s)
      setImgFailed(false)
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      setBusy(null)
    }
  }

  async function cancel() {
    setBusy('cancel')
    try {
      const r = await api.post<Order>(`/pos/orders/${order.id}/cancel`, {}, { idempotencyKey: uuidv7() })
      // Chỉ huỷ mã ở cổng khi mã đã tạo (không thì cổng trả 404 thừa). Đơn đã huỷ ở kế toán — huỷ mã hỏng thì mã tự hết hạn.
      if (opened) {
        await qrGateway.cancel(order.id).catch((e) => toast.warning(`Đã huỷ đơn, nhưng chưa huỷ được mã QR ở cổng: ${errorText(e)}`))
      }
      void qc.invalidateQueries({ queryKey: ['orders'] })
      void qc.invalidateQueries({ queryKey: ['stock'] })
      toast.success(`Đã huỷ đơn ${order.code}, hàng giữ cho đơn đã nhả.`)
      onCancelled(r.data)
    } catch (e) {
      toast.error(errorText(e))
    } finally {
      setBusy(null)
    }
  }

  // [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: đếm ngược theo giờ máy chủ kế toán (giờ máy + độ lệch đo được) — hạn mã do
  // máy chủ đặt theo giờ của nó; máy chủ / máy thu ngân lệch giờ thì trước đây báo hết hạn ngay. Lệch > 1 phút → cảnh báo đỏ (đóng góp)
  const skewMs = useClockSkew((s) => s.skewMs)
  const left = secondsLeft(session?.expiresAt ?? qr.expiresAt, now, skewMs)
  const expired = left === 0 || session?.status === 'expired'
  const isSplit = order.payment.mode === 'split'

  return (
    <>
      <DialogHeader>
        <DialogTitle className="flex items-center gap-2">
          <QrCode className="size-5" /> Chuyển khoản đơn {order.code}
        </DialogTitle>
        <DialogDescription>
          {isSplit ? `Phần QR ${formatVnd(qr.amount)}đ / tổng đơn ${formatVnd(order.total)}đ. ` : ''}
          Khách quét mã, giữ nguyên nội dung chuyển khoản. Tiền về, đơn tự chốt.
        </DialogDescription>
      </DialogHeader>

      {skewWarn(skewMs) && (
        <p role="alert" data-testid="qr-clock-skew" className="rounded-md border border-destructive bg-destructive/10 p-3 text-sm font-medium text-destructive">
          {skewMessage(skewMs!)}
        </p>
      )}

      {openError ? (
        <p role="alert" className="rounded-md bg-destructive/10 p-3 text-sm text-destructive">
          Không tạo được mã QR: {openError}
        </p>
      ) : !session ? (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
          <Loader2 className="size-4 animate-spin" /> Đang tạo mã QR…
        </p>
      ) : (
        <div className="grid gap-4 sm:grid-cols-[220px_1fr]">
          <div className="flex aspect-square items-center justify-center rounded-md border bg-white p-2">
            {imgFailed ? (
              <p className="p-2 text-center text-xs text-muted-foreground">Không tải được ảnh QR. Khách chuyển khoản theo số tài khoản bên cạnh.</p>
            ) : (
              <img src={session.imageUrl} alt={`Mã QR chuyển khoản ${formatVnd(session.amount)}đ`} className={expired ? 'opacity-20' : ''} onError={() => setImgFailed(true)} />
            )}
          </div>
          <dl className="space-y-1 text-sm">
            <div>
              <dt className="text-muted-foreground">Số tiền</dt>
              <dd className="text-2xl font-semibold" data-testid="qr-amount">
                {formatVnd(session.amount)}đ
              </dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Nội dung chuyển khoản</dt>
              <dd className="font-mono font-medium" data-testid="qr-content">
                {session.content}
              </dd>
            </div>
            <div>
              <dt className="text-muted-foreground">Tài khoản</dt>
              <dd>
                {session.bankName} · {session.accountNo}
                <br />
                {session.accountName}
              </dd>
            </div>
            <div aria-live="polite" className="pt-2" data-testid="qr-status">
              {session.status === 'amount_mismatch' ? (
                <span className="text-destructive">{session.message ?? 'Có giao dịch đúng mã phiếu nhưng sai số tiền.'} Kiểm tra tài khoản merchant.</span>
              ) : expired ? (
                <span className="text-destructive">Mã đã hết hạn, đã nhả hàng giữ. Tạo mã mới, hoặc bấm "Đã thanh toán" nếu tiền đã về.</span>
              ) : (
                <span>
                  Đang chờ tiền về… còn {Math.floor(left / 60)}:{String(left % 60).padStart(2, '0')}
                </span>
              )}
              {session.notify === 'rejected' && <span className="block text-destructive">{session.message}</span>}
            </div>
          </dl>
        </div>
      )}

      {confirming && (
        <div className="space-y-2 rounded-md border p-3">
          <p className="text-sm">
            Chỉ bấm khi đã thấy tiền về trên tài khoản merchant. Hệ thống ghi lại người bấm và thời điểm.
          </p>
          <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder="Ghi chú (vd: thấy GD 14:05 trên merchant)" aria-label="Ghi chú xác nhận" />
          <div className="flex justify-end gap-2">
            <Button variant="ghost" onClick={() => setConfirming(false)}>
              Thôi
            </Button>
            <Button disabled={busy !== null} onClick={() => void confirmPaid()}>
              {busy === 'confirm' ? 'Đang xác nhận…' : 'Xác nhận đã nhận tiền'}
            </Button>
          </div>
        </div>
      )}

      <DialogFooter className="gap-2 sm:justify-between">
        <Button variant="destructive" disabled={busy !== null} onClick={() => setAskCancel(true)}>
          Huỷ đơn
        </Button>
        <div className="flex flex-wrap gap-2">
          <Button variant="outline" onClick={onClose}>
            Đóng
          </Button>
          <Button variant="outline" disabled={busy !== null || !session} onClick={() => void renew()}>
            {busy === 'renew' ? 'Đang tạo…' : 'Tạo mã mới'}
          </Button>
          <Button disabled={busy !== null || !session || confirming} onClick={() => setConfirming(true)}>
            Đã thanh toán
          </Button>
        </div>
      </DialogFooter>

      <ConfirmDialog
        open={askCancel}
        onOpenChange={setAskCancel}
        title={`Huỷ đơn ${order.code}?`}
        description={isSplit ? 'Các phần đã thu bằng hình thức khác phải trả lại khách.' : 'Hàng đang giữ cho đơn được nhả ra.'}
        confirmLabel="Huỷ đơn"
        destructive
        onConfirm={() => void cancel()}
      />
    </>
  )
}
