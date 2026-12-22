import type { ReactNode } from 'react'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'

// Hộp xác nhận dùng chung (thay window.confirm). Esc / bấm ra ngoài = Huỷ; Enter = nút xác nhận đang được focus.

type Props = {
  open: boolean
  onOpenChange: (open: boolean) => void
  title: string
  description?: ReactNode
  confirmLabel?: string
  /** Nhãn nút huỷ (mặc định "Huỷ"). Nút huỷ nhận focus đầu tiên: Enter ngay khi hộp mở = giữ nguyên. */
  cancelLabel?: string
  destructive?: boolean
  /** Đóng hộp thì trả focus về chỗ đang đứng lúc mở (mặc định tắt — màn bán tự đặt focus). */
  restoreFocus?: boolean
  onConfirm: () => void
}

export function ConfirmDialog({ open, onOpenChange, title, description, confirmLabel = 'Đồng ý', cancelLabel = 'Huỷ', destructive, restoreFocus, onConfirm }: Props) {
  return (
    <AlertDialog open={open} onOpenChange={onOpenChange}>
      <AlertDialogContent restoreFocus={restoreFocus}>
        <AlertDialogHeader>
          <AlertDialogTitle>{title}</AlertDialogTitle>
          {description && <AlertDialogDescription>{description}</AlertDialogDescription>}
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel>{cancelLabel}</AlertDialogCancel>
          <AlertDialogAction variant={destructive ? 'destructive' : 'default'} onClick={onConfirm}>
            {confirmLabel}
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  )
}
