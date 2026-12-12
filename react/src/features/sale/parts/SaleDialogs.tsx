import type { ComponentProps } from 'react'
import { toast } from 'sonner'
import type { Order } from '@/api/types'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { InvoiceTab } from '@/features/cart/cartLogic'
import { CashDialog } from '@/features/checkout/CashDialog'
import { QrDialog } from '@/features/checkout/QrDialog'
import { ResultDialog } from '@/features/checkout/ResultDialog'
import { SplitDialog } from '@/features/checkout/SplitDialog'
import type { useCheckout } from '@/features/checkout/useCheckout'
import type { PrintStatus } from '@/features/checkout/autoPrint'
import { VerifyDialog } from '@/features/checkout/VerifyDialog'
import type { CartIssue } from '@/features/checkout/verifyCart'
import { EinvoiceDialog } from '@/features/einvoice/EinvoiceDialog'
import { LoyaltyPanel } from '@/features/loyalty/LoyaltyPanel'
import type { TabLoyalty } from '@/features/loyalty/useTabLoyalty'
import { PromotionPanel } from '@/features/promotions/PromotionPanel'
import type { TabPromotionState } from '@/features/promotions/usePromotions'
import type { ShopVoucherResult } from '@/features/voucher/shopVoucher'
import { VoucherPanel } from '@/features/voucher/VoucherPanel'
import { PosTextarea } from '@/shared/ui/pos'

// Các hộp thoại của màn bán. Chỉ dựng giao diện và chuyển sự kiện ra ngoài: trạng thái mở / đóng, giỏ, thanh toán do màn bán giữ.

type PromoQuickDialogProps = {
  open: boolean
  onOpenChange: (open: boolean) => void
  tab: InvoiceTab
  loyalty: TabLoyalty
  vouchers: ShopVoucherResult
  promos: TabPromotionState
  onOpenTable: () => void
}

/** Hộp khuyến mãi không chặn màn (như popup màn cũ): thu ngân vừa chọn quà vừa sửa giỏ, bấm ngoài không đóng hộp. */
export function PromoQuickDialog({ open, onOpenChange, tab, loyalty, vouchers, promos, onOpenTable }: PromoQuickDialogProps) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange} modal={false}>
      <DialogContent
        className="top-24 right-4 left-auto max-h-[calc(100dvh-8rem)] translate-x-0 translate-y-0 overflow-y-auto sm:max-w-xl"
        onInteractOutside={(e) => e.preventDefault()}
      >
        <DialogHeader>
          <DialogTitle>Khuyến mãi</DialogTitle>
          <DialogDescription>Chọn quà tặng / giá khuyến mãi trước khi thanh toán</DialogDescription>
        </DialogHeader>
        <div className="space-y-3">
          <LoyaltyPanel tab={tab} loyalty={loyalty} />
          <VoucherPanel tab={tab} applied={vouchers} />
          <PromotionPanel tab={tab} outcome={promos.outcome} loading={promos.loading} coreApplied={promos.coreApplied} pendingChoices={promos.core?.current?.pendingChoices} onOpenTable={onOpenTable} />
        </div>
      </DialogContent>
    </Dialog>
  )
}

/** Ô ghi chú tổng mở rộng (nút "Mở rộng" cạnh ô ghi chú). */
export function NoteDialog({ open, onOpenChange, note, locked, onNoteChange }: { open: boolean; onOpenChange: (open: boolean) => void; note: string; locked: boolean; onNoteChange: (note: string) => void }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-2xl">
        <DialogHeader>
          <DialogTitle>Ghi chú tổng</DialogTitle>
          <DialogDescription>Ghi chú của hoá đơn, in trên bill và gửi kèm đơn</DialogDescription>
        </DialogHeader>
        <PosTextarea variant="expanded" aria-label="Ghi chú tổng (mở rộng)" autoFocus readOnly={locked} value={note} onChange={(e) => onNoteChange(e.target.value)} />
      </DialogContent>
    </Dialog>
  )
}

type CheckoutDialogsProps = {
  checkout: ReturnType<typeof useCheckout>
  issues: { changes: CartIssue[]; blockers: CartIssue[] }
  onCloseIssues: () => void
  onRemoveBlocked: () => void
  payOpen: 'cash' | 'split' | null
  onPayOpenChange: (mode: 'cash' | 'split' | null) => void
  payTotal: number
  splitMethods: ComponentProps<typeof SplitDialog>['methods']
  onPayCash: ComponentProps<typeof CashDialog>['onConfirm']
  /** NT-BH-108: cho ghi nợ ở hộp tiền mặt + khách đang gắn. */
  debtAllowed?: boolean
  payCustomer?: { name: string; phone: string } | undefined
  onPaySplit: ComponentProps<typeof SplitDialog>['onConfirm']
  /** Đơn vừa thanh toán cần mở màn "Khách xuất hoá đơn" (NT-BH-034), null nếu không. */
  afterPayEinvoice: Order | null
  einvoiceOrder: { order: Order; message?: string } | null
  onEinvoiceOrderChange: (value: { order: Order; message?: string } | null) => void
  onEinvoiceHandled: (orderId: string) => void
  receipt: ComponentProps<typeof ResultDialog>['receipt']
  zReceipt: ComponentProps<typeof ResultDialog>['zReceipt']
  onPrint: () => void
  /** Ớt Chuông: trạng thái in tự động của đơn ở màn kết quả (đang in / in lỗi). */
  printStatus?: PrintStatus | null
  /** Đóng màn kết quả (giỏ đã dọn): đưa con trỏ về ô tìm hàng. */
  onResultClosed: () => void
}

/** Chuỗi hộp thanh toán: kiểm giỏ → tiền mặt / nhiều hình thức / QR → kết quả, hoá đơn điện tử. */
export function CheckoutDialogs(p: CheckoutDialogsProps) {
  const { checkout, afterPayEinvoice } = p
  return (
    <>
      <VerifyDialog changes={p.issues.changes} blockers={p.issues.blockers} onClose={p.onCloseIssues} onRemoveBlocked={p.onRemoveBlocked} />
      <CashDialog
        open={p.payOpen === 'cash'}
        onOpenChange={(o) => p.onPayOpenChange(o ? 'cash' : null)}
        total={p.payTotal}
        onSwitchToSplit={() => p.onPayOpenChange('split')}
        onConfirm={p.onPayCash}
        debtAllowed={!!p.debtAllowed}
        customer={p.payCustomer}
      />
      <SplitDialog
        open={p.payOpen === 'split'}
        onOpenChange={(o) => p.onPayOpenChange(o ? 'split' : null)}
        total={p.payTotal}
        methods={p.splitMethods}
        onConfirm={p.onPaySplit}
      />
      {afterPayEinvoice && !p.einvoiceOrder ? (
        <EinvoiceDialog
          order={afterPayEinvoice}
          onPrint={p.onPrint}
          onClose={() => p.onEinvoiceHandled(afterPayEinvoice.id)}
          onBuyerError={(order, message) => p.onEinvoiceOrderChange({ order, message })}
        />
      ) : (
        <EinvoiceDialog
          order={p.einvoiceOrder?.order ?? null}
          {...(p.einvoiceOrder?.message ? { message: p.einvoiceOrder.message } : {})}
          onClose={() => p.onEinvoiceOrderChange(null)}
          onBuyerError={(order, message) => p.onEinvoiceOrderChange({ order, message })}
        />
      )}
      <QrDialog
        order={checkout.qrPending?.order ?? null}
        onPaid={checkout.qrPaid}
        onCancelled={(o) => {
          checkout.closeQr()
          toast.message(`Đã huỷ đơn ${o.code}`)
        }}
        onClose={() => {
          const code = checkout.qrPending?.order.code
          checkout.closeQr()
          toast.message(`Đơn ${code} vẫn chờ chuyển khoản. Mở lại ở màn Đơn hàng.`)
        }}
      />
      <ResultDialog
        result={afterPayEinvoice ? null : checkout.result}
        receipt={p.receipt}
        zReceipt={p.zReceipt}
        onPrint={p.onPrint}
        printStatus={p.printStatus ?? null}
        // [2026-12-11 06:30 PM Võ Hoàng] NGHIEM-THU — NT-BH-110: đơn chờ kế toán phát hành hoá đơn → không có nút Hoá đơn VAT (đóng góp)
        {...(checkout.result?.order.einvoiceHold
          ? {}
          : {
              onEinvoice: () => {
                const o = checkout.result?.order
                checkout.clearResult()
                if (o) p.onEinvoiceOrderChange({ order: o })
              },
            })}
        onClose={() => {
          checkout.clearResult()
          p.onResultClosed()
        }}
      />
    </>
  )
}
