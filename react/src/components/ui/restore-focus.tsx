import * as React from "react"

// Trả focus về phần tử đã mở hộp khi hộp đóng (Dialog / AlertDialog mở có điều khiển, không có Trigger của Radix nên Radix không tự
// trả focus). Bật theo hộp (`restoreFocus`): màn bán tự đặt focus sau khi đóng hộp (ô tìm hàng, ô khách) nên mặc định giữ nguyên.
// Màn muốn đặt focus chỗ khác thì làm trong onCloseAutoFocus của hộp và gọi preventDefault (hook này nhường). Ngoài ra chỉ trả
// khi focus đang bị mất (về body / còn trong hộp vừa đóng).
// Phần tử mở hộp được ghi lúc nội dung hộp bắt đầu vẽ (trước khi ô autoFocus trong hộp lấy focus).

type FocusHandler = (event: Event) => void

function FocusOrigin({ onOrigin }: { onOrigin: (el: HTMLElement | null) => void }) {
  const [origin] = React.useState(() => {
    const active = typeof document === "undefined" ? null : document.activeElement
    return active instanceof HTMLElement && active !== document.body ? active : null
  })
  React.useLayoutEffect(() => {
    onOrigin(origin)
  }, [origin, onOrigin])
  return null
}

export function useRestoreFocus(enabled: boolean, onCloseAutoFocus?: FocusHandler) {
  const opener = React.useRef<HTMLElement | null>(null)
  const capture = React.useCallback((el: HTMLElement | null) => {
    opener.current = el
  }, [])
  return {
    /** Đặt làm con đầu tiên trong nội dung hộp. */
    origin: enabled ? <FocusOrigin onOrigin={capture} /> : null,
    onCloseAutoFocus: (event: Event) => {
      onCloseAutoFocus?.(event)
      if (!enabled || event.defaultPrevented) return
      event.preventDefault()
      const target = opener.current
      opener.current = null
      const active = document.activeElement
      const lost = !active || active === document.body || !active.isConnected || (event.currentTarget instanceof Node && event.currentTarget.contains(active))
      if (target?.isConnected && lost) target.focus()
    },
  }
}
