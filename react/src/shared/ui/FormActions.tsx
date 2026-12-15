import type { ReactNode } from 'react'
import { Button } from '@/components/ui/button'
import { DialogFooter } from '@/components/ui/dialog'

type Props = {
  busy: boolean
  onCancel: () => void
  submitLabel: string
  children?: ReactNode
}

export function FormActions({ busy, onCancel, submitLabel, children }: Props) {
  return (
    <DialogFooter aria-busy={busy}>
      <Button type="button" variant="outline" onClick={onCancel} disabled={busy}>
        Huỷ
      </Button>
      {children}
      <Button type="submit" disabled={busy}>
        {busy ? 'Đang lưu…' : submitLabel}
      </Button>
    </DialogFooter>
  )
}
