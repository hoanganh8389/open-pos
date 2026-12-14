// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: hộp "Thông tin hoá đơn (nháp)" ở ô khách màn bán — chỉ khi công tắc BH17 kế toán phát
// hành hoá đơn bật (Ớt Chuông). Thu ngân ghi người mua khách muốn nhận: KHÔNG ô nào bắt buộc, không kiểm MST / địa chỉ (kế toán kiểm và
// chốt ở BH27 rồi mới gửi thuế). Lưu vào hoá đơn đang bán, gửi kèm đơn; thanh toán xong không mở thêm hộp nào. (đóng góp)
import { useState, type FormEvent } from 'react'
import type { CartCustomer, TabInvoiceDraft } from '@/features/cart/cartLogic'
import { INVOICE_DRAFT_HINT, invoiceDraftValues } from './invoiceDraft'
import { cleanInvoiceDraft } from '@/features/cart/cartLogic'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

const FIELDS: { key: keyof TabInvoiceDraft; label: string; inputMode?: 'numeric' | 'email'; placeholder?: string }[] = [
  { key: 'taxCode', label: 'Mã số thuế', inputMode: 'numeric' },
  { key: 'companyName', label: 'Tên công ty' },
  { key: 'address', label: 'Địa chỉ' },
  { key: 'email', label: 'Email', inputMode: 'email' },
  { key: 'name', label: 'Tên người mua' },
]

type Props = {
  draft: TabInvoiceDraft | undefined
  customer: CartCustomer | undefined
  onSave: (draft: TabInvoiceDraft | undefined) => void
  onClose: () => void
}

export function InvoiceDraftDialog({ draft, customer, onSave, onClose }: Props) {
  const [values, setValues] = useState(() => invoiceDraftValues(draft, customer))
  function submit(e: FormEvent) {
    e.preventDefault()
    onSave(cleanInvoiceDraft(values))
  }
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-md">
        <form onSubmit={submit} className="grid gap-3" aria-label="Thông tin hoá đơn nháp">
          <DialogHeader>
            <DialogTitle>Thông tin hoá đơn (nháp)</DialogTitle>
            <DialogDescription data-testid="invoice-draft-hint">{INVOICE_DRAFT_HINT}. Không ô nào bắt buộc.</DialogDescription>
          </DialogHeader>
          {FIELDS.map((f, i) => (
            <div key={f.key} className="grid gap-1">
              <Label htmlFor={`invoice-draft-${f.key}`}>{f.label}</Label>
              <Input
                id={`invoice-draft-${f.key}`}
                autoFocus={i === 0 ? true : undefined}
                inputMode={f.inputMode}
                placeholder={f.placeholder}
                value={values[f.key]}
                onChange={(e) => setValues((v) => ({ ...v, [f.key]: e.target.value }))}
              />
            </div>
          ))}
          <DialogFooter>
            {draft && (
              <Button type="button" variant="outline" onClick={() => onSave(undefined)}>
                Xoá nháp
              </Button>
            )}
            <Button type="button" variant="outline" onClick={onClose}>
              Huỷ
            </Button>
            <Button type="submit">Lưu nháp</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
