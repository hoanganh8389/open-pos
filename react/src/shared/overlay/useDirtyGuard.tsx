import { useEffect, useState, type ReactNode } from 'react'
import { ConfirmDialog } from './ConfirmDialog'

// Chặn đóng form khi còn thay đổi chưa lưu (DirtyStateGuard của khung giao diện chung).
// Dùng cho Dialog / Sheet có form: thay `onOpenChange` của Dialog và nút Huỷ bằng `onOpenChange` / `requestClose` của hook, rồi vẽ
// `dialog` ở bất kỳ đâu trong cây (hộp hỏi lại nằm trong portal riêng, lồng trên hộp đang mở).
// - Đang ghi (`isBusy`) → bỏ qua yêu cầu đóng (Esc, bấm ra ngoài, nút X, Huỷ) như các form đang dùng useSubmitGuard.
// - Có thay đổi → hỏi "Bỏ thay đổi chưa lưu?". Esc / Huỷ ở hộp hỏi chỉ đóng hộp hỏi (lớp trên cùng), form giữ nguyên bản nháp.
// - Lưu thành công thì gọi thẳng hàm đóng của màn (không qua hook) để không bị hỏi lại.
// `beforeUnload`: form dạng trang (không nằm trong hộp) — trình duyệt hỏi trước khi tải lại / rời trang khi còn thay đổi.

export const DIRTY_CLOSE_TITLE = 'Bỏ thay đổi chưa lưu?'

type Options = {
  dirty: boolean
  onClose: () => void
  /** Đọc đồng bộ trạng thái đang ghi (vd `submitGuard.isPending`). */
  isBusy?: () => boolean
  title?: string
  description?: ReactNode
  beforeUnload?: boolean
}

export function useDirtyGuard({ dirty, onClose, isBusy, title = DIRTY_CLOSE_TITLE, description, beforeUnload = false }: Options) {
  const [asking, setAsking] = useState(false)

  useEffect(() => {
    if (!beforeUnload || !dirty) return
    const warn = (e: BeforeUnloadEvent) => {
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', warn)
    return () => window.removeEventListener('beforeunload', warn)
  }, [beforeUnload, dirty])

  function requestClose() {
    if (isBusy?.()) return
    if (dirty) setAsking(true)
    else onClose()
  }

  const dialog = (
    <ConfirmDialog
      open={asking}
      onOpenChange={setAsking}
      title={title}
      description={description ?? 'Những gì vừa nhập sẽ mất. Chọn "Tiếp tục sửa" để quay lại form.'}
      confirmLabel="Bỏ thay đổi"
      cancelLabel="Tiếp tục sửa"
      destructive
      restoreFocus
      onConfirm={() => {
        setAsking(false)
        onClose()
      }}
    />
  )

  return {
    asking,
    requestClose,
    /** Gắn vào `onOpenChange` của Dialog gốc: chỉ chặn lúc đóng. */
    onOpenChange: (open: boolean) => {
      if (!open) requestClose()
    },
    dialog,
  }
}
