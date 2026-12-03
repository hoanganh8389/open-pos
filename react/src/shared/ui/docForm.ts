// [2026-12-03 Võ Hoàng] Hằng / hàm dùng chung cho form tạo phiếu (đề nghị điều chuyển, xuất điều chỉnh) — tách khỏi DocFormLayout.tsx
// vì luật react-refresh/only-export-components (đóng góp)

/** Ô không nhập được (chỉ đọc / khoá) trong form phiếu: nền xám để người dùng thấy ngay ô nào không bấm được. */
export const READONLY_FIELD_CLASS = 'bg-muted text-muted-foreground'

/**
 * Mở hộp thoại tạo / sửa phiếu KHÔNG tự đặt con trỏ vào ô đầu tiên (Radix mặc định focus phần tử bấm được đầu tiên — thường là ô chỉ
 * đọc). Đặt focus vào chính khung hộp thoại (tabIndex -1, không viền) để Tab / Esc vẫn chạy trong hộp. Dùng cho onOpenAutoFocus.
 */
export function keepDialogFocus(e: Event): void {
  e.preventDefault()
  const box = e.currentTarget
  if (box instanceof HTMLElement) box.focus({ preventScroll: true })
}
