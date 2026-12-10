// [2026-12-04 01:35 PM Võ Hoàng] NGHIEM-THU — NT-BH-087 (C5 / C6): hộp nhập lý do gõ tự do (1–200 ký tự) cho giảm tay / hạ quà chương trình (đóng góp)
import { useState, type ReactNode } from 'react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { cleanReason, MANUAL_REASON_MAX } from '@/features/cart/cartLogic'
import { QuickReasons } from './QuickReasons'

type Props = {
  open: boolean
  title: string
  description?: ReactNode
  confirmLabel?: string
  /** Lý do đã có (sửa lại). */
  initial?: string
  onConfirm: (reason: string) => void
  onCancel: () => void
}

/** Bỏ trống / quá 200 ký tự thì không cho lưu. Esc / bấm ngoài = huỷ (không đổi gì). */
export function ReasonDialog(p: Props) {
  return (
    <Dialog open={p.open} onOpenChange={(o) => !o && p.onCancel()}>
      {p.open && <ReasonForm {...p} />}
    </Dialog>
  )
}

function ReasonForm({ title, description, confirmLabel = 'Lưu', initial, onConfirm }: Props) {
  const [text, setText] = useState(initial ?? '')
  const [touched, setTouched] = useState(false)
  const reason = cleanReason(text)
  const problem = reason ? null : text.trim().length > MANUAL_REASON_MAX ? `Lý do tối đa ${MANUAL_REASON_MAX} ký tự.` : 'Phải nhập lý do.'
  function save() {
    setTouched(true)
    if (reason) onConfirm(reason)
  }
  return (
    <DialogContent className="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{title}</DialogTitle>
        {description ? <DialogDescription>{description}</DialogDescription> : <DialogDescription className="sr-only">Nhập lý do</DialogDescription>}
      </DialogHeader>
      <div className="grid gap-1">
        {/* Ớt Chuông 09/12 mục 8: bấm lý do có sẵn là lưu luôn */}
        <QuickReasons onPick={onConfirm} />
        <Label htmlFor="pos-manual-reason">Lý do (bắt buộc)</Label>
        <Textarea
          id="pos-manual-reason"
          autoFocus
          rows={3}
          maxLength={MANUAL_REASON_MAX}
          value={text}
          placeholder="Ví dụ: khách VIP, khai trương, quầy hết hàng lành…"
          onChange={(e) => setText(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
              e.preventDefault()
              save()
            }
          }}
        />
        <div className="flex justify-between text-xs text-muted-foreground">
          <span role={touched && problem ? 'alert' : undefined} className={touched && problem ? 'text-destructive' : undefined}>
            {touched && problem ? problem : 'Kế toán xem lý do này ở BH18 thẻ Kiểm soát.'}
          </span>
          <span>
            {text.trim().length}/{MANUAL_REASON_MAX}
          </span>
        </div>
      </div>
      <DialogFooter>
        <Button onClick={save} disabled={!reason}>
          {confirmLabel}
        </Button>
      </DialogFooter>
    </DialogContent>
  )
}
