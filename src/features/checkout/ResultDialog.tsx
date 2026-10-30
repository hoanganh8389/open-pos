import { CheckCircle2 } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import type { SubmitOrderResult } from '@/api/orders'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'

// Báo chốt đơn xong: số phiếu, tổng, tiền khách đưa, tiền thối. Enter = bán đơn mới.
// In bill làm sau (features/receipt).

export function ResultDialog({ result, onClose }: { result: SubmitOrderResult | null; onClose: () => void }) {
  const order = result?.order
  const cashGiven = order?.payment.mode === 'cash' ? order.payment.cashGiven : undefined
  return (
    <Dialog open={result !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <CheckCircle2 className="size-6 text-success" /> Đã chốt đơn {order?.code}
          </DialogTitle>
          <DialogDescription>
            {result?.replayed ? 'Đơn đã được tạo ở lần gửi trước, máy chủ trả lại đúng đơn đó.' : 'Đơn đã lưu, tồn đã trừ.'}
          </DialogDescription>
        </DialogHeader>
        {order && (
          <dl className="space-y-1 text-sm">
            <div className="flex justify-between">
              <dt>Khách</dt>
              <dd>{order.customer.id ? `${order.customer.name} · ${order.customer.phone}` : 'Khách lẻ'}</dd>
            </div>
            <div className="flex justify-between">
              <dt>Số dòng hàng</dt>
              <dd>{order.lines.length}</dd>
            </div>
            <div className="flex justify-between">
              <dt>Tiền hàng / thuế</dt>
              <dd>
                {formatVnd(order.subtotal)} / {formatVnd(order.taxTotal)}
              </dd>
            </div>
            <div className="flex justify-between text-base font-semibold">
              <dt>Tổng</dt>
              <dd>{formatVnd(order.total)}</dd>
            </div>
            {cashGiven !== undefined && (
              <>
                <div className="flex justify-between">
                  <dt>Khách đưa</dt>
                  <dd>{formatVnd(cashGiven)}</dd>
                </div>
                <div className="flex justify-between text-base font-semibold">
                  <dt>Tiền thối</dt>
                  <dd>{formatVnd(order.payment.change ?? 0)}</dd>
                </div>
              </>
            )}
            {result && result.attempts > 1 && (
              <Badge variant="secondary">Gửi {result.attempts} lần do mạng chập chờn — không tạo trùng</Badge>
            )}
          </dl>
        )}
        <DialogFooter>
          <Button autoFocus onClick={onClose}>
            Bán đơn mới (Enter)
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
