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
// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: công tắc bán ghi nợ bật → thiếu tiền được "Ghi nợ phần còn thiếu" (khách phải có tên + SĐT).

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
  total: Vnd
  onConfirm: (cashGiven: Vnd, debt?: { amount: Vnd; customer?: { name: string; phone: string } }) => void
  /** NT-BH-108: cho ghi nợ phần thiếu (công tắc bật, không phải đơn giao / đổi hàng / dự phòng). */
  debtAllowed?: boolean
  /** Khách đang gắn vào hoá đơn (ghi nợ cần tên + SĐT; khách lẻ nhập ngay trong hộp). */
  customer?: { name: string; phone: string } | undefined
  /** Khách trả bằng nhiều hình thức: chuyển sang hộp chia tiền (F9). */
  onSwitchToSplit?: () => void
}

export function CashDialog({ open, onOpenChange, total, onConfirm, onSwitchToSplit, debtAllowed, customer }: Props) {
  const [text, setText] = useState('')
  const [debtMode, setDebtMode] = useState(false)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const given = text.trim() === '' ? total : (parseVnd(text) ?? 0)
  const change = given - total
  const enough = change >= 0
  const hasCustomer = !!(customer?.name.trim() && customer.phone.trim())
  const phoneOk = /^0\d{9,10}$/.test(phone.trim())
  const debtReady = debtMode && !enough && given >= 0 && (hasCustomer || (name.trim().length > 0 && phoneOk))

  function reset() {
    setText('')
    setDebtMode(false)
    setName('')
    setPhone('')
  }

  function confirm() {
    if (debtReady) {
      onConfirm(given, { amount: total - given, ...(hasCustomer ? {} : { customer: { name: name.trim(), phone: phone.trim() } }) })
      reset()
      return
    }
    if (!enough) return
    onConfirm(given)
    reset()
  }

  return (
    <Dialog
      open={open}
      onOpenChange={(o) => {
        if (!o) reset()
        onOpenChange(o)
      }}
    >
      <DialogContent className="sm:max-w-md [&>*]:min-w-0">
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
          {!enough && debtAllowed && !debtMode && (
            <Button type="button" variant="secondary" className="w-full" onClick={() => setDebtMode(true)}>
              Ghi nợ phần còn thiếu {formatVnd(total - given)}
            </Button>
          )}
          {!enough && debtAllowed && debtMode && (
            <div className="space-y-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm dark:bg-amber-950/30">
              <div className="flex justify-between font-semibold">
                <span>Ghi nợ</span>
                <span>{formatVnd(total - given)}</span>
              </div>
              {hasCustomer ? (
                <p>
                  Khách nợ: <b>{customer!.name}</b> · {customer!.phone}
                </p>
              ) : (
                <div className="grid grid-cols-2 gap-2">
                  <div className="space-y-1">
                    <Label htmlFor="debt-name">Tên khách</Label>
                    <Input id="debt-name" value={name} onChange={(e) => setName(e.target.value)} />
                  </div>
                  <div className="space-y-1">
                    <Label htmlFor="debt-phone">Số điện thoại</Label>
                    <Input id="debt-phone" inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} />
                  </div>
                  {!phoneOk && phone.trim() !== '' && <p className="col-span-2 text-destructive">SĐT phải 10–11 số, bắt đầu bằng 0.</p>}
                </div>
              )}
              <p className="text-muted-foreground">Thu {formatVnd(given)} tiền mặt, phần còn lại ghi vào công nợ của khách.</p>
            </div>
          )}
          {/* chốt 10/12 mục 3: hàng nút được xuống dòng — nút dài không đẩy nội dung tràn khung */}
          <DialogFooter className="sm:flex-wrap">
            <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
              Huỷ (Esc)
            </Button>
            {onSwitchToSplit && (
              <Button type="button" variant="outline" onClick={onSwitchToSplit}>
                Nhiều hình thức (F9)
              </Button>
            )}
            <Button type="submit" disabled={!enough && !debtReady}>
              {debtReady ? 'Ghi nợ (Enter)' : 'Xác nhận (Enter)'}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
