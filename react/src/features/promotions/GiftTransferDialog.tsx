// [2026-11-25 Võ Hoàng] Hộp "Chuyển sang kho quà": thu ngân lập phiếu chuyển kho KHO01 từ kho bán sang kho quà (KKM) của shop khi quà HẾT TỒN (đóng góp)
import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { useStock } from '@/api/hooks'
import { khoTransfer, transferErrorText } from '@/api/khoTransfer'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { localBusinessDate } from '@/features/checkout/checkout'
import { GIFT_TRANSFER_NOTE, giftTransferBody, giftTransferQtyError, type GiftTransferPlace, type GiftTransferTarget } from './giftTransfer'

// Chỉ thêm hàng vào kho quà — không đổi giỏ, giá, khuyến mãi hay đơn bán (LUAT-TOI-THUONG I-0). Xong thì tải lại tồn quà và hỏi lại
// kế toán khuyến mãi để dòng hết "HẾT TỒN". Lỗi của kế toán hiện nguyên văn trong hộp.

export function GiftTransferDialog({
  target,
  place,
  onOpenChange,
}: {
  /** null = hộp đóng. */
  target: GiftTransferTarget | null
  place: GiftTransferPlace
  onOpenChange: (open: boolean) => void
}) {
  return (
    <Dialog open={!!target} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Chuyển sang kho quà</DialogTitle>
          <DialogDescription>Lập phiếu chuyển kho trong cửa hàng: kế toán trừ kho bán, cộng kho quà ngay.</DialogDescription>
        </DialogHeader>
        {/* Dựng lại mỗi lần mở: số lượng mặc định = số quà còn thiếu của dòng vừa bấm. */}
        {target && <GiftTransferForm key={target.sku} target={target} place={place} onClose={() => onOpenChange(false)} />}
      </DialogContent>
    </Dialog>
  )
}

function GiftTransferForm({ target, place, onClose }: { target: GiftTransferTarget; place: GiftTransferPlace; onClose: () => void }) {
  const qc = useQueryClient()
  const [qty, setQty] = useState(String(Math.max(1, target.missing)))
  const [note, setNote] = useState(GIFT_TRANSFER_NOTE)
  const saleStock = useStock([target.sku], 'sale').data?.find((s) => s.sku === target.sku)?.available
  const qtyError = giftTransferQtyError(qty, saleStock)
  const save = useMutation({
    mutationFn: () => khoTransfer.create(giftTransferBody(target, place, Number(qty.replace(',', '.')), note, localBusinessDate())),
    onSuccess: (doc) => {
      toast.success(`Đã chuyển ${qty} ${target.unitName} ${target.sku} sang kho quà — phiếu ${doc.docNo}`)
      // Tồn quà (kho quà) + tồn kho bán đổi; hỏi lại kế toán khuyến mãi để dòng hết "HẾT TỒN".
      void qc.invalidateQueries({ queryKey: ['stock'] })
      void qc.invalidateQueries({ queryKey: ['core-promotions'] })
      onClose()
    },
  })

  return (
    <form
      className="space-y-3"
      onSubmit={(e) => {
        e.preventDefault()
        if (!qtyError && !save.isPending) save.mutate()
      }}
    >
      <dl className="grid grid-cols-[7rem_1fr] gap-x-3 gap-y-1 text-sm">
        <dt className="text-muted-foreground">Mã hàng</dt>
        <dd className="font-mono">{target.sku}</dd>
        <dt className="text-muted-foreground">Tên hàng</dt>
        <dd>{target.name}</dd>
        <dt className="text-muted-foreground">Từ kho bán</dt>
        <dd>
          {place.saleWarehouse}
          {saleStock !== undefined && <span className="text-muted-foreground"> · tồn {saleStock.toLocaleString('vi-VN')}</span>}
        </dd>
        <dt className="text-muted-foreground">Sang kho quà</dt>
        <dd>{place.giftWarehouse}</dd>
      </dl>
      <div className="space-y-1">
        <Label htmlFor="gift-transfer-qty">Số lượng{target.unitName ? ` (${target.unitName})` : ''}</Label>
        <Input id="gift-transfer-qty" type="number" inputMode="decimal" min={0} step="any" autoFocus value={qty} onChange={(e) => setQty(e.target.value)} aria-invalid={!!qtyError} />
        {qtyError && <p className="text-xs text-destructive">{qtyError}</p>}
      </div>
      <div className="space-y-1">
        <Label htmlFor="gift-transfer-note">Ghi chú</Label>
        <Textarea id="gift-transfer-note" rows={2} value={note} onChange={(e) => setNote(e.target.value)} />
      </div>
      {save.error && (
        <p role="alert" className="rounded-lg border border-destructive/40 bg-destructive/10 p-2 text-sm text-destructive">
          {transferErrorText(save.error)}
        </p>
      )}
      <DialogFooter>
        <Button type="button" variant="outline" onClick={onClose}>
          Đóng
        </Button>
        <Button type="submit" disabled={!!qtyError || save.isPending}>
          {save.isPending && <Loader2 className="animate-spin" />} Chuyển sang kho quà
        </Button>
      </DialogFooter>
    </form>
  )
}
