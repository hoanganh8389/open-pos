import { AlertTriangle, RefreshCw } from 'lucide-react'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { CartIssue } from './verifyCart'

// Kết quả cổng kiểm giỏ khi có gì đổi: giỏ ĐÃ được tự sửa, thu ngân đọc rồi bấm thanh toán lần nữa — để không chốt đơn
// với con số khác con số vừa nhìn. Dòng hết hàng thì chặn, có nút bỏ các dòng đó khỏi giỏ.

type Props = {
  changes: CartIssue[]
  blockers: CartIssue[]
  onClose: () => void
  onRemoveBlocked: () => void
}

export function VerifyDialog({ changes, blockers, onClose, onRemoveBlocked }: Props) {
  const open = changes.length > 0 || blockers.length > 0
  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{blockers.length ? 'Có hàng không bán được' : 'Giỏ vừa được cập nhật theo tồn & giá mới nhất'}</DialogTitle>
          <DialogDescription>
            {blockers.length ? 'Bỏ các dòng dưới đây rồi thanh toán lại.' : 'Kiểm tra lại rồi bấm thanh toán (F7 / F8 / F9) lần nữa.'}
          </DialogDescription>
        </DialogHeader>

        <ul className="flex max-h-80 flex-col gap-2 overflow-auto text-sm">
          {blockers.map((b, i) => (
            <li key={`b${i}`} className="flex gap-2 rounded-md border border-destructive/40 bg-destructive/5 p-2">
              <AlertTriangle className="mt-0.5 size-4 shrink-0 text-destructive" />
              <span>
                <span className="font-medium">{b.name}</span> <span className="font-mono text-muted-foreground">{b.sku}</span>
                <br />
                {b.message}
              </span>
            </li>
          ))}
          {changes.map((c, i) => (
            <li key={`c${i}`} className="flex gap-2 rounded-md border p-2">
              <RefreshCw className="mt-0.5 size-4 shrink-0 text-warning" />
              <span>
                <span className="font-medium">{c.name}</span> <span className="font-mono text-muted-foreground">{c.sku}</span>
                <br />
                {c.message}
              </span>
            </li>
          ))}
        </ul>

        <DialogFooter>
          {blockers.some((b) => b.lineId) && (
            <Button variant="destructive" onClick={onRemoveBlocked}>
              Bỏ các dòng không bán được
            </Button>
          )}
          <Button variant={blockers.length ? 'outline' : 'default'} onClick={onClose} autoFocus>
            Đã hiểu
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
