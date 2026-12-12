import { CheckCircle2, Printer } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import type { SubmitOrderResult } from '@/api/orders'
import type { ReceiptModel } from '@/core/receipt'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { ReceiptPreview } from '@/features/receipt/ReceiptPreview'
import { giftTaxMessage } from '@/core/giftTax'
import type { PrintStatus } from './autoPrint'

// Báo chốt đơn xong: số phiếu, khách, tiền hàng / thuế / tổng, tiền thối, kèm xem trước bill.
// Phím: P = in bill, Enter = bán đơn mới.

type Props = {
  result: SubmitOrderResult | null
  receipt: ReceiptModel | null
  /** Bill Z in kèm (hàng tặng không khai thuế). */
  zReceipt?: ReceiptModel | null
  onPrint: () => void
  onClose: () => void
  /** Mở hộp hoá đơn điện tử (C5). */
  onEinvoice?: () => void
  /** Ớt Chuông: in tự động — đang mở hộp in / lỗi gọi in (bấm In bill lại). */
  printStatus?: PrintStatus | null
}

export function ResultDialog({ result, receipt, zReceipt, onPrint, onClose, onEinvoice, printStatus }: Props) {
  const order = result?.order
  const cashGiven = order?.payment.mode === 'cash' ? order.payment.cashGiven : undefined
  return (
    <Dialog open={result !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent
        className="sm:max-w-3xl"
        onKeyDown={(e) => {
          if (e.key.toLowerCase() === 'p' && !e.ctrlKey && !e.metaKey) {
            e.preventDefault()
            onPrint()
          }
          // [2026-12-11 Võ Hoàng] Enter = Bán đơn mới dù con trỏ chưa nằm ở nút đó (nút In bill vừa khoá / mở lại khi đang in) (đóng góp)
          else if (e.key === 'Enter' && !(e.target instanceof HTMLButtonElement)) {
            e.preventDefault()
            onClose()
          }
        }}
      >
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2">
            <CheckCircle2 className="size-6 text-success" /> Đã chốt đơn {order?.code}
          </DialogTitle>
          <DialogDescription>
            {result?.fallback
              ? 'Chế độ dự phòng: đơn đã lưu trên máy và ở WP, sẽ tự gửi lên kế toán khi kết nối lại.'
              : result?.replayed
                ? 'Đơn đã được tạo ở lần gửi trước, máy chủ trả lại đúng đơn đó.'
                : 'Đơn đã lưu, tồn đã trừ.'}
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-4 sm:grid-cols-2">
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
              {/* [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-111 tiền ship thu hộ, NT-BH-110 hoá đơn kế toán phát hành sau (đóng góp) */}
              {order.shipCollect && order.shipCollect.amount > 0 && (
                <div className="flex justify-between" data-testid="result-ship">
                  <dt>Tiền ship thu hộ (ngoài tổng)</dt>
                  <dd>{formatVnd(order.shipCollect.amount)}</dd>
                </div>
              )}
              {order.einvoiceHold && (
                <p className="rounded-md bg-muted p-2 text-sm" data-testid="einvoice-hold-note">
                  Hoá đơn: kế toán phát hành sau
                </p>
              )}
              {order.zBill && (
                <div className="flex justify-between">
                  <dt>Bill Z (hàng tặng, không khai thuế)</dt>
                  <dd>
                    {order.zBill.code} · {order.zBill.lines.length} dòng
                  </dd>
                </div>
              )}
              {order.giftTaxWarnings?.length ? (
                <p role="alert" className="rounded-md bg-warning/10 p-2 text-sm text-warning-foreground" data-testid="gift-tax-warning">
                  {giftTaxMessage(order.giftTaxWarnings, false)}
                </p>
              ) : null}
              {result && result.attempts > 1 && (
                <Badge variant="secondary">Gửi {result.attempts} lần do mạng chập chờn — không tạo trùng</Badge>
              )}
            </dl>
          )}
          {receipt && (
            <div className="max-h-[60vh] space-y-3 overflow-auto">
              <ReceiptPreview model={receipt} />
              {zReceipt && <ReceiptPreview model={zReceipt} />}
            </div>
          )}
        </div>
        {/* [2026-12-11 Võ Hoàng] Ớt Chuông — in tự động sau thanh toán (đóng góp) */}
        {printStatus === 'printing' && (
          <p className="text-sm text-muted-foreground" data-testid="auto-print-status">
            Đang mở hộp in bill…
          </p>
        )}
        {printStatus === 'failed' && (
          <p role="alert" className="rounded-md bg-warning/10 p-2 text-sm" data-testid="auto-print-status">
            Không mở được hộp in bill. Bấm In bill để thử lại.
          </p>
        )}
        <DialogFooter>
          <Button variant="outline" onClick={onPrint} disabled={!receipt || printStatus === 'printing'}>
            <Printer /> In bill (P)
          </Button>
          {onEinvoice && (
            <Button variant="outline" onClick={onEinvoice}>
              Hoá đơn VAT
            </Button>
          )}
          <Button autoFocus onClick={onClose}>
            Bán đơn mới (Enter)
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
