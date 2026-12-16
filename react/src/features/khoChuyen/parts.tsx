import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
// [2026-11-25 Võ Hoàng] Phần dùng chung các màn kho: phân trang, nhãn trạng thái, hộp xác nhận (mật khẩu / lý do) (đóng góp)
import { useState, type ReactNode } from 'react'
import { ChevronLeft, ChevronRight, Loader2 } from 'lucide-react'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { cn } from '@/lib/utils'
import { toneClass } from './khoChuyen'

/** Phân trang máy chủ (trang đếm từ 1): ‹ trang / tổng › như trang cũ. */
export function Pager({ page, pages, disabled, onPage }: { page: number; pages: number; disabled?: boolean; onPage: (page: number) => void }) {
  if (pages <= 1) return null
  return (
    <nav aria-label="Phân trang" className="ml-auto flex items-center gap-1 text-sm">
      <Button size="icon-xs" variant="outline" aria-label="Trang trước" disabled={disabled || page <= 1} onClick={() => onPage(page - 1)}>
        <ChevronLeft />
      </Button>
      <span className="px-1">
        Trang <strong>{page}</strong> / {pages}
      </span>
      <Button size="icon-xs" variant="outline" aria-label="Trang sau" disabled={disabled || page >= pages} onClick={() => onPage(page + 1)}>
        <ChevronRight />
      </Button>
    </nav>
  )
}

export function StateBadge({ tone, children, title }: { tone?: string; children: ReactNode; title?: string }) {
  return (
    <Badge variant="outline" className={cn(toneClass(tone))} title={title}>
      {children}
    </Badge>
  )
}

export type AskAnswer = { password: string; reason: string }
export type AskOptions = {
  title: string
  message: ReactNode
  confirmLabel: string
  danger?: boolean
  /** Có thì hiện ô mật khẩu (bắt buộc nhập). */
  passwordLabel?: string
  /** Có thì hiện ô lý do (không bắt buộc). */
  reasonLabel?: string
}

/**
 * Hộp xác nhận thay confirm()/prompt() (như hộp #pit-ask của trang cũ): câu nhắc phiếu đang thao tác, ô mật khẩu khi cần. Bấm
 * xác nhận → `onConfirm` (trả Promise); lỗi máy chủ (vd "Sai mật khẩu hủy phiếu…") hiện ngay trong hộp, không đóng.
 */
export function AskDialog({
  options,
  onClose,
  onConfirm,
}: {
  options: AskOptions | null
  onClose: () => void
  onConfirm: (answer: AskAnswer) => Promise<unknown>
}) {
  return (
    options && <AskBody key={options.title} options={options} onClose={onClose} onConfirm={onConfirm} />
  )
}

function AskBody({ options, onClose, onConfirm }: { options: AskOptions; onClose: () => void; onConfirm: (a: AskAnswer) => Promise<unknown> }) {
  const [password, setPassword] = useState('')
  const [reason, setReason] = useState('')
  const [error, setError] = useState('')
  const { busy, run, isPending } = useSubmitGuard()
  const close = () => { if (!isPending()) onClose() }

  async function submit() {
    if (options.passwordLabel && !password) {
      setError('Nhập mật khẩu để xác nhận.')
      return
    }
    setError('')
    try {
      await onConfirm({ password, reason: reason.trim() })
      onClose()
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Thao tác không thành công.')
    }
  }

  return (
    <Dialog open onOpenChange={(open) => { if (!open) close() }}>
      <DialogContent className="sm:max-w-md" showCloseButton={!busy}>
        <DialogHeader>
          <DialogTitle>{options.title}</DialogTitle>
          <DialogDescription className="whitespace-pre-line">{options.message}</DialogDescription>
        </DialogHeader>
        <form
          className="flex flex-col gap-3"
          onSubmit={(e) => {
            e.preventDefault()
            void run(submit)
          }}
        >
          {options.reasonLabel && (
            <div className="flex flex-col gap-1">
              <Label htmlFor="kho-ask-reason">{options.reasonLabel}</Label>
              <Textarea id="kho-ask-reason" rows={2} disabled={busy} value={reason} onChange={(e) => setReason(e.target.value)} />
            </div>
          )}
          {options.passwordLabel && (
            <div className="flex flex-col gap-1">
              <Label htmlFor="kho-ask-pass">{options.passwordLabel}</Label>
              <Input id="kho-ask-pass" type="password" autoComplete="off" autoFocus placeholder="Nhập mật khẩu…" disabled={busy} value={password} onChange={(e) => setPassword(e.target.value)} />
            </div>
          )}
          {error && (
            <p role="alert" className="text-sm text-destructive">
              {error}
            </p>
          )}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={close} disabled={busy}>
              Quay lại
            </Button>
            <Button type="submit" variant={options.danger ? 'destructive' : 'default'} disabled={busy}>
              {busy && <Loader2 className="animate-spin" />} {options.confirmLabel}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
