// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-108: thu nợ khách tại quầy — số tiền (≤ số đang nợ) + hình thức (tiền mặt / CK / thẻ); đối trừ đơn cũ trước (đóng góp)
import { useState } from 'react'
import { toast } from 'sonner'
import { formatVnd, parseVnd, uuidv7 } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { useCollectDebt, type CustomerDebt } from '@/api/hooks/debt'
import { useSession } from '@/api/session'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

type Props = {
  customer: { id: string; name: string; phone: string }
  debt: CustomerDebt
  onClose: () => void
}

export function CollectDebtDialog({ customer, debt, onClose }: Props) {
  const methods = (useBootstrap().data?.paymentMethods ?? []).filter((m) => m.kind === 'cash' || m.kind === 'transfer' || m.kind === 'card')
  const branchCode = useSession((s) => s.branchCode)
  const [text, setText] = useState('')
  const [method, setMethod] = useState(methods[0]?.code ?? 'cash')
  // Một lần mở hộp = một phiếu thu: bấm lại / mạng chập chờn không ghi hai lần.
  const [collectionId] = useState(() => uuidv7())
  const collect = useCollectDebt()
  const amount = text.trim() === '' ? debt.balance : (parseVnd(text) ?? 0)
  const valid = amount > 0 && amount <= debt.balance && !!branchCode

  function submit() {
    if (!valid || collect.isPending) return
    collect.mutate(
      { id: customer.id, name: customer.name, branchCode: branchCode!, amount, method, collectionId },
      {
        onSuccess: (r) => {
          toast.success(`Đã thu nợ ${formatVnd(r.amount)} · còn nợ ${formatVnd(r.balance)}`)
          onClose()
        },
        onError: (e) => toast.error(e instanceof Error ? e.message : 'Không thu được nợ'),
      },
    )
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Thu nợ khách</DialogTitle>
          <DialogDescription>
            {customer.name} · {customer.phone}
          </DialogDescription>
        </DialogHeader>
        <div className="flex items-center justify-between rounded-md bg-amber-100 px-4 py-3 dark:bg-amber-950/40">
          <span className="font-medium">Đang nợ</span>
          <span className="text-2xl font-semibold">{formatVnd(debt.balance)}</span>
        </div>
        {debt.orders.length > 0 && (
          <ul className="max-h-32 space-y-1 overflow-auto text-sm">
            {debt.orders.map((o) => (
              <li key={o.orderId} className="flex justify-between">
                <span>
                  {o.code} · {o.businessDate}
                </span>
                <span>{formatVnd(o.remaining)}</span>
              </li>
            ))}
          </ul>
        )}
        <form
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault()
            submit()
          }}
        >
          <div className="space-y-1">
            <Label htmlFor="debt-amount">Số tiền thu</Label>
            <Input
              id="debt-amount"
              autoFocus
              inputMode="numeric"
              className="h-11 text-right text-lg"
              placeholder={formatVnd(debt.balance)}
              value={text}
              onChange={(e) => setText(e.target.value)}
              onBlur={() => text.trim() && setText(formatVnd(parseVnd(text) ?? 0))}
            />
            {amount > debt.balance && <p className="text-sm text-destructive">Không thu quá số đang nợ.</p>}
          </div>
          <div className="flex flex-wrap gap-2" role="radiogroup" aria-label="Hình thức thu">
            {methods.map((m) => (
              <Button key={m.code} type="button" size="sm" variant={m.code === method ? 'default' : 'outline'} aria-pressed={m.code === method} onClick={() => setMethod(m.code)}>
                {m.name}
              </Button>
            ))}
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
