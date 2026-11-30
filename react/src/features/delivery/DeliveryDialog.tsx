// [2026-11-30 09:55 AM Võ Hoàng] NGHIEM-THU — NT-BH-073: hộp "Thông tin giao hàng" của hoá đơn (đơn giao trả trước) (đóng góp)
import { useState } from 'react'
import { formatVnd, parseVnd } from '@tgs/pos-core'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { cleanDelivery, deliveryProblem, type BootDelivery, type TabDelivery } from './delivery'

// Người nhận / SĐT / địa chỉ điền sẵn theo khách đang chọn. Phí ship thu khách cộng vào tổng phải trả (dòng dịch vụ phí ship trên đơn).
// Khách trả trước đủ tiền như đơn thường — máy bán không ghi nợ, không COD (COD lập ở Đơn đặt hàng BH20 của kế toán).

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
  /** Thông tin đang có (sửa) hoặc điền sẵn từ khách. */
  initial: TabDelivery
  boot: BootDelivery
  /** Đang có thông tin giao → hiện nút "Bỏ giao hàng". */
  existing: boolean
  onSave: (d: TabDelivery) => void
  onRemove: () => void
}

export function DeliveryDialog(p: Props) {
  return (
    <Dialog open={p.open} onOpenChange={p.onOpenChange}>
      {p.open && <DeliveryForm {...p} />}
    </Dialog>
  )
}

function DeliveryForm({ initial, boot, existing, onSave, onRemove, onOpenChange }: Props) {
  const [d, setD] = useState({ ...initial, feeText: initial.fee ? String(initial.fee) : '' })
  const fee = d.feeText.trim() === '' ? 0 : (parseVnd(d.feeText) ?? -1)
  const draft: TabDelivery = { receiver: d.receiver, phone: d.phone, address: d.address, fee, ...(d.note ? { note: d.note } : {}), ...(d.carrier ? { carrier: d.carrier } : {}) }
  const problem = deliveryProblem(cleanDelivery({ ...draft, fee: fee < 0 ? -1 : fee }), boot)
  const set = (k: keyof typeof d) => (e: { target: { value: string } }) => setD((x) => ({ ...x, [k]: e.target.value }))
  function save() {
    if (problem) return
    onSave(cleanDelivery(draft))
    onOpenChange(false)
  }
  return (
    <DialogContent className="sm:max-w-lg" onKeyDown={(e) => { if (e.key === 'Enter' && !(e.target instanceof HTMLTextAreaElement)) { e.preventDefault(); save() } }}>
      <DialogHeader>
        <DialogTitle>Thông tin giao hàng</DialogTitle>
        <DialogDescription>Đơn giao: khách trả trước đủ tiền (tiền mặt / QR / nhiều hình thức). Đơn ghi bán ngay; trạng thái giao cập nhật ở màn "Đơn giao".</DialogDescription>
      </DialogHeader>
      <div className="grid gap-3">
        <div className="grid grid-cols-2 gap-3">
          <div className="grid gap-1">
            <Label htmlFor="dlv-receiver">Người nhận</Label>
            <Input id="dlv-receiver" autoFocus value={d.receiver} onChange={set('receiver')} />
          </div>
          <div className="grid gap-1">
            <Label htmlFor="dlv-phone">SĐT người nhận</Label>
            <Input id="dlv-phone" inputMode="tel" value={d.phone} onChange={set('phone')} />
          </div>
        </div>
        <div className="grid gap-1">
          <Label htmlFor="dlv-address">Địa chỉ giao</Label>
          <Input id="dlv-address" value={d.address} onChange={set('address')} placeholder="Số nhà, đường, phường / xã, quận / huyện, tỉnh" />
        </div>
        <div className="grid grid-cols-2 gap-3">
          <div className="grid gap-1">
            <Label htmlFor="dlv-fee" title={boot.feeSku ? `Dòng dịch vụ ${boot.feeName} (${boot.feeSku}) trên đơn` : 'Kế toán chưa khai mã dịch vụ phí ship (BH17) — chỉ để 0'}>Phí ship thu khách (đ)</Label>
            <Input id="dlv-fee" inputMode="numeric" value={d.feeText} onChange={set('feeText')} placeholder="0" disabled={!boot.feeSku && !d.feeText} />
          </div>
          <div className="grid gap-1">
            <Label htmlFor="dlv-carrier" title="Có thể nhập sau ở màn Đơn giao khi bấm Đang giao">Hãng vận chuyển (tuỳ chọn)</Label>
            <Input id="dlv-carrier" value={d.carrier ?? ''} onChange={set('carrier')} placeholder="GHN, GHTK, VTP, SHOP…" />
          </div>
        </div>
        <div className="grid gap-1">
          <Label htmlFor="dlv-note">Ghi chú giao</Label>
          <Textarea id="dlv-note" rows={2} value={d.note ?? ''} onChange={set('note')} placeholder="Giờ giao, gọi trước…" />
        </div>
        {fee > 0 && <p className="text-sm">Phí ship <strong>{formatVnd(fee)}</strong> cộng vào tổng khách phải trả.</p>}
        {problem && <p className="text-sm text-destructive" role="alert">{problem}</p>}
      </div>
      <DialogFooter className="gap-2">
        {existing && (
          <Button variant="outline" onClick={() => { onRemove(); onOpenChange(false) }}>
            Bỏ giao hàng
          </Button>
        )}
        <Button onClick={save} disabled={!!problem}>
          Lưu thông tin giao
        </Button>
      </DialogFooter>
    </DialogContent>
  )
}
