// Khung giờ được ra đơn. Port TGS_POS_Sale_Guard (tgs_pos/includes/class-tgs-pos-sale-guard.php): mặc định
// 06:30 → 22:15 theo giờ của shop; từng shop có thể cấu hình riêng. Server chặn lần cuối; client dùng để báo sớm.

export const DEFAULT_SALE_WINDOW = { open: '06:30', close: '22:15' } as const

/** "6:5" / "06:05:00" → "06:05"; sai định dạng → "". */
export function normTime(t: string): string {
  const m = /^\s*(\d{1,2}):(\d{1,2})/.exec(t)
  if (!m) return ''
  const h = Number(m[1])
  const i = Number(m[2])
  if (h > 23 || i > 59) return ''
  return `${String(h).padStart(2, '0')}:${String(i).padStart(2, '0')}`
}

/**
 * `now` ('HH:MM') có nằm trong [open, close) không. Đóng < mở = khung qua đêm (18:00 → 02:00); mở = đóng = cả ngày.
 * So chuỗi 'HH:MM' như PHP: luôn đủ 2 chữ số nên thứ tự chuỗi = thứ tự giờ.
 */
export function inSaleWindow(now: string, open: string = DEFAULT_SALE_WINDOW.open, close: string = DEFAULT_SALE_WINDOW.close): boolean {
  if (open === close) return true
  if (open < close) return now >= open && now < close
  return now >= open || now < close
}
