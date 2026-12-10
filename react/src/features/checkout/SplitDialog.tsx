import { useState } from 'react'
import {
  formatVnd,
  initialSplit,
  parseVnd,
  setSplitAmount,
  splitError,
  splitParts,
  splitRowError,
  toggleSplitRow,
  unassigned,
  type SplitMethod,
  type SplitPart,
  type SplitRow,
  type Vnd,
} from '@tgs/pos-core'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'

// Hộp "Thanh toán nhiều hình thức" (màn #12 của POS cũ): mọi hình thức bày sẵn, tick để dùng, phần chênh tự dồn về
// dòng cân bằng; voucher mệnh giá đếm tờ; tổng phải khớp đúng từng đồng mới cho xác nhận. Luật ở @tgs/pos-core split.ts.
// Hình thức có câu hỏi lại (chuyển khoản về tài khoản công ty tổng) thì hỏi trước khi tick.

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
  total: Vnd
  /** Hình thức dùng được trong chia tiền (đã bỏ QR / ghi thu sau). `confirm`: câu hỏi lại trước khi tick. */
  methods: (SplitMethod & { confirm?: string })[]
  onConfirm: (parts: SplitPart[]) => void
}

export function SplitDialog({ open, onOpenChange, total, methods, onConfirm }: Props) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="sm:max-w-lg">
        {/* Mở lại là dựng lại từ đầu: đóng giữa chừng không để lại số cũ của đơn khác. */}
        {open && <SplitSession total={total} methods={methods} onCancel={() => onOpenChange(false)} onConfirm={onConfirm} />}
      </DialogContent>
    </Dialog>
  )
}

// [2026-12-09 Võ Hoàng] Máy bán tải lại giá / CTKM / tồn định kỳ làm tổng tiền nháy → hộp dựng lại, mất số đã nhập (chốt 09/12 mục 11).
// Giữ tổng + hình thức lúc mở hộp; tổng thật sự đổi thì báo và để thu ngân bấm "Làm lại theo tổng mới" (đóng góp)
function SplitSession({ total, methods, onCancel, onConfirm }: Omit<Props, 'open' | 'onOpenChange'> & { onCancel: () => void }) {
  const [snap, setSnap] = useState(() => ({ total, methods, round: 0 }))
  const changed = snap.total !== total
  return (
    <>
      {changed && (
        <div role="alert" className="flex items-center justify-between gap-2 rounded-md border border-amber-400 bg-amber-50 px-3 py-2 text-sm text-amber-900">
          <span>Tổng tiền vừa cập nhật thành {formatVnd(total)} (giá / khuyến mại mới).</span>
          <Button type="button" size="sm" variant="outline" onClick={() => setSnap((s) => ({ total, methods, round: s.round + 1 }))}>
            Làm lại theo tổng mới
          </Button>
        </div>
      )}
      <SplitForm key={snap.round} total={snap.total} methods={snap.methods} stale={changed} onCancel={onCancel} onConfirm={onConfirm} />
    </>
  )
}

function SplitForm({ total, methods, stale = false, onCancel, onConfirm }: Omit<Props, 'open' | 'onOpenChange'> & { onCancel: () => void; stale?: boolean }) {
  const [rows, setRows] = useState<SplitRow[]>(() => initialSplit(methods, total))
  const [asking, setAsking] = useState<number | null>(null)
  const error = splitError(rows, methods, total)
  const remaining = unassigned(rows, total)
  const entered = total - remaining

  function toggle(i: number) {
    const m = methods[i]!
    if (!rows[i]!.active && m.confirm) setAsking(i)
    else setRows((r) => toggleSplitRow(r, i, methods, total))
  }

  function confirm() {
    if (!error && !stale) onConfirm(splitParts(rows, methods))
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>Thanh toán nhiều hình thức</DialogTitle>
        <DialogDescription>Tick hình thức khách dùng; phần còn lại tự dồn về dòng cân bằng.</DialogDescription>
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
        <ul className="flex flex-col gap-1.5">
          {methods.map((m, i) => {
            const row = rows[i]!
            const rowError = splitRowError(row, methods)
            return (
              <li key={m.code} className={cn('rounded-md border px-3 py-2', row.active && 'border-primary/50 bg-primary/5')}>
                <div className="flex items-center gap-3">
                  <input
                    type="checkbox"
                    id={`split-${m.code}`}
                    className="size-4 accent-primary"
                    checked={row.active}
                    onChange={() => toggle(i)}
                  />
                  <label htmlFor={`split-${m.code}`} className="flex-1 font-medium">
                    {m.name}
                    {m.denomination && row.active && row.amount > 0 && row.amount % m.denomination === 0 && (
                      <span className="ml-2 text-sm font-normal text-muted-foreground">× {row.amount / m.denomination} tờ</span>
                    )}
                  </label>
                  <Input
                    aria-label={`Số tiền ${m.name}`}
                    inputMode="numeric"
                    className="h-9 w-36 text-right"
                    placeholder="0"
                    value={row.active || row.amount > 0 ? formatVnd(row.amount) : ''}
                    onChange={(e) => setRows((r) => setSplitAmount(r, i, parseVnd(e.target.value) ?? 0, methods, total))}
                  />
                </div>
                {rowError && <p className="mt-1 text-sm text-destructive">{rowError}</p>}
              </li>
            )
          })}
        </ul>

        <div className="flex justify-between text-sm">
          <span>Đã nhập {formatVnd(entered)}</span>
          <span className={cn('font-semibold', remaining === 0 ? 'text-success' : 'text-destructive')}>
            {remaining === 0 ? 'Đã khớp' : remaining > 0 ? `Còn thiếu ${formatVnd(remaining)}` : `Thừa ${formatVnd(-remaining)}`}
          </span>
        </div>
        {error && remaining === 0 && <p className="text-sm text-destructive">{error}</p>}

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onCancel}>
            Huỷ (Esc)
          </Button>
          <Button type="submit" disabled={error !== null || stale}>
            Xác nhận (Enter)
          </Button>
        </DialogFooter>
      </form>

      <ConfirmDialog
        open={asking !== null}
        onOpenChange={(o) => !o && setAsking(null)}
        title={`Chọn "${asking !== null ? methods[asking]!.name : ''}"?`}
        description={asking !== null ? methods[asking]!.confirm : undefined}
        confirmLabel="Đúng, chọn hình thức này"
        onConfirm={() => {
          if (asking !== null) setRows((r) => toggleSplitRow(r, asking, methods, total))
          setAsking(null)
        }}
      />
    </>
  )
}
