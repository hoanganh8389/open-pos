import { useState } from 'react'
import { formatVnd, parseVnd, type Vnd } from '@tgs/pos-core'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { cn } from '@/lib/utils'
import { quickCashAmounts } from './checkout'

// Hộp thanh toán tiền mặt: nhập tiền khách đưa (hoặc bấm mệnh giá gợi ý), thấy ngay tiền thối.
// Enter = xác nhận; thiếu tiền thì không cho xác nhận.

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
  total: Vnd
  onConfirm: (cashGiven: Vnd) => void
  /** Khách trả bằng nhiều hình thức: chuyển sang hộp chia tiền (F9). */
  onSwitchToSplit?: () => void
}

export function CashDialog({ open, onOpenChange, total, onConfirm, onSwitchToSplit }: Props) {
  const [text, setText] = useState('')
  const given = text.trim() === '' ? total : (parseVnd(text) ?? 0)
  const change = given - total
  const enough = change >= 0

  function confirm() {
    if (!enough) return
    onConfirm(given)
    setText('')
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(o) => {
        if (!o) setText('')
        onOpenChange(o)
      }}
    >
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Thanh toán tiền mặt</DialogTitle>
          <DialogDescription>Để trống ô tiền khách đưa = khách đưa đúng số tiền.</DialogDescription>
        </DialogHeader>

        <div className="flex items-center justify-between rounded-md bg-primary px-4 py-3 text-primary-foreground">
          <span className="font-medium">Khách phải trả</span>
          <span className="text-2xl font-semibold">{formatVnd(total)}</span>
        </div>

        <form
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault()
            confirm()
          }}
        >
          <div className="space-y-1">
            <Label htmlFor="cash-given">Khách đưa</Label>
            <Input
              id="cash-given"
              autoFocus
              inputMode="numeric"
              className="h-11 text-right text-lg"
              placeholder={formatVnd(total)}
              value={text}
              onChange={(e) => setText(e.target.value)}
              onBlur={() => text.trim() && setText(formatVnd(parseVnd(text) ?? 0))}
            />
          </div>
          <div className="flex flex-wrap gap-2">
            {quickCashAmounts(total).map((v) => (
              <Button key={v} type="button" size="sm" variant="outline" onClick={() => setText(formatVnd(v))}>
                {formatVnd(v)}
              </Button>
            ))}
          </div>
          <div className={cn('flex justify-between text-lg font-semibold', !enough && 'text-destructive')}>
            <span>{enough ? 'Tiền thối' : 'Còn thiếu'}</span>
            <span>{formatVnd(Math.abs(change))}</span>
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Huỷ (Esc)
            </Button>
            {onSwitchToSplit && (
              <Button type="button" variant="outline" onClick={onSwitchToSplit}>
                Nhiều hình thức (F9)
              </Button>
            )}
            <Button type="submit" disabled={!enough}>
              Xác nhận (Enter)
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
