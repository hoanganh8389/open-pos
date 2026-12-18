// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-119: "Thu nợ đơn này" — số tiền (mặc định = số đơn còn nợ, không quá), hình thức
// tiền mặt / chuyển khoản / thẻ không chọn sẵn (như ô Hình thức TT ở màn bán), xác nhận. Máy chủ chỉ đối trừ đơn này. (đóng góp)
import { useState } from 'react'
import { toast } from 'sonner'
import { formatVnd, parseVnd, uuidv7 } from '@tgs/pos-core'
import { useBootstrap } from '@/application/useBootstrap'
import { useCollectOrderDebt } from '@/api/hooks/debt'
import { useSession } from '@/api/session'
import type { Order } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { cn } from '@/lib/utils'
import { PAY_METHOD_REQUIRED } from '@/features/sale/payMethod'
import { debtCustomerId, orderDebtRemaining } from './orderDebt'

export function CollectOrderDebtDialog({ order, onClose }: { order: Order; onClose: () => void }) {
  const remaining = orderDebtRemaining(order)
  const methods = (useBootstrap().data?.paymentMethods ?? []).filter((m) => m.kind === 'cash' || m.kind === 'transfer' || m.kind === 'card')
  const branchCode = useSession((s) => s.branchCode)
  const [text, setText] = useState('')
  const [method, setMethod] = useState('')
  const [missing, setMissing] = useState(false)
  // Một lần mở hộp = một phiếu thu: bấm lại / mạng chập chờn không ghi hai lần.
  const [collectionId] = useState(() => uuidv7())
  const collect = useCollectOrderDebt()
  const amount = text.trim() === '' ? remaining : (parseVnd(text) ?? 0)
  const over = amount > remaining
  const valid = amount > 0 && !over && !!branchCode

  function submit() {
    if (collect.isPending) return
    if (!method) {
      setMissing(true)
      return
    }
    if (!valid) return
    collect.mutate(
      {
        customerId: debtCustomerId(order),
        collectionId,
        branchCode: branchCode!,
        ...(order.customer.name ? { name: order.customer.name } : {}),
        amount,
        method,
        orderId: order.id,
      },
      {
        onSuccess: (r) => {
          toast.success(`Đã thu nợ đơn ${order.code}: ${formatVnd(r.amount)}`)
          onClose()
        },
        onError: (e) => toast.error(e instanceof Error ? e.message : 'Không thu được nợ'),
      },
    )
  }

  return (
    <Dialog open onOpenChange={(v) => !v && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Thu nợ đơn {order.code}</DialogTitle>
          <DialogDescription>
            {order.customer.name || order.customer.phone} · {order.customer.phone}
          </DialogDescription>
        </DialogHeader>
        <div className="flex items-center justify-between rounded-md bg-amber-100 px-4 py-3 dark:bg-amber-950/40">
          <span className="font-medium">Đơn còn nợ</span>
          <span className="text-2xl font-semibold">{formatVnd(remaining)}</span>
        </div>
        <form
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault()
            submit()
          }}
        >
          <div className="space-y-1">
            <Label htmlFor="order-debt-amount">Số tiền thu</Label>
            <Input
              id="order-debt-amount"
              autoFocus
              inputMode="numeric"
              className="h-11 text-right text-lg"
              placeholder={formatVnd(remaining)}
              value={text}
              aria-invalid={over || undefined}
              onChange={(e) => setText(e.target.value)}
              onBlur={() => text.trim() && setText(formatVnd(parseVnd(text) ?? 0))}
            />
            {over && <p className="text-sm text-destructive">Không thu quá số đơn còn nợ ({formatVnd(remaining)}).</p>}
          </div>
          <div className="space-y-1">
            <div
              className={cn('flex flex-wrap gap-2 rounded-md', missing && !method && 'ring-2 ring-destructive ring-offset-2')}
              role="radiogroup"
              aria-label="Hình thức thu"
              aria-invalid={(missing && !method) || undefined}
            >
              {methods.map((m) => (
                <Button
                  key={m.code}
                  type="button"
                  size="sm"
                  variant={m.code === method ? 'default' : 'outline'}
                  role="radio"
                  aria-checked={m.code === method}
                  onClick={() => setMethod(m.code)}
                >
                  {m.name}
                </Button>
              ))}
            </div>
            {missing && !method && (
              <p role="alert" className="text-sm text-destructive">
                {PAY_METHOD_REQUIRED}
              </p>
            )}
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={onClose}>
              Huỷ (Esc)
            </Button>
            <Button type="submit" disabled={!valid || collect.isPending}>
              {collect.isPending ? 'Đang ghi…' : `Thu ${formatVnd(amount)} (Enter)`}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
